<?php
// Shared by the HTTP controller and isolated temporary-table integration tests.
const MANAGED_TABLES = ['cnc_status_logs','cnc_compensation_records','machines','machine_models','processes','production_records'];
class RecordError extends RuntimeException {}
function importId($value): int {
 if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]*$/D',(string)$value) || strlen((string)$value)>10 || (int)$value>2147483647) throw new RecordError('id 必須為 1 至 2147483647 的整數。',422);
 return (int)$value;
}
function recordVersion(array $row): string {
 unset($row['_version']);
 ksort($row);
 return hash('sha256', json_encode($row, JSON_UNESCAPED_UNICODE));
}
function editableSchema(PDO $pdo, string $table): array {
 if (!in_array($table, MANAGED_TABLES, true)) throw new RecordError('不支援的資料表。',400);
 $fields=[];
 foreach ($pdo->query("SHOW FULL COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC) as $column) {
  if (in_array($column['Field'], ['id','created_at','updated_at'],true)) continue;
  $fields[$column['Field']] = ['type'=>$column['Type'],'nullable'=>$column['Null']==='YES','default'=>$column['Default'],'label'=>$column['Comment'] ?: $column['Field']];
 }
 return $fields;
}
function normalizeFields(PDO $pdo, string $table, array $input): array {
 $schema=editableSchema($pdo,$table);
 if (array_diff(array_keys($input),array_keys($schema))) throw new RecordError('包含不允許修改的欄位。',422);
 $values=[];
 foreach ($schema as $field=>$rule) {
  $value=array_key_exists($field,$input) ? $input[$field] : $rule['default'];
  if ($value !== null && !is_scalar($value)) throw new RecordError("{$field} 格式錯誤。",422);
  if (is_bool($value)) throw new RecordError("{$field} 格式錯誤。",422);
  if ($value !== null) $value=trim((string)$value);
  if ($value === '') $value=null;
  if ($value === null) {
   if (!$rule['nullable']) throw new RecordError("{$field} 為必填欄位。",422);
   $values[$field]=null; continue;
  }
  $type=$rule['type'];
  if (preg_match('/^varchar\((\d+)\)/',$type,$match)) {
   if (mb_strlen($value,'UTF-8')>(int)$match[1]) throw new RecordError("{$field} 文字過長。",422);
  } elseif ($type==='text') {
   if (strlen($value)>65535) throw new RecordError("{$field} 文字過長。",422);
  } elseif (preg_match('/^(?:tinyint|int)\(/',$type)) {
   if (!preg_match('/^-?\d+$/D',$value) || (float)$value < -2147483648 || (float)$value > 2147483647) throw new RecordError("{$field} 必須是有效整數。",422);
   if ($field==='skip' && !in_array($value,['0','1'],true)) throw new RecordError('skip 僅能為 0 或 1。',422);
   if (in_array($field,['interval_minutes','machine_id','process_id','machine_model_id'],true) && (int)$value<0) throw new RecordError("{$field} 不得為負數。",422);
  } elseif (preg_match('/^decimal\((\d+),(\d+)\)/',$type,$match)) {
   if (!preg_match('/^-?(\d+)(?:\.(\d+))?$/D',$value,$parts) || strlen(ltrim($parts[1],'0'))>((int)$match[1]-(int)$match[2]) || strlen($parts[2] ?? '')>(int)$match[2]) throw new RecordError("{$field} 數值超出範圍或小數位數。",422);
   if (in_array($field,['working_hours','standard_hours'],true) && (float)$value<0) throw new RecordError('工時不得為負數。',422);
  } elseif ($type==='datetime') {
   $value=str_replace('T',' ',$value);
   if (strlen($value)===16) $value.=':00';
   $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value);
   if (!$date || $date->format('Y-m-d H:i:s')!==$value || (int)substr($value,0,4)<1000) throw new RecordError("{$field} 日期時間無效。",422);
  } elseif (str_starts_with($type,'enum(')) {
   preg_match_all("/'([^']*)'/u",$type,$match);
   if (!in_array($value,$match[1],true)) throw new RecordError("{$field} 狀態無效。",422);
  } else { throw new RecordError("尚未支援 {$field} 的欄位類型。",422); }
  if ($field==='ip' && !filter_var($value,FILTER_VALIDATE_IP)) throw new RecordError('IP 位址無效。',422);
  $values[$field]=$value;
 }
 $relations=['machine_id'=>'machines','process_id'=>'processes','machine_model_id'=>'machine_models'];
 foreach ($relations as $field=>$parent) {
  if (!array_key_exists($field,$values)) continue;
  $stmt=$pdo->prepare("SELECT id FROM `{$parent}` WHERE id=?"); $stmt->execute([$values[$field]]);
  if (!$stmt->fetchColumn()) throw new RecordError("{$field} 指定的資料不存在，請重新選擇。",422);
 }
 return $values;
}
function mutateRecord(PDO $pdo, array $request): array {
 $table=$request['table'] ?? '';
 if (!is_string($table) || !in_array($table,MANAGED_TABLES,true)) throw new RecordError('不支援的資料表。',400);
 $action=$request['action'] ?? '';
 if (!in_array($action,['create','update','delete'],true)) throw new RecordError('不支援的操作。',400);
 $id=$request['id'] ?? null;
 if ($action!=='create') {
  if (!is_scalar($id) || !ctype_digit((string)$id) || (int)$id<=0) throw new RecordError('紀錄 ID 無效。',422);
  $stmt=$pdo->prepare("SELECT * FROM `{$table}` WHERE id=? FOR UPDATE"); $stmt->execute([$id]);
  $current=$stmt->fetch(PDO::FETCH_ASSOC);
  if (!$current) throw new RecordError('資料已不存在，請重新整理。',404);
  if (!is_string($request['version'] ?? null) || !hash_equals(recordVersion($current),$request['version'])) throw new RecordError('資料已被其他操作更新，請關閉視窗並重新讀取後再試。',409);
 }
 if ($action==='delete') {
  $dependencies=['machine_models'=>['machines','machine_model_id'],'machines'=>['production_records','machine_id'],'processes'=>['production_records','process_id']];
  if (isset($dependencies[$table])) {
   [$child,$field]=$dependencies[$table];
   $stmt=$pdo->prepare("SELECT id FROM `{$child}` WHERE `{$field}`=? LIMIT 1"); $stmt->execute([$id]);
   if ($stmt->fetchColumn()) throw new RecordError('這筆資料仍被其他紀錄使用，無法刪除。',409);
  }
  $stmt=$pdo->prepare("DELETE FROM `{$table}` WHERE id=?"); $stmt->execute([$id]);
  return ['id'=>(int)$id];
 }
 if (!is_array($request['values'] ?? null)) throw new RecordError('欄位資料格式無效。',422);
 $input=$request['values'];
 $explicitId=null;
 if ($action==='create' && (array_key_exists('id',$request) || array_key_exists('id',$input))) {
  if (!in_array($table,['machine_models','machines','processes','production_records'],true)) throw new RecordError('此資料表不支援指定新增 id。',422);
  $explicitId=importId(array_key_exists('id',$request) ? $request['id'] : $input['id']);
  if (array_key_exists('id',$input) && importId($input['id'])!==$explicitId) throw new RecordError('外層 id 與 values.id 不一致。',422);
  unset($input['id']);
 }
 if ($action==='update') {
  // Partial updates must preserve omitted fields, including nullable values.
  $input=array_replace(array_intersect_key($current,editableSchema($pdo,$table)),$input);
 }
 $values=normalizeFields($pdo,$table,$input);
 if ($action==='create') {
  if ($explicitId!==null) $values=['id'=>$explicitId]+$values;
  $fields='`'.implode('`,`',array_keys($values)).'`';
  $placeholders=implode(',',array_fill(0,count($values),'?'));
  $stmt=$pdo->prepare("INSERT INTO `{$table}` ({$fields}) VALUES ({$placeholders})"); $stmt->execute(array_values($values));
  $id=$explicitId ?? $pdo->lastInsertId();
 } else {
  $fields=implode(',',array_map(fn($field)=>"`{$field}`=?",array_keys($values)));
  $stmt=$pdo->prepare("UPDATE `{$table}` SET {$fields} WHERE id=?"); $stmt->execute([...array_values($values),$id]);
 }
 $stmt=$pdo->prepare("SELECT * FROM `{$table}` WHERE id=?"); $stmt->execute([$id]); $row=$stmt->fetch(PDO::FETCH_ASSOC);
 $row['_version']=recordVersion($row);
 return $row;
}

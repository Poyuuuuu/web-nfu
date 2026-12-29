<?php
require __DIR__.'/../api/records_service.php';
$pdo=new PDO('mysql:host=127.0.0.1;dbname=factory_system;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
// Temporary tables shadow real names only in this connection. No live rows are modified.
foreach (MANAGED_TABLES as $table) {
 $ddl=$pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM)[1];
 $ddl=str_replace('CREATE TABLE','CREATE TEMPORARY TABLE',$ddl);
 $ddl=preg_replace('/^  CONSTRAINT .*\n/m','',$ddl);
 $ddl=preg_replace('/,\n\)/',"\n)",$ddl);
 $pdo->exec($ddl);
}
$checks=0;
function check(bool $condition,string $label): void {
 global $checks; if (!$condition) throw new RuntimeException("FAIL: {$label}"); $checks++;
}
function rejects(callable $action,int $code,string $label): void {
 try { $action(); } catch (RecordError $e) { check($e->getCode()===$code,$label); return; }
 throw new RuntimeException("FAIL: {$label} accepted");
}
function createRow(string $table,array $values): array {
 global $pdo; return mutateRecord($pdo,['table'=>$table,'action'=>'create','values'=>$values]);
}
function updateRow(string $table,array $row,array $changes): array {
 global $pdo; $values=array_intersect_key($row,editableSchema($pdo,$table));
 return mutateRecord($pdo,['table'=>$table,'action'=>'update','id'=>$row['id'],'version'=>$row['_version'],'values'=>array_replace($values,$changes)]);
}
function deleteRow(string $table,array $row): void {
 global $pdo; mutateRecord($pdo,['table'=>$table,'action'=>'delete','id'=>$row['id'],'version'=>$row['_version']]);
}
$pdo->beginTransaction();
try {
 $model=createRow('machine_models',['name'=>'測試機型']);
 $machine=createRow('machines',['name'=>'TEST-001','machine_model_id'=>$model['id']]);
 $process=createRow('processes',['name'=>'測試製程','standard_hours'=>'1.25']);
 $duplicate=createRow('processes',['name'=>'測試製程','standard_hours'=>'2.00']);
 check($duplicate['id']!==$process['id'],'duplicate process names retain distinct IDs');
 deleteRow('processes',$duplicate);
 $production=createRow('production_records',['machine_id'=>$machine['id'],'process_id'=>$process['id'],'notes'=>'中文測試']);
 check($production['status']==='未開始','database enum default');
 check($production['online_time']===null,'nullable datetime');
 $production=updateRow('production_records',$production,['status'=>'已完成','working_hours'=>'2.50','finish_time'=>'2026-09-17T15:30']);
 check($production['working_hours']==='2.50' && $production['finish_time']==='2026-09-17 15:30:00','decimal and datetime persistence');
 $production=mutateRecord($pdo,['table'=>'production_records','action'=>'update','id'=>$production['id'],'version'=>$production['_version'],'values'=>['notes'=>'只修改備註']]);
 check($production['notes']==='只修改備註' && $production['status']==='已完成' && $production['working_hours']==='2.50' && $production['finish_time']==='2026-09-17 15:30:00' && $production['online_time']===null,'partial update preserves all omitted fields');
 $precision=createRow('cnc_compensation_records',['cnc_name'=>'測試 CNC','ip'=>'127.0.0.1','forth_new_compensate_1'=>'-0.0136']);
 check($precision['forth_new_compensate_1']==='-0.0136','four decimal precision');
 $original=$precision;
 $precision=updateRow('cnc_compensation_records',$precision,['cnc_name'=>'修改 CNC']);
 rejects(fn()=>updateRow('cnc_compensation_records',$original,['cnc_name'=>'過期修改']),409,'concurrent update rejected');
 rejects(fn()=>deleteRow('cnc_compensation_records',$original),409,'concurrent delete rejected');
 $status=createRow('cnc_status_logs',['cnc_num'=>'<script>alert(1)</script>','end_time'=>'43:47.9','interval_minutes'=>0]);
 check($status['end_time']==='43:47.9','original end time preserved');
 rejects(fn()=>createRow('machines',['name'=>'missing','machine_model_id'=>999]),422,'invalid foreign key');
 rejects(fn()=>updateRow('production_records',$production,['status'=>'完成']),422,'invalid enum');
 rejects(fn()=>updateRow('production_records',$production,['online_time'=>'2026-02-30T10:00']),422,'invalid calendar date');
 rejects(fn()=>updateRow('production_records',$production,['working_hours'=>'-1']),422,'negative hours');
 rejects(fn()=>updateRow('production_records',$production,['skip'=>2]),422,'invalid boolean');
 rejects(fn()=>updateRow('cnc_compensation_records',$precision,['forth_new_compensate_1'=>'0.12345']),422,'excess decimal places');
 rejects(fn()=>updateRow('cnc_compensation_records',$precision,['forth_new_compensate_1'=>'100000000']),422,'decimal overflow');
 rejects(fn()=>updateRow('cnc_compensation_records',$precision,['ip'=>'999.999.1.1']),422,'invalid IP');
 rejects(fn()=>createRow('machine_models',['name'=>str_repeat('機',101)]),422,'unicode length');
 rejects(fn()=>createRow('machine_models',['name'=>'']),422,'required field');
 rejects(fn()=>createRow('machine_models',['name'=>'x','injected_column'=>'y']),422,'field allowlist');
 rejects(fn()=>createRow('mysql.user',[]),400,'table allowlist');
 rejects(fn()=>deleteRow('machines',$machine),409,'referenced machine blocked');
 rejects(fn()=>deleteRow('processes',$process),409,'referenced process blocked');
 rejects(fn()=>deleteRow('machine_models',$model),409,'referenced model blocked');
 try { createRow('machine_models',['name'=>'測試機型']); throw new RuntimeException('Duplicate accepted'); }
 catch (PDOException $e) { check($e->getCode()==='23000','unique name constraint'); }
 foreach (['production_records'=>$production,'cnc_compensation_records'=>$precision,'cnc_status_logs'=>$status,'machines'=>$machine,'processes'=>$process,'machine_models'=>$model] as $table=>$row) {
  deleteRow($table,$row);
  check((int)$pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn()===0,"{$table} deletion");
 }
 rejects(fn()=>deleteRow('machine_models',$model),404,'missing record');
 $m=mutateRecord($pdo,['table'=>'machine_models','action'=>'create','id'=>1200,'values'=>['name'=>'原始機型']]);
 $machine=createRow('machines',['id'=>2300,'name'=>'原始機號','machine_model_id'=>1200]);
 $proc=createRow('processes',['id'=>3400,'name'=>'重複製程']);
 $proc2=mutateRecord($pdo,['table'=>'processes','action'=>'create','id'=>3401,'values'=>['id'=>3401,'name'=>'重複製程']]);
 $r=createRow('production_records',['id'=>4500,'machine_id'=>2300,'process_id'=>3400]);
 check((int)$m['id']===1200 && (int)$machine['id']===2300 && (int)$proc['id']===3400 && (int)$r['id']===4500,'original IDs and foreign keys preserved');
 check($proc2['name']===$proc['name'],'same name different original IDs');
 $auto=createRow('processes',['name'=>'自動編號']);
 check((int)$auto['id']>3401,'automatic ID after explicit import');
 foreach([null,0,-1,1.5,true,[],2147483648,'1e3','001',''] as $bad) rejects(fn()=>createRow('processes',['id'=>$bad,'name'=>'無效']),422,'invalid imported ID');
 rejects(fn()=>mutateRecord($pdo,['table'=>'processes','action'=>'create','id'=>5,'values'=>['id'=>6,'name'=>'衝突']]),422,'conflicting supplied IDs');
 rejects(fn()=>updateRow('processes',$proc,['id'=>99]),422,'primary key immutable on update');
 try {createRow('processes',['id'=>3400,'name'=>'不可覆寫']);throw new RuntimeException('Duplicate ID accepted');}
 catch(PDOException $ex){check($ex->getCode()==='23000','duplicate ID rejected');}
 check($pdo->query('SELECT name FROM processes WHERE id=3400')->fetchColumn()==='重複製程','duplicate ID preserves existing row');
 echo "PASS: {$checks} checks, temporary tables only\n";
} finally { if ($pdo->inTransaction()) $pdo->rollBack(); }

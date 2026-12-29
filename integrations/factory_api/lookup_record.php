<?php
// Read-only lookup and supplied-field comparison. Never updates records.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function replyLookup($data, $status=200) { http_response_code($status); echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Allow: POST'); replyLookup(['success'=>false,'message'=>'POST required'],405); }
if (strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') replyLookup(['success'=>false,'message'=>'application/json required'],415);
try { $input=json_decode(file_get_contents('php://input'),false,512,JSON_THROW_ON_ERROR); } catch (Throwable $e) { replyLookup(['success'=>false,'message'=>'Invalid JSON'],400); }
if (!is_object($input)) replyLookup(['success'=>false,'message'=>'JSON object required'],422);
$table=$input->table ?? null;
if (!is_string($table) || !in_array($table,['machine_models','machines','processes'],true)) replyLookup(['success'=>false,'message'=>'table must be machine_models, machines or processes'],422);
if (!isset($input->name) || !is_string($input->name) || trim($input->name)==='') replyLookup(['success'=>false,'message'=>'Non-empty name required'],422);
$compare=$input->compare ?? new stdClass();
if (!is_object($compare)) replyLookup(['success'=>false,'message'=>'compare must be an object'],422);
require __DIR__.'/db.php';
try {
 $columns=$pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
 $types=array_column($columns,'Type','Field');
 foreach ($compare as $key=>$value) {
  if (!array_key_exists($key,$types) || (!is_scalar($value) && $value!==null)) replyLookup(['success'=>false,'message'=>'Unknown field or non-scalar comparison value','field'=>$key],422);
 }
 $query=$pdo->prepare("SELECT * FROM `$table` WHERE name = :name ORDER BY id");
 $query->execute(['name'=>$input->name]);
 $results=[];
 while ($row=$query->fetch(PDO::FETCH_ASSOC)) {
  $diff=[]; $matches=true;
  foreach ($compare as $key=>$expected) {
   $actual=$row[$key];
   $equal=$actual===null || $expected===null ? $actual===$expected : ((string)$actual===(string)$expected);
   if ($actual!==null && $expected!==null && preg_match('/^(int|bigint|smallint|tinyint|decimal|float|double)/',$types[$key]) && is_numeric($expected)) $equal=($actual==$expected);
   $diff[$key]=['expected'=>$expected,'actual'=>$actual,'equal'=>$equal]; $matches=$matches && $equal;
  }
  $results[]=['id'=>$row['id'],'record'=>$row,'all_fields_match'=>count((array)$compare)?$matches:null,'comparison'=>$diff];
 }
 $count=count($results);
 replyLookup(['success'=>true,'table'=>$table,'name'=>$input->name,'exists'=>$count>0,'count'=>$count,'unique_match'=>$count===1,'ambiguous'=>$count>1,'comparison_performed'=>count((array)$compare)>0,'name_matching'=>'Database collation equality','results'=>$results]);
} catch (Throwable $e) { error_log((string)$e); replyLookup(['success'=>false,'message'=>'Lookup failed'],500); }

<?php
require __DIR__.'/db.php';
require __DIR__.'/records_service.php';
$tables=['cnc_status_logs','cnc_compensation_records','machines','machine_models','processes','production_records'];
$data=[];
$schema=[];
foreach ($tables as $table) $schema[$table]=editableSchema($pdo,$table);
$pdo->beginTransaction();
foreach ($tables as $table) {
 $data[$table]=$pdo->query("SELECT * FROM `{$table}` ORDER BY id DESC")->fetchAll();
 foreach ($data[$table] as &$row) {
  $row['_version']=recordVersion($row);
 }
 unset($row);
}
$pdo->commit();
respond(['success'=>true,'source'=>'database','database'=>$name,'fetchedAt'=>date(DATE_ATOM),'data'=>$data,'schema'=>$schema,'csrf'=>$csrf,'writeAllowed'=>$writeAllowed]);

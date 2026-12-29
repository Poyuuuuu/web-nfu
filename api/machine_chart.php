<?php
require __DIR__.'/db.php';
$rows=$pdo->query('SELECT * FROM cnc_status_logs ORDER BY id DESC')->fetchAll();
$summary=[];
foreach ($rows as $row) {
 $status=$row['status'] ?? 'Unknown';
 $summary[$status]=($summary[$status] ?? 0)+1;
}
respond(['success'=>true,'source'=>'database','rows'=>$rows,'statusSummary'=>$summary,'charts'=>[['title'=>'歷史狀態筆數','labels'=>array_keys($summary),'data'=>array_values($summary),'colors'=>['#3d9bff','#ff5a5f','#3bb273','#f7c948']]]]);

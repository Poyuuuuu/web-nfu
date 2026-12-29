<?php
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {define('WRITE_ENDPOINT',true);define('MULTIPART_ENDPOINT',true);}
require __DIR__.'/db.php';
require __DIR__.'/process_service.php';
$written=[];
try {
 if (defined('WRITE_ENDPOINT')) {
  if ((int)($_SERVER['CONTENT_LENGTH']??0)>25*1024*1024) respond(['success'=>false,'message'=>'整次上傳不可超過 25 MB。'],413);
  $input=json_decode($_POST['payload']??'',true,32,JSON_THROW_ON_ERROR);
  if (!is_array($input)) throw new InvalidArgumentException('案件格式錯誤。');
  $data=processPayload($input);
  $keep=$input['keep_files']??[];
  if (!is_array($keep)||count($keep)>6) throw new InvalidArgumentException('附件清單無效。');
  $slots=['vendor_3d'=>['stl','step','stp','iges','igs','obj'],'ours_3d'=>['stl','step','stp','iges','igs','obj'],'vendor_2d'=>['pdf','png','jpg','jpeg','dxf'],'ours_2d'=>['pdf','png','jpg','jpeg','dxf'],'vendor_nc'=>['nc','txt','tap','mpf','spf','h','eia'],'ours_nc'=>['nc','txt','tap','mpf','spf','h','eia']];
  $files=[];
  foreach ($keep as $slot=>$id) {
   if (!isset($slots[$slot])||!is_string($id)) throw new InvalidArgumentException('附件欄位無效。');
   $s=$pdo->prepare('SELECT * FROM machining_files WHERE id=? AND slot=?');$s->execute([$id,$slot]);$f=$s->fetch();
   if (!$f) throw new InvalidArgumentException('原附件不存在，請重新選取。');
   $files[$slot]=$f;
  }
  foreach ($_FILES as $slot=>$f) {
   if (!isset($slots[$slot])||is_array($f['error'])) throw new InvalidArgumentException('附件欄位無效。');
   if ($f['error']===UPLOAD_ERR_NO_FILE) continue;
   if ($f['error']!==UPLOAD_ERR_OK) throw new InvalidArgumentException('附件上傳失敗。');
   $filename=basename(str_replace('\\','/',$f['name']));
   if (mb_strlen($filename)>255||!in_array(strtolower(pathinfo($filename,PATHINFO_EXTENSION)),$slots[$slot],true)) throw new InvalidArgumentException('不支援此附件格式：'.$filename);
   if (substr($slot,-3)==='_nc') {
    $nc=file_get_contents($f['tmp_name']);
    if (!mb_check_encoding($nc,'UTF-8')||mb_strlen($nc)>500000) throw new InvalidArgumentException('NC 檔案須為 UTF-8，最多 500,000 字元。');
   }
   $stored=bin2hex(random_bytes(16));$target=processStorage().'/'.$stored;
   if (!move_uploaded_file($f['tmp_name'],$target)) throw new RuntimeException('附件儲存失敗。');
   $written[]=$target;
   $files[$slot]=['original_name'=>$filename,'stored_name'=>$stored,'size_bytes'=>$f['size']];
  }
  $pdo->beginTransaction();
  $s=$pdo->prepare('INSERT INTO machining_snapshots(case_name,vendor_name,material,payload) VALUES(?,?,?,?)');
  $s->execute([$data['case_name'],$data['vendor_name'],$data['material'],json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);$id=$pdo->lastInsertId();
  $s=$pdo->prepare('INSERT INTO machining_files(id,snapshot_id,slot,original_name,stored_name,size_bytes) VALUES(?,?,?,?,?,?)');
  foreach ($files as $slot=>$f) $s->execute([bin2hex(random_bytes(16)),$id,$slot,$f['original_name'],$f['stored_name'],$f['size_bytes']]);
  $pdo->commit();respond(['success'=>true,'id'=>$id]);
 }
 if (isset($_GET['file'])) {
  $s=$pdo->prepare('SELECT * FROM machining_files WHERE id=?');$s->execute([$_GET['file']]);$f=$s->fetch();
  if (!$f||!is_file(processStorage().'/'.$f['stored_name'])) respond(['success'=>false,'message'=>'附件不存在。'],404);
  header('Content-Type: application/octet-stream');header('X-Content-Type-Options: nosniff');header("Content-Disposition: attachment; filename=download; filename*=UTF-8''".rawurlencode($f['original_name']));header('Content-Length: '.$f['size_bytes']);readfile(processStorage().'/'.$f['stored_name']);exit;
 }
 if (isset($_GET['id'])) {
  $s=$pdo->prepare('SELECT * FROM machining_snapshots WHERE id=?');$s->execute([$_GET['id']]);$r=$s->fetch();
  if (!$r) respond(['success'=>false,'message'=>'紀錄不存在。'],404);
  $s=$pdo->prepare('SELECT id,slot,original_name,size_bytes FROM machining_files WHERE snapshot_id=?');$s->execute([$r['id']]);
  respond(['success'=>true,'record'=>$r,'data'=>json_decode($r['payload'],true),'files'=>$s->fetchAll()]);
 }
 $q=trim((string)($_GET['q']??''));$sort=($_GET['sort']??'desc')==='asc'?'ASC':'DESC';
 $s=$pdo->prepare("SELECT id,case_name,vendor_name,material,created_at FROM machining_snapshots WHERE case_name LIKE ? OR vendor_name LIKE ? OR material LIKE ? ORDER BY created_at $sort,id $sort");$s->execute(array_fill(0,3,'%'.$q.'%'));
 respond(['success'=>true,'source'=>'database','database'=>$name,'csrf'=>$csrf,'writeAllowed'=>$writeAllowed,'records'=>$s->fetchAll()]);
} catch (Throwable $e) {
 if ($pdo->inTransaction()) $pdo->rollBack();
 foreach ($written as $path) if (is_file($path)) unlink($path);
 if ($e instanceof InvalidArgumentException||$e instanceof JsonException) respond(['success'=>false,'message'=>$e->getMessage()],422);
 error_log((string)$e);respond(['success'=>false,'message'=>'加工製程資料存取失敗，請確認資料表及附件目錄。'],500);
}

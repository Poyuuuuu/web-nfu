<?php
define('WRITE_ENDPOINT',true);
require __DIR__.'/db.php';
require __DIR__.'/records_service.php';
try {
 if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0)>100000) throw new RecordError('請求內容過大。',413);
 $body=file_get_contents('php://input',false,null,0,100001);
 if (strlen($body)>100000) throw new RecordError('請求內容過大。',413);
 $request=json_decode($body,true,32,JSON_THROW_ON_ERROR);
 if (!is_array($request)) throw new RecordError('JSON 格式無效。',400);
 $pdo->beginTransaction();
 $record=mutateRecord($pdo,$request);
 $pdo->commit();
 respond(['success'=>true,'record'=>$record]);
} catch (Throwable $e) {
 if ($pdo->inTransaction()) $pdo->rollBack();
 if ($e instanceof RecordError) respond(['success'=>false,'message'=>$e->getMessage()],$e->getCode());
 if ($e instanceof JsonException) respond(['success'=>false,'message'=>'JSON 格式無效。'],400);
 if ($e instanceof PDOException && $e->getCode()==='23000') respond(['success'=>false,'message'=>'ID／受唯一限制的名稱已存在，或資料關聯衝突；未覆寫既有資料。'],409);
 throw $e;
}

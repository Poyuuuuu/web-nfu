<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function respond(array $data, int $status = 200): void {
 http_response_code($status);
 echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit;
}
set_exception_handler(function (Throwable $e): void {
 error_log((string)$e);
 respond(['success'=>false,'message'=>'資料庫讀取失敗，請確認 XAMPP MySQL 與 DB_HOST、DB_PORT、DB_NAME、DB_USER、DB_PASS 設定。'],503);
});
$allowedMethod = defined('WRITE_ENDPOINT') ? 'POST' : 'GET';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $allowedMethod) {
 header('Allow: ' . $allowedMethod); respond(['success'=>false,'message'=>'不支援此請求方法。'],405);
}
session_start(['cookie_httponly'=>true, 'cookie_samesite'=>'Strict', 'cookie_secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf'];
session_write_close();
$writeAllowed = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
if (defined('WRITE_ENDPOINT')) {
 if (!$writeAllowed) respond(['success'=>false,'message'=>'管理操作僅限本機使用。'],403);
 if (!hash_equals($csrf, $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) respond(['success'=>false,'message'=>'驗證已失效，請重新整理頁面。'],403);
 $expectedType = defined('MULTIPART_ENDPOINT') ? 'multipart/form-data' : 'application/json';
 if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== $expectedType) respond(['success'=>false,'message'=>'請求格式不正確。'],415);
}
$host=getenv('DB_HOST') ?: '127.0.0.1';
$port=getenv('DB_PORT') ?: '3306';
$name=getenv('DB_NAME') ?: 'factory_system';
$pdo=new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",getenv('DB_USER') ?: 'root',getenv('DB_PASS') ?: '',[
 PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>5
]);

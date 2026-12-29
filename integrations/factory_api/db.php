<?php
$host = getenv("DB_HOST") ?: "127.0.0.1";
$dbname = getenv("DB_NAME") ?: "factory_system";
$username = getenv("DB_USER") ?: "root";
$password = getenv("DB_PASS") ?: "";

$port = getenv("DB_PORT") ?: "3306";
try {
    $pdo = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Database connection failed",
        "error" => "Database unavailable"
    ]);
    exit;
}
?>
<?php
header("Content-Type: application/json; charset=utf-8");
require_once "db.php";

try {
    $sql = "SELECT *
            FROM machine_models
            ORDER BY id DESC";

    $stmt = $pdo->query($sql);

    echo json_encode([
        "success" => true,
        "table" => "machine_models",
        "count" => $stmt->rowCount(),
        "data" => $stmt->fetchAll(PDO::FETCH_ASSOC)
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Query failed",
        "error" => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>
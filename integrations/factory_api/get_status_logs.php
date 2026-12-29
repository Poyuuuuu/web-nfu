<?php
header("Content-Type: application/json; charset=utf-8");
require_once "db.php";

try {
    $limit = isset($_GET["limit"]) ? intval($_GET["limit"]) : 20;
    if ($limit <= 0 || $limit > 100) {
        $limit = 20;
    }

    $sql = "SELECT *
            FROM cnc_status_logs
            ORDER BY id DESC
            LIMIT :limit";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(":limit", $limit, PDO::PARAM_INT);
    $stmt->execute();

    echo json_encode([
        "success" => true,
        "table" => "cnc_status_logs",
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
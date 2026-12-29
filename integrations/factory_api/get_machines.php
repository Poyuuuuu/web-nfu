<?php
header("Content-Type: application/json; charset=utf-8");
require_once "db.php";

try {
    $sql = "SELECT
                m.id,
                m.machine_model_id,
                mm.name AS machine_model_name,
                m.name AS machine_name,
                m.created_at,
                m.updated_at
            FROM machines m
            LEFT JOIN machine_models mm
                ON m.machine_model_id = mm.id
            ORDER BY m.id DESC";

    $stmt = $pdo->query($sql);

    echo json_encode([
        "success" => true,
        "table" => "machines",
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
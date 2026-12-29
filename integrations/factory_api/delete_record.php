<?php

header("Content-Type: application/json; charset=utf-8");

require_once "db.php";

/* =========================
   API Key
   ========================= */

$API_KEY = getenv("FACTORY_API_KEY");

$headers = getallheaders();

$clientKey = $headers["X-API-Key"]
    ?? $headers["x-api-key"]
    ?? "";

if (!$API_KEY || !hash_equals($API_KEY, $clientKey)) {

    http_response_code(401);

    echo json_encode([
        "success" => false,
        "message" => "Unauthorized"
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

/* =========================
   讀取 JSON
   ========================= */

$data = json_decode(
    file_get_contents("php://input"),
    true
);

if (!$data) {

    echo json_encode([
        "success" => false,
        "message" => "No JSON data received"
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

$table = $data["table"] ?? "";
$id = $data["id"] ?? null;

/* =========================
   允許刪除的資料表
   ========================= */

$allowedTables = [
    "machine_models",
    "machines",
    "processes",
    "production_records",
    "cnc_compensation_records",
    "cnc_status_logs"
];

if (!in_array(
    $table,
    $allowedTables,
    true
)) {

    echo json_encode([
        "success" => false,
        "message" => "Invalid table"
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

if (!$id || !is_numeric($id)) {

    echo json_encode([
        "success" => false,
        "message" => "Invalid or missing id"
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

try {

    /* 先確認資料存在 */

    $checkSql = "
        SELECT id
        FROM `$table`
        WHERE id = :id
        LIMIT 1
    ";

    $checkStmt = $pdo->prepare($checkSql);

    $checkStmt->execute([
        ":id" => intval($id)
    ]);

    if (!$checkStmt->fetch()) {

        http_response_code(404);

        echo json_encode([
            "success" => false,
            "message" => "Record not found",
            "table" => $table,
            "id" => intval($id)
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }

    /* 執行 DELETE */

    $sql = "
        DELETE FROM `$table`
        WHERE id = :id
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ":id" => intval($id)
    ]);

    echo json_encode([
        "success" => true,
        "message" => "Record deleted successfully",
        "table" => $table,
        "id" => intval($id)
    ], JSON_UNESCAPED_UNICODE);

}
catch (PDOException $e) {

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Delete failed",
        "error" => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>
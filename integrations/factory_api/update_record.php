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
$fields = $data["fields"] ?? [];

/* =========================
   可更新資料表與欄位白名單
   ========================= */

$allowedTables = [

    "machine_models" => [
        "name"
    ],

    "machines" => [
        "machine_model_id",
        "name"
    ],

    "processes" => [
        "name",
        "standard_hours"
    ],

    "production_records" => [
        "machine_id",
        "process_id",
        "preparation_time",
        "online_time",
        "pause_time",
        "resume_time",
        "finish_time",
        "working_hours",
        "acceptance_time",
        "picking_time",
        "exception_time",
        "skip",
        "status",
        "notes"
    ],

    "cnc_compensation_records" => [
        "cnc_name",
        "controller",
        "ip",
        "cnc_type",
        "rotary_axis",
        "forth_new_compensate_1",
        "forth_new_compensate_2",
        "fifth_new_compensate_1",
        "fifth_new_compensate_2",
        "alpha_one_id",
        "fulfill_time"
    ],

    "cnc_status_logs" => [
        "pk_autonum",
        "external_id",
        "cnc_num",
        "status",
        "start_time",
        "end_time",
        "interval_minutes",
        "operation_mode",
        "message",
        "cause",
        "action_text"
    ]
];

/* =========================
   檢查資料表
   ========================= */

if (!isset($allowedTables[$table])) {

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

if (!is_array($fields) || count($fields) === 0) {

    echo json_encode([
        "success" => false,
        "message" => "No fields to update"
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

/* =========================
   生產狀態檢查
   ========================= */

if (
    $table === "production_records" &&
    isset($fields["status"])
) {

    $allowedStatus = [
        "未開始",
        "備料中",
        "已上線",
        "暫停中",
        "已完成",
        "異常",
        "已跳過"
    ];

    if (!in_array(
        $fields["status"],
        $allowedStatus,
        true
    )) {

        echo json_encode([
            "success" => false,
            "message" => "Invalid status",
            "allowed_status" => $allowedStatus
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }
}

/* =========================
   建立 UPDATE SQL
   ========================= */

$setParts = [];
$params = [];

foreach ($fields as $column => $value) {

    if (!in_array(
        $column,
        $allowedTables[$table],
        true
    )) {
        continue;
    }

    $setParts[] = "`$column` = :$column";
    $params[":$column"] = $value;
}

if (count($setParts) === 0) {

    echo json_encode([
        "success" => false,
        "message" => "No valid fields to update"
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

$params[":id"] = intval($id);

$sql = "
    UPDATE `$table`
    SET " . implode(", ", $setParts) . "
    WHERE id = :id
";

try {

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    if ($stmt->rowCount() === 0) {

        echo json_encode([
            "success" => true,
            "message" => "No data changed. ID may not exist or values are unchanged.",
            "table" => $table,
            "id" => intval($id)
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }

    echo json_encode([
        "success" => true,
        "message" => "Record updated successfully",
        "table" => $table,
        "id" => intval($id),
        "affected_rows" => $stmt->rowCount()
    ], JSON_UNESCAPED_UNICODE);

}
catch (PDOException $e) {

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Update failed",
        "error" => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>

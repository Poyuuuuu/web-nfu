<?php
header("Content-Type: application/json; charset=utf-8");

require_once "db.php";

$data = json_decode(file_get_contents("php://input"), true);

if (!$data) {
    echo json_encode([
        "success" => false,
        "message" => "No JSON data received"
    ]);
    exit;
}

$sql = "INSERT INTO cnc_status_logs (
    pk_autonum,
    external_id,
    cnc_num,
    status,
    start_time,
    end_time,
    interval_minutes,
    operation_mode,
    message,
    cause,
    action_text
) VALUES (
    :pk_autonum,
    :external_id,
    :cnc_num,
    :status,
    :start_time,
    :end_time,
    :interval_minutes,
    :operation_mode,
    :message,
    :cause,
    :action_text
)";

$stmt = $pdo->prepare($sql);

$stmt->execute([
    ":pk_autonum" => $data["pk_autonum"] ?? null,
    ":external_id" => $data["external_id"] ?? null,
    ":cnc_num" => $data["cnc_num"] ?? null,
    ":status" => $data["status"] ?? null,
    ":start_time" => $data["start_time"] ?? null,
    ":end_time" => $data["end_time"] ?? null,
    ":interval_minutes" => $data["interval_minutes"] ?? null,
    ":operation_mode" => $data["operation_mode"] ?? null,
    ":message" => $data["message"] ?? null,
    ":cause" => $data["cause"] ?? null,
    ":action_text" => $data["action_text"] ?? null
]);

echo json_encode([
    "success" => true,
    "message" => "CNC status log inserted successfully"
]);
?>
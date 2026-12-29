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

$sql = "INSERT INTO cnc_compensation_records (
    cnc_name,
    controller,
    ip,
    cnc_type,
    rotary_axis,
    forth_new_compensate_1,
    forth_new_compensate_2,
    fifth_new_compensate_1,
    fifth_new_compensate_2,
    alpha_one_id,
    fulfill_time
) VALUES (
    :cnc_name,
    :controller,
    :ip,
    :cnc_type,
    :rotary_axis,
    :forth_new_compensate_1,
    :forth_new_compensate_2,
    :fifth_new_compensate_1,
    :fifth_new_compensate_2,
    :alpha_one_id,
    :fulfill_time
)";

$stmt = $pdo->prepare($sql);

$stmt->execute([
    ":cnc_name" => $data["cnc_name"] ?? null,
    ":controller" => $data["controller"] ?? null,
    ":ip" => $data["ip"] ?? null,
    ":cnc_type" => $data["cnc_type"] ?? null,
    ":rotary_axis" => $data["rotary_axis"] ?? null,
    ":forth_new_compensate_1" => $data["forth_new_compensate_1"] ?? null,
    ":forth_new_compensate_2" => $data["forth_new_compensate_2"] ?? null,
    ":fifth_new_compensate_1" => $data["fifth_new_compensate_1"] ?? null,
    ":fifth_new_compensate_2" => $data["fifth_new_compensate_2"] ?? null,
    ":alpha_one_id" => $data["alpha_one_id"] ?? null,
    ":fulfill_time" => $data["fulfill_time"] ?? null
]);

echo json_encode([
    "success" => true,
    "message" => "CNC compensation record inserted successfully"
]);
?>

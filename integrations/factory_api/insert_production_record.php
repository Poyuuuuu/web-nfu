<?php
header("Content-Type: application/json; charset=utf-8");

require_once __DIR__."/db.php";
require_once __DIR__."/import_id.php";

$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data) || !$data) {
    echo json_encode([
        "success" => false,
        "message" => "No JSON data received"
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$originalId = factoryImportId($data);

if (empty($data["machine_id"]) || empty($data["process_id"])) {
    echo json_encode([
        "success" => false,
        "message" => "Missing required fields: machine_id, process_id"
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$allowed_status = [
    "未開始",
    "備料中",
    "已上線",
    "暫停中",
    "已完成",
    "異常",
    "已跳過"
];

$status = $data["status"] ?? "未開始";

if (!in_array($status, $allowed_status)) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid status",
        "allowed_status" => $allowed_status
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $sql = "INSERT INTO production_records (
        machine_id,
        process_id,
        preparation_time,
        online_time,
        pause_time,
        resume_time,
        finish_time,
        working_hours,
        acceptance_time,
        picking_time,
        exception_time,
        skip,
        status,
        notes
    ) VALUES (
        :machine_id,
        :process_id,
        :preparation_time,
        :online_time,
        :pause_time,
        :resume_time,
        :finish_time,
        :working_hours,
        :acceptance_time,
        :picking_time,
        :exception_time,
        :skip,
        :status,
        :notes
    )";

    if ($originalId !== null) {
        $sql = preg_replace('/\(\s*/', '(id, ', $sql, 1);
        $sql = str_replace('VALUES (', 'VALUES (:original_id,', $sql);
    }
    $stmt = $pdo->prepare($sql);

    $params = [
        ":machine_id" => $data["machine_id"],
        ":process_id" => $data["process_id"],
        ":preparation_time" => $data["preparation_time"] ?? null,
        ":online_time" => $data["online_time"] ?? null,
        ":pause_time" => $data["pause_time"] ?? null,
        ":resume_time" => $data["resume_time"] ?? null,
        ":finish_time" => $data["finish_time"] ?? null,
        ":working_hours" => $data["working_hours"] ?? 0,
        ":acceptance_time" => $data["acceptance_time"] ?? null,
        ":picking_time" => $data["picking_time"] ?? null,
        ":exception_time" => $data["exception_time"] ?? null,
        ":skip" => $data["skip"] ?? 0,
        ":status" => $status,
        ":notes" => $data["notes"] ?? null
    ];
    if ($originalId !== null) $params[":original_id"] = $originalId;
    $stmt->execute($params);

    echo json_encode([
        "success" => true,
        "message" => "Production record inserted successfully",
        "id" => (string)($originalId ?? $pdo->lastInsertId())
    ], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
    http_response_code($e->getCode() === "23000" ? 409 : 500);
    echo json_encode([
        "success" => false,
        "message" => $e->getCode() === "23000" ? "ID/name already exists or foreign key is missing; existing data was not overwritten" : "Insert failed",
        "error" => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>
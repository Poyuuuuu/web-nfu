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

if (empty($data["machine_model_id"]) || empty($data["name"])) {
    echo json_encode([
        "success" => false,
        "message" => "Missing required fields: machine_model_id, name"
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $sql = "INSERT INTO machines (
        machine_model_id,
        name
    ) VALUES (
        :machine_model_id,
        :name
    )";

    if ($originalId !== null) {
        $sql = preg_replace('/\(\s*/', '(id, ', $sql, 1);
        $sql = str_replace('VALUES (', 'VALUES (:original_id,', $sql);
    }
    $stmt = $pdo->prepare($sql);

    $params = [
        ":machine_model_id" => $data["machine_model_id"],
        ":name" => $data["name"]
    ];
    if ($originalId !== null) $params[":original_id"] = $originalId;
    $stmt->execute($params);

    echo json_encode([
        "success" => true,
        "message" => "Machine inserted successfully",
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
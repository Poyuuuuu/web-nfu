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

if (empty($data["name"])) {
    echo json_encode([
        "success" => false,
        "message" => "Missing required field: name"
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $sql = "INSERT INTO processes (
        name,
        standard_hours
    ) VALUES (
        :name,
        :standard_hours
    )";

    if ($originalId !== null) {
        $sql = preg_replace('/\(\s*/', '(id, ', $sql, 1);
        $sql = str_replace('VALUES (', 'VALUES (:original_id,', $sql);
    }
    $stmt = $pdo->prepare($sql);

    $params = [
        ":name" => $data["name"],
        ":standard_hours" => $data["standard_hours"] ?? 0
    ];
    if ($originalId !== null) $params[":original_id"] = $originalId;
    $stmt->execute($params);

    echo json_encode([
        "success" => true,
        "message" => "Process inserted successfully",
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
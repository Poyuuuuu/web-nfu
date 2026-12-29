<?php
header("Content-Type: application/json; charset=utf-8");
require_once "db.php";

try {
    $limit = isset($_GET["limit"]) ? intval($_GET["limit"]) : 20;
    if ($limit <= 0 || $limit > 100) {
        $limit = 20;
    }

    $sql = "SELECT
                pr.id,
                pr.machine_id,
                m.name AS machine_name,
                mm.name AS machine_model_name,
                pr.process_id,
                p.name AS process_name,
                p.standard_hours,
                pr.preparation_time,
                pr.online_time,
                pr.pause_time,
                pr.resume_time,
                pr.finish_time,
                pr.working_hours,
                pr.acceptance_time,
                pr.picking_time,
                pr.exception_time,
                pr.skip,
                pr.status,
                pr.notes,
                pr.created_at,
                pr.updated_at
            FROM production_records pr
            LEFT JOIN machines m
                ON pr.machine_id = m.id
            LEFT JOIN machine_models mm
                ON m.machine_model_id = mm.id
            LEFT JOIN processes p
                ON pr.process_id = p.id
            ORDER BY pr.id DESC
            LIMIT :limit";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(":limit", $limit, PDO::PARAM_INT);
    $stmt->execute();

    echo json_encode([
        "success" => true,
        "table" => "production_records",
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

<?php
header("Content-Type: application/json; charset=utf-8");

require_once "db.php";

try {
    // 如果有提供 fulfill_time，就進行指定查詢
    if (isset($_GET["fulfill_time"])) {

        $fulfillTime = trim((string)$_GET["fulfill_time"]);

        if ($fulfillTime === "") {
            http_response_code(400);

            echo json_encode([
                "success" => false,
                "message" => "fulfill_time cannot be empty"
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

            exit;
        }

        $sql = "SELECT *
                FROM cnc_compensation_records
                WHERE fulfill_time = :fulfill_time
                ORDER BY id DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ":fulfill_time" => $fulfillTime
        ]);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $count = count($rows);

        echo json_encode([
            "success" => true,
            "table" => "cnc_compensation_records",
            "query_field" => "fulfill_time",
            "query_value" => $fulfillTime,
            "exists" => $count > 0,
            "count" => $count,
            "data" => $rows
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        exit;
    }

    // 沒有提供查詢條件時，維持原本讀取最新資料的功能
    $limit = isset($_GET["limit"]) ? intval($_GET["limit"]) : 20;

    if ($limit <= 0 || $limit > 100) {
        $limit = 20;
    }

    $sql = "SELECT *
            FROM cnc_compensation_records
            ORDER BY id DESC
            LIMIT :limit";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(":limit", $limit, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        "success" => true,
        "table" => "cnc_compensation_records",
        "count" => count($rows),
        "data" => $rows
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

} catch (PDOException $e) {
    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Query failed",
        "error" => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
}
?>

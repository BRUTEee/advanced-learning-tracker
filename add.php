<?php
include "auth.php";

$userId = require_login("json");

$transactionStarted = false;

try {
    $payload = build_topic_payload();
    $errors = validate_topic_payload($payload);

    if (!empty($errors)) {
        json_response([
            "success" => false,
            "message" => implode(" ", $errors),
        ], 422);
    }

    $conn->begin_transaction();
    $transactionStarted = true;

    $statement = $conn->prepare(
        "INSERT INTO learning_topics
        (user_id, title, category, phase, progress, skill_level, priority, notes, start_date, target_date, completion_date)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );

    $statement->bind_param(
        "isssissssss",
        $userId,
        $payload["title"],
        $payload["category"],
        $payload["phase"],
        $payload["progress"],
        $payload["skill_level"],
        $payload["priority"],
        $payload["notes"],
        $payload["start_date"],
        $payload["target_date"],
        $payload["completion_date"]
    );
    $statement->execute();
    $statement->close();

    $topicId = (int) $conn->insert_id;
    $activityDate = $payload["completion_date"] ?? $payload["start_date"];

    $activityStatement = $conn->prepare(
        "INSERT INTO learning_activity (topic_id, user_id, activity_date, progress_change) VALUES (?, ?, ?, ?)"
    );
    $activityStatement->bind_param("iisi", $topicId, $userId, $activityDate, $payload["progress"]);
    $activityStatement->execute();
    $activityStatement->close();

    $conn->commit();

    json_response([
        "success" => true,
        "message" => "Learning topic created successfully.",
        "data" => [
            "id" => $topicId,
        ],
    ]);
} catch (Throwable $error) {
    if ($transactionStarted) {
        $conn->rollback();
    }

    json_response([
        "success" => false,
        "message" => "Unable to create the learning topic right now.",
        "error" => $error->getMessage(),
    ], 500);
}
?>

<?php
include "auth.php";

$userId = require_login("json");

$id = clamp_int(read_input("id", 0), 0, PHP_INT_MAX);

if ($id < 1) {
    json_response([
        "success" => false,
        "message" => "A valid topic id is required.",
    ], 422);
}

$transactionStarted = false;

try {
    $existingTopic = fetch_topic($conn, $id, $userId);

    if (!$existingTopic) {
        json_response([
            "success" => false,
            "message" => "The selected topic could not be found.",
        ], 404);
    }

    $payload = build_topic_payload($existingTopic);
    $errors = validate_topic_payload($payload);

    if (!empty($errors)) {
        json_response([
            "success" => false,
            "message" => implode(" ", $errors),
        ], 422);
    }

    $previousProgress = (int) $existingTopic["progress"];
    $progressChange = $payload["progress"] - $previousProgress;
    $activityDate = $payload["completion_date"] ?? date("Y-m-d");

    $conn->begin_transaction();
    $transactionStarted = true;

    $statement = $conn->prepare(
        "UPDATE learning_topics
        SET title = ?, category = ?, phase = ?, progress = ?, skill_level = ?, priority = ?, notes = ?, start_date = ?, target_date = ?, completion_date = ?
        WHERE id = ? AND user_id = ?"
    );

    $statement->bind_param(
        "sssissssssii",
        $payload["title"],
        $payload["category"],
        $payload["phase"],
        $payload["progress"],
        $payload["skill_level"],
        $payload["priority"],
        $payload["notes"],
        $payload["start_date"],
        $payload["target_date"],
        $payload["completion_date"],
        $id,
        $userId
    );
    $statement->execute();
    $statement->close();

    if ($progressChange !== 0) {
        $activityStatement = $conn->prepare(
            "INSERT INTO learning_activity (topic_id, user_id, activity_date, progress_change) VALUES (?, ?, ?, ?)"
        );
        $activityStatement->bind_param("iisi", $id, $userId, $activityDate, $progressChange);
        $activityStatement->execute();
        $activityStatement->close();
    }

    $conn->commit();

    json_response([
        "success" => true,
        "message" => "Learning topic updated successfully.",
        "data" => [
            "id" => $id,
            "progress_change" => $progressChange,
        ],
    ]);
} catch (Throwable $error) {
    if ($transactionStarted) {
        $conn->rollback();
    }

    json_response([
        "success" => false,
        "message" => "Unable to update the learning topic right now.",
        "error" => $error->getMessage(),
    ], 500);
}
?>

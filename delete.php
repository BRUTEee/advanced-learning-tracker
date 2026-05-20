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
    $topic = fetch_topic($conn, $id, $userId);

    if (!$topic) {
        json_response([
            "success" => false,
            "message" => "The selected topic could not be found.",
        ], 404);
    }

    $conn->begin_transaction();
    $transactionStarted = true;

    $activityStatement = $conn->prepare("DELETE FROM learning_activity WHERE topic_id = ? AND user_id = ?");
    $activityStatement->bind_param("ii", $id, $userId);
    $activityStatement->execute();
    $activityStatement->close();

    $topicStatement = $conn->prepare("DELETE FROM learning_topics WHERE id = ? AND user_id = ?");
    $topicStatement->bind_param("ii", $id, $userId);
    $topicStatement->execute();
    $topicStatement->close();

    $conn->commit();

    json_response([
        "success" => true,
        "message" => "Learning topic deleted successfully.",
    ]);
} catch (Throwable $error) {
    if ($transactionStarted) {
        $conn->rollback();
    }

    json_response([
        "success" => false,
        "message" => "Unable to delete the learning topic right now.",
        "error" => $error->getMessage(),
    ], 500);
}
?>

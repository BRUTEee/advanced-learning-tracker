<?php
date_default_timezone_set("Asia/Kolkata");

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$conn = new mysqli("localhost", "root", "", "learning_tracker");

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

function ensure_index(mysqli $conn, string $table, string $indexName, string $sql): void
{
    $result = $conn->query("SHOW INDEX FROM {$table} WHERE Key_name = '{$indexName}'");

    if ($result->num_rows === 0) {
        $conn->query($sql);
    }
}

function ensure_learning_tracker_schema(mysqli $conn): void
{
    static $checked = false;

    if ($checked) {
        return;
    }

    $checked = true;

    $conn->query(
        "CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            full_name VARCHAR(120) NOT NULL,
            email VARCHAR(190) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $tableChecks = [
        [
            "table" => "learning_topics",
            "column" => "user_id",
            "sql" => "ALTER TABLE learning_topics ADD COLUMN user_id INT NULL AFTER id",
        ],
        [
            "table" => "learning_topics",
            "column" => "target_date",
            "sql" => "ALTER TABLE learning_topics ADD COLUMN target_date DATE NULL AFTER start_date",
        ],
        [
            "table" => "learning_activity",
            "column" => "user_id",
            "sql" => "ALTER TABLE learning_activity ADD COLUMN user_id INT NULL AFTER topic_id",
        ],
        [
            "table" => "learning_stats",
            "column" => "user_id",
            "sql" => "ALTER TABLE learning_stats ADD COLUMN user_id INT NULL AFTER id",
        ],
        [
            "table" => "learning_topics",
            "column" => "created_at",
            "sql" => "ALTER TABLE learning_topics ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER completion_date",
        ],
        [
            "table" => "learning_activity",
            "column" => "created_at",
            "sql" => "ALTER TABLE learning_activity ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER progress_change",
        ],
    ];

    foreach ($tableChecks as $check) {
        $result = $conn->query(
            "SHOW COLUMNS FROM {$check['table']} LIKE '{$check['column']}'"
        );

        if ($result->num_rows === 0) {
            $conn->query($check["sql"]);
        }
    }

    $statsColumn = $conn->query("SHOW COLUMNS FROM learning_stats LIKE 'last_active_date'")->fetch_assoc();

    if ($statsColumn && strtoupper((string) ($statsColumn["Null"] ?? "YES")) !== "YES") {
        $conn->query("ALTER TABLE learning_stats MODIFY COLUMN last_active_date DATE NULL");
    }

    ensure_index(
        $conn,
        "learning_topics",
        "idx_learning_topics_user_phase",
        "CREATE INDEX idx_learning_topics_user_phase ON learning_topics (user_id, phase)"
    );
    ensure_index(
        $conn,
        "learning_topics",
        "idx_learning_topics_user_deadline",
        "CREATE INDEX idx_learning_topics_user_deadline ON learning_topics (user_id, target_date)"
    );
    ensure_index(
        $conn,
        "learning_activity",
        "idx_learning_activity_user_topic_date",
        "CREATE INDEX idx_learning_activity_user_topic_date ON learning_activity (user_id, topic_id, activity_date)"
    );
    ensure_index(
        $conn,
        "learning_stats",
        "idx_learning_stats_user_id",
        "CREATE INDEX idx_learning_stats_user_id ON learning_stats (user_id)"
    );
}

ensure_learning_tracker_schema($conn);

function json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode($payload);
    exit;
}

function read_input(string $key, $default = "")
{
    if (isset($_POST[$key])) {
        return is_string($_POST[$key]) ? trim($_POST[$key]) : $_POST[$key];
    }

    if (isset($_GET[$key])) {
        return is_string($_GET[$key]) ? trim($_GET[$key]) : $_GET[$key];
    }

    return $default;
}

function clamp_int($value, int $min, int $max): int
{
    $number = filter_var($value, FILTER_VALIDATE_INT);

    if ($number === false) {
        $number = $min;
    }

    return max($min, min($max, $number));
}

function limit_text($value, int $maxLength): string
{
    $text = trim((string) $value);

    if (function_exists("mb_substr")) {
        return mb_substr($text, 0, $maxLength);
    }

    return substr($text, 0, $maxLength);
}

function normalize_date($value, ?string $default = null): ?string
{
    $value = trim((string) $value);

    if ($value === "") {
        return $default;
    }

    $date = DateTime::createFromFormat("Y-m-d", $value);

    if ($date && $date->format("Y-m-d") === $value) {
        return $value;
    }

    return $default;
}

function normalize_enum(string $value, array $allowed, string $default): string
{
    return in_array($value, $allowed, true) ? $value : $default;
}

function build_topic_payload(array $fallback = []): array
{
    $today = date("Y-m-d");

    $title = limit_text(read_input("title", $fallback["title"] ?? ""), 250);
    $category = limit_text(read_input("category", $fallback["category"] ?? ""), 100);
    $phase = normalize_enum(
        (string) read_input("phase", $fallback["phase"] ?? "current"),
        ["past", "current", "future"],
        $fallback["phase"] ?? "current"
    );
    $progress = clamp_int(read_input("progress", $fallback["progress"] ?? 0), 0, 100);
    $skillLevel = normalize_enum(
        (string) read_input("skill_level", $fallback["skill_level"] ?? "beginner"),
        ["beginner", "intermediate", "advanced"],
        $fallback["skill_level"] ?? "beginner"
    );
    $priority = normalize_enum(
        (string) read_input("priority", $fallback["priority"] ?? "medium"),
        ["low", "medium", "high"],
        $fallback["priority"] ?? "medium"
    );
    $notes = limit_text(read_input("notes", $fallback["notes"] ?? ""), 5000);
    $startDate = normalize_date(
        read_input("start_date", $fallback["start_date"] ?? $today),
        $fallback["start_date"] ?? $today
    );
    $targetDate = normalize_date(
        read_input("target_date", $fallback["target_date"] ?? ""),
        $fallback["target_date"] ?? null
    );
    $completionInput = read_input("completion_date", $fallback["completion_date"] ?? "");
    $completionDate = normalize_date($completionInput, $fallback["completion_date"] ?? null);

    if ($progress >= 100 || $phase === "past") {
        $progress = 100;
        $phase = "past";
        $completionDate = $completionDate ?? $today;
    } else {
        $completionDate = null;
    }

    return [
        "title" => $title,
        "category" => $category,
        "phase" => $phase,
        "progress" => $progress,
        "skill_level" => $skillLevel,
        "priority" => $priority,
        "notes" => $notes,
        "start_date" => $startDate,
        "target_date" => $targetDate,
        "completion_date" => $completionDate,
    ];
}

function validate_topic_payload(array $payload): array
{
    $errors = [];

    if ($payload["title"] === "") {
        $errors[] = "Topic title is required.";
    }

    if ($payload["category"] === "") {
        $errors[] = "Category is required.";
    }

    if ($payload["start_date"] === null) {
        $errors[] = "A valid start date is required.";
    }

    if (
        $payload["target_date"] !== null &&
        $payload["start_date"] !== null &&
        $payload["target_date"] < $payload["start_date"]
    ) {
        $errors[] = "Target deadline cannot be earlier than the start date.";
    }

    if (
        $payload["completion_date"] !== null &&
        $payload["start_date"] !== null &&
        $payload["completion_date"] < $payload["start_date"]
    ) {
        $errors[] = "Completed on date cannot be earlier than the start date.";
    }

    return $errors;
}

function fetch_topic(mysqli $conn, int $id, ?int $userId = null): ?array
{
    if ($userId === null) {
        $statement = $conn->prepare("SELECT * FROM learning_topics WHERE id = ?");
        $statement->bind_param("i", $id);
    } else {
        $statement = $conn->prepare("SELECT * FROM learning_topics WHERE id = ? AND user_id = ?");
        $statement->bind_param("ii", $id, $userId);
    }

    $statement->execute();
    $result = $statement->get_result();
    $topic = $result->fetch_assoc();
    $statement->close();

    return $topic ?: null;
}

function bind_params(mysqli_stmt $statement, string $types, array $values): void
{
    if ($types === "") {
        return;
    }

    $statement->bind_param($types, ...$values);
}
?>

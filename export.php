<?php
include "auth.php";

$userId = require_login("page");

function csv_safe_value($value): string
{
    $text = trim((string) $value);
    $text = preg_replace("/\r\n|\r|\n/", " | ", $text);

    if ($text === "") {
        return "Not set";
    }

    if (preg_match('/^[=+\-@]/', $text) === 1) {
        $text = " " . $text;
    }

    return $text;
}

function csv_date_text($value): string
{
    $value = trim((string) $value);

    if ($value === "") {
        return "Not set";
    }

    try {
        $date = new DateTime($value);
    } catch (Throwable $error) {
        return csv_safe_value($value);
    }

    $formatted = $date->format(strlen($value) > 10 ? "d M Y, h:i A" : "d M Y");

    return "\t" . $formatted;
}

function csv_file_token(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace("/[^a-z0-9]+/", "-", $value);
    $value = trim((string) $value, "-");

    return $value !== "" ? $value : "user";
}

function csv_status(array $row): string
{
    if (($row["phase"] ?? "") === "past" || (int) ($row["progress"] ?? 0) >= 100) {
        return "Completed";
    }

    if (($row["phase"] ?? "") === "current") {
        return "In Progress";
    }

    return "Planned";
}

function csv_deadline_status(array $row): string
{
    if (csv_status($row) === "Completed") {
        return "Completed";
    }

    if (empty($row["target_date"])) {
        return "No deadline";
    }

    try {
        $today = new DateTimeImmutable("today");
        $targetDate = new DateTimeImmutable($row["target_date"]);
    } catch (Throwable $error) {
        return "Not set";
    }

    if ($targetDate < $today) {
        return "Overdue";
    }

    if ($targetDate <= $today->modify("+7 days")) {
        return "Due soon";
    }

    return "Upcoming";
}

function csv_days_to_deadline(array $row): string
{
    if (csv_status($row) === "Completed" || empty($row["target_date"])) {
        return "Not set";
    }

    try {
        $today = new DateTimeImmutable("today");
        $targetDate = new DateTimeImmutable($row["target_date"]);
    } catch (Throwable $error) {
        return "Not set";
    }

    return (string) $today->diff($targetDate)->format("%r%a");
}

try {
    $search = (string) read_input("search", "");
    $phase = (string) read_input("phase", "all");
    $priority = (string) read_input("priority", "all");
    $category = (string) read_input("category", "all");
    $deadlineStatus = (string) read_input("deadline_status", "all");
    $sort = (string) read_input("sort", "roadmap");

    $sortMap = [
        "recent" => "lt.created_at DESC, lt.id DESC",
        "title" => "lt.title ASC",
        "progress_desc" => "lt.progress DESC, lt.created_at DESC",
        "progress_asc" => "lt.progress ASC, lt.created_at DESC",
        "priority" => "FIELD(lt.priority, 'high', 'medium', 'low'), FIELD(lt.phase, 'current', 'future', 'past'), lt.progress ASC, lt.created_at DESC",
        "deadline_soonest" => "CASE WHEN lt.phase = 'past' OR lt.progress >= 100 OR lt.target_date IS NULL THEN 1 ELSE 0 END ASC, lt.target_date ASC, FIELD(lt.priority, 'high', 'medium', 'low'), lt.created_at DESC",
        "deadline_latest" => "CASE WHEN lt.phase = 'past' OR lt.progress >= 100 OR lt.target_date IS NULL THEN 1 ELSE 0 END ASC, lt.target_date DESC, FIELD(lt.priority, 'high', 'medium', 'low'), lt.created_at DESC",
        "roadmap" => "FIELD(lt.phase, 'current', 'future', 'past'), CASE WHEN lt.phase <> 'past' AND lt.progress < 100 AND lt.target_date IS NOT NULL AND lt.target_date < CURDATE() THEN 0 WHEN lt.phase <> 'past' AND lt.progress < 100 AND lt.target_date IS NOT NULL THEN 1 ELSE 2 END, COALESCE(lt.target_date, '9999-12-31') ASC, FIELD(lt.priority, 'high', 'medium', 'low'), lt.progress ASC, lt.created_at DESC",
    ];

    $orderBy = $sortMap[$sort] ?? $sortMap["roadmap"];
    $where = ["lt.user_id = ?"];
    $types = "ii";
    $params = [$userId, $userId];

    if ($search !== "") {
        $where[] = "(lt.title LIKE ? OR lt.category LIKE ? OR lt.notes LIKE ?)";
        $searchValue = "%" . $search . "%";
        $types .= "sss";
        $params[] = $searchValue;
        $params[] = $searchValue;
        $params[] = $searchValue;
    }

    if (in_array($phase, ["past", "current", "future"], true)) {
        $where[] = "lt.phase = ?";
        $types .= "s";
        $params[] = $phase;
    }

    if (in_array($priority, ["low", "medium", "high"], true)) {
        $where[] = "lt.priority = ?";
        $types .= "s";
        $params[] = $priority;
    }

    if ($category !== "" && $category !== "all") {
        $where[] = "lt.category = ?";
        $types .= "s";
        $params[] = $category;
    }

    switch ($deadlineStatus) {
        case "overdue":
            $where[] = "lt.phase <> 'past' AND lt.progress < 100 AND lt.target_date IS NOT NULL AND lt.target_date < CURDATE()";
            break;
        case "due_soon":
            $where[] = "lt.phase <> 'past' AND lt.progress < 100 AND lt.target_date IS NOT NULL AND lt.target_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)";
            break;
        case "upcoming":
            $where[] = "lt.phase <> 'past' AND lt.progress < 100 AND lt.target_date IS NOT NULL AND lt.target_date > DATE_ADD(CURDATE(), INTERVAL 7 DAY)";
            break;
        case "no_deadline":
            $where[] = "lt.phase <> 'past' AND lt.progress < 100 AND lt.target_date IS NULL";
            break;
        case "completed":
            $where[] = "(lt.phase = 'past' OR lt.progress >= 100)";
            break;
    }

    $sql = "
        SELECT
            lt.id,
            lt.title,
            lt.category,
            lt.phase,
            lt.progress,
            lt.skill_level,
            lt.priority,
            lt.notes,
            lt.start_date,
            lt.target_date,
            lt.completion_date,
            lt.created_at,
            COALESCE(activity.last_activity_date, CASE WHEN lt.phase = 'future' THEN NULL ELSE lt.start_date END) AS last_activity_date,
            COALESCE(activity.activity_entries, 0) AS activity_entries
        FROM learning_topics lt
        LEFT JOIN (
            SELECT topic_id, MAX(activity_date) AS last_activity_date, COUNT(*) AS activity_entries
            FROM learning_activity
            WHERE user_id = ?
            GROUP BY topic_id
        ) AS activity ON activity.topic_id = lt.id
    ";

    if (!empty($where)) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }

    $sql .= " ORDER BY " . $orderBy;

    $statement = $conn->prepare($sql);
    bind_params($statement, $types, $params);
    $statement->execute();
    $result = $statement->get_result();

    $fileName = "learning-roadmap-" . csv_file_token(current_user_name()) . "-" . date("Ymd-His") . ".csv";

    header("Content-Type: text/csv; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"" . $fileName . "\"");

    $output = fopen("php://output", "w");
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, [
        "ID",
        "Title",
        "Category",
        "Phase",
        "Status",
        "Progress %",
        "Skill Level",
        "Priority",
        "Start Date",
        "Target Deadline",
        "Deadline Status",
        "Days To Deadline",
        "Last Activity Date",
        "Completed On",
        "Activity Entries",
        "Notes",
    ]);

    while ($row = $result->fetch_assoc()) {
        fputcsv($output, [
            (int) $row["id"],
            csv_safe_value($row["title"]),
            csv_safe_value($row["category"]),
            csv_safe_value(ucwords(str_replace("_", " ", $row["phase"]))),
            csv_status($row),
            (int) $row["progress"],
            csv_safe_value(ucwords(str_replace("_", " ", $row["skill_level"]))),
            csv_safe_value(ucwords(str_replace("_", " ", $row["priority"]))),
            csv_date_text($row["start_date"]),
            csv_date_text($row["target_date"]),
            csv_deadline_status($row),
            csv_days_to_deadline($row),
            csv_date_text($row["last_activity_date"]),
            csv_date_text($row["completion_date"]),
            (int) $row["activity_entries"],
            csv_safe_value($row["notes"]),
        ]);
    }

    fclose($output);
    $statement->close();
    exit;
} catch (Throwable $error) {
    json_response([
        "success" => false,
        "message" => "Unable to export the CSV right now.",
        "error" => $error->getMessage(),
    ], 500);
}
?>

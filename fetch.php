<?php
include "auth.php";

$userId = require_login("json");

function fetch_distinct_values(mysqli $conn, int $userId, string $column): array
{
    $allowedColumns = ["category", "phase", "priority", "skill_level"];

    if (!in_array($column, $allowedColumns, true)) {
        return [];
    }

    $statement = $conn->prepare(
        "SELECT DISTINCT {$column} AS value
        FROM learning_topics
        WHERE user_id = ? AND {$column} IS NOT NULL AND {$column} <> ''
        ORDER BY {$column} ASC"
    );
    $statement->bind_param("i", $userId);
    $statement->execute();
    $result = $statement->get_result();

    $values = [];

    while ($row = $result->fetch_assoc()) {
        $values[] = $row["value"];
    }

    $statement->close();

    return $values;
}

try {
    $search = (string) read_input("search", "");
    $phase = (string) read_input("phase", "all");
    $priority = (string) read_input("priority", "all");
    $category = (string) read_input("category", "all");
    $sort = (string) read_input("sort", "roadmap");
    $deadlineStatus = (string) read_input("deadline_status", "all");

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
            lt.*,
            COALESCE(activity.last_activity_date, CASE WHEN lt.phase = 'future' THEN NULL ELSE lt.start_date END) AS last_activity_date,
            COALESCE(activity.activity_entries, 0) AS activity_entries,
            CASE
                WHEN lt.phase = 'past' OR lt.progress >= 100 THEN 'completed'
                WHEN lt.target_date IS NULL THEN 'no_deadline'
                WHEN lt.target_date < CURDATE() THEN 'overdue'
                WHEN lt.target_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY) THEN 'due_soon'
                ELSE 'upcoming'
            END AS deadline_status,
            CASE
                WHEN lt.phase = 'past' OR lt.progress >= 100 OR lt.target_date IS NULL THEN NULL
                ELSE DATEDIFF(lt.target_date, CURDATE())
            END AS days_to_deadline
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
    $topics = [];

    while ($row = $result->fetch_assoc()) {
        $row["id"] = (int) $row["id"];
        $row["progress"] = (int) $row["progress"];
        $row["activity_entries"] = (int) $row["activity_entries"];
        $row["days_to_deadline"] = $row["days_to_deadline"] !== null ? (int) $row["days_to_deadline"] : null;
        $topics[] = $row;
    }

    $statement->close();

    json_response([
        "success" => true,
        "message" => "Topics loaded successfully.",
        "data" => $topics,
        "meta" => [
            "filtered_total" => count($topics),
            "categories" => fetch_distinct_values($conn, $userId, "category"),
        ],
    ]);
} catch (Throwable $error) {
    json_response([
        "success" => false,
        "message" => "Unable to load the learning topics right now.",
        "error" => $error->getMessage(),
    ], 500);
}
?>

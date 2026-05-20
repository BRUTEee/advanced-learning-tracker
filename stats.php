<?php
include "auth.php";

$userId = require_login("json");

function fetch_breakdown(mysqli $conn, string $sql): array
{
    $result = $conn->query($sql);
    $rows = [];

    while ($row = $result->fetch_assoc()) {
        $rows[] = [
            "label" => $row["label"],
            "count" => (int) $row["count"],
        ];
    }

    return $rows;
}

function calculate_streaks(array $dates): array
{
    if (empty($dates)) {
        return [
            "current" => 0,
            "longest" => 0,
            "last_active_date" => null,
        ];
    }

    $uniqueDates = array_values(array_unique($dates));
    sort($uniqueDates);

    $longest = 0;
    $run = 0;
    $previous = null;

    foreach ($uniqueDates as $date) {
        if ($previous === null) {
            $run = 1;
        } else {
            $previousDate = new DateTimeImmutable($previous);
            $currentDate = new DateTimeImmutable($date);
            $run = $previousDate->diff($currentDate)->days === 1 ? $run + 1 : 1;
        }

        $longest = max($longest, $run);
        $previous = $date;
    }

    rsort($uniqueDates);
    $latestDate = $uniqueDates[0];
    $today = new DateTimeImmutable("today");
    $latest = new DateTimeImmutable($latestDate);
    $daysSinceLatest = $today->diff($latest)->days;
    $current = 0;

    if ($daysSinceLatest <= 1) {
        $current = 1;
        $expected = $latest->modify("-1 day");

        for ($index = 1; $index < count($uniqueDates); $index++) {
            if ($uniqueDates[$index] === $expected->format("Y-m-d")) {
                $current++;
                $expected = $expected->modify("-1 day");
                continue;
            }

            break;
        }
    }

    return [
        "current" => $current,
        "longest" => $longest,
        "last_active_date" => $latestDate,
    ];
}

function sync_learning_stats(mysqli $conn, int $userId, array $streaks): void
{
    $existingStatement = $conn->prepare("SELECT id FROM learning_stats WHERE user_id = ? ORDER BY id ASC LIMIT 1");
    $existingStatement->bind_param("i", $userId);
    $existingStatement->execute();
    $result = $existingStatement->get_result();
    $row = $result->fetch_assoc();
    $existingStatement->close();

    if ($row) {
        $statement = $conn->prepare(
            "UPDATE learning_stats SET current_streak = ?, longest_streak = ?, last_active_date = ? WHERE id = ?"
        );
        $statement->bind_param(
            "iisi",
            $streaks["current"],
            $streaks["longest"],
            $streaks["last_active_date"],
            $row["id"]
        );
        $statement->execute();
        $statement->close();
        return;
    }

    $statement = $conn->prepare(
        "INSERT INTO learning_stats (user_id, current_streak, longest_streak, last_active_date) VALUES (?, ?, ?, ?)"
    );
    $statement->bind_param(
        "iiis",
        $userId,
        $streaks["current"],
        $streaks["longest"],
        $streaks["last_active_date"]
    );
    $statement->execute();
    $statement->close();
}

try {
    $overview = $conn->query(
        "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN phase = 'past' OR progress >= 100 THEN 1 ELSE 0 END) AS completed,
            SUM(CASE WHEN phase = 'current' THEN 1 ELSE 0 END) AS current_topics,
            SUM(CASE WHEN phase = 'future' THEN 1 ELSE 0 END) AS future_topics,
            SUM(CASE WHEN priority = 'high' THEN 1 ELSE 0 END) AS high_priority_total,
            SUM(CASE WHEN phase <> 'past' AND progress < 100 AND target_date IS NOT NULL AND target_date < CURDATE() THEN 1 ELSE 0 END) AS overdue_total,
            SUM(CASE WHEN phase <> 'past' AND progress < 100 AND target_date IS NOT NULL AND target_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS due_soon_total,
            SUM(CASE WHEN phase <> 'past' AND progress < 100 AND target_date IS NOT NULL AND target_date > DATE_ADD(CURDATE(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS upcoming_deadline_total,
            SUM(CASE WHEN phase <> 'past' AND progress < 100 AND target_date IS NULL THEN 1 ELSE 0 END) AS no_deadline_total,
            COALESCE(ROUND(AVG(progress)), 0) AS average_progress
        FROM learning_topics
        WHERE user_id = {$userId}"
    )->fetch_assoc();

    $total = (int) ($overview["total"] ?? 0);
    $completed = (int) ($overview["completed"] ?? 0);
    $currentTopics = (int) ($overview["current_topics"] ?? 0);
    $futureTopics = (int) ($overview["future_topics"] ?? 0);
    $highPriority = (int) ($overview["high_priority_total"] ?? 0);
    $overdueTotal = (int) ($overview["overdue_total"] ?? 0);
    $dueSoonTotal = (int) ($overview["due_soon_total"] ?? 0);
    $upcomingDeadlineTotal = (int) ($overview["upcoming_deadline_total"] ?? 0);
    $noDeadlineTotal = (int) ($overview["no_deadline_total"] ?? 0);
    $averageProgress = (int) ($overview["average_progress"] ?? 0);
    $completionRate = $total > 0 ? (int) round(($completed / $total) * 100) : 0;

    $categories = fetch_breakdown(
        $conn,
        "SELECT category AS label, COUNT(*) AS count
        FROM learning_topics
        WHERE user_id = {$userId}
        GROUP BY category
        ORDER BY count DESC, category ASC"
    );
    $phases = fetch_breakdown(
        $conn,
        "SELECT phase AS label, COUNT(*) AS count
        FROM learning_topics
        WHERE user_id = {$userId}
        GROUP BY phase
        ORDER BY FIELD(phase, 'current', 'future', 'past')"
    );
    $priorities = fetch_breakdown(
        $conn,
        "SELECT priority AS label, COUNT(*) AS count
        FROM learning_topics
        WHERE user_id = {$userId}
        GROUP BY priority
        ORDER BY FIELD(priority, 'high', 'medium', 'low')"
    );
    $skillLevels = fetch_breakdown(
        $conn,
        "SELECT skill_level AS label, COUNT(*) AS count
        FROM learning_topics
        WHERE user_id = {$userId}
        GROUP BY skill_level
        ORDER BY FIELD(skill_level, 'beginner', 'intermediate', 'advanced')"
    );
    $deadlineStatuses = [
        ["label" => "overdue", "count" => $overdueTotal],
        ["label" => "due_soon", "count" => $dueSoonTotal],
        ["label" => "upcoming", "count" => $upcomingDeadlineTotal],
        ["label" => "no_deadline", "count" => $noDeadlineTotal],
    ];

    $activityDateResult = $conn->query(
        "SELECT DISTINCT activity_date
        FROM learning_activity
        WHERE user_id = {$userId}
        ORDER BY activity_date DESC"
    );

    $activityDates = [];

    while ($row = $activityDateResult->fetch_assoc()) {
        $activityDates[] = $row["activity_date"];
    }

    $streaks = calculate_streaks($activityDates);
    sync_learning_stats($conn, $userId, $streaks);

    $momentumRow = $conn->query(
        "SELECT COALESCE(SUM(GREATEST(progress_change, 0)), 0) AS weekly_momentum
        FROM learning_activity
        WHERE user_id = {$userId} AND activity_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)"
    )->fetch_assoc();

    $focusResult = $conn->query(
        "SELECT
            id,
            title,
            category,
            phase,
            progress,
            priority,
            skill_level,
            target_date,
            CASE
                WHEN target_date IS NULL THEN 'no_deadline'
                WHEN target_date < CURDATE() THEN 'overdue'
                WHEN target_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY) THEN 'due_soon'
                ELSE 'upcoming'
            END AS deadline_status,
            CASE
                WHEN target_date IS NULL THEN NULL
                ELSE DATEDIFF(target_date, CURDATE())
            END AS days_to_deadline
        FROM learning_topics
        WHERE user_id = {$userId} AND phase <> 'past' AND progress < 100
        ORDER BY
            CASE
                WHEN target_date IS NULL THEN 3
                WHEN target_date < CURDATE() THEN 0
                WHEN target_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY) THEN 1
                ELSE 2
            END,
            COALESCE(target_date, '9999-12-31') ASC,
            FIELD(priority, 'high', 'medium', 'low'),
            progress ASC
        LIMIT 3"
    );

    $focusTopics = [];

    while ($row = $focusResult->fetch_assoc()) {
        $row["id"] = (int) $row["id"];
        $row["progress"] = (int) $row["progress"];
        $row["days_to_deadline"] = $row["days_to_deadline"] !== null ? (int) $row["days_to_deadline"] : null;
        $focusTopics[] = $row;
    }

    $recentActivityResult = $conn->query(
        "SELECT la.activity_date, la.progress_change, lt.title, lt.phase, lt.progress, lt.priority
        FROM learning_activity la
        INNER JOIN learning_topics lt ON lt.id = la.topic_id
        WHERE la.user_id = {$userId} AND lt.user_id = {$userId}
        ORDER BY la.activity_date DESC, la.id DESC
        LIMIT 4"
    );

    $recentActivity = [];

    while ($row = $recentActivityResult->fetch_assoc()) {
        $row["progress_change"] = (int) $row["progress_change"];
        $row["progress"] = (int) $row["progress"];
        $recentActivity[] = $row;
    }

    $summary = $total > 0
        ? sprintf(
            "You have %d mapped topics, %d completed, %d overdue, and %d due within the next 7 days.",
            $total,
            $completed,
            $overdueTotal,
            $dueSoonTotal
        )
        : "Start with your first learning topic to unlock analytics, roadmap insights, streak tracking, and deadline tracking.";

    json_response([
        "success" => true,
        "message" => "Learning analytics loaded successfully.",
        "data" => [
            "total" => $total,
            "completed" => $completed,
            "current" => $currentTopics,
            "future" => $futureTopics,
            "high_priority" => $highPriority,
            "overdue" => $overdueTotal,
            "due_soon" => $dueSoonTotal,
            "upcoming_deadlines" => $upcomingDeadlineTotal,
            "no_deadline" => $noDeadlineTotal,
            "average_progress" => $averageProgress,
            "completion_rate" => $completionRate,
            "streak" => $streaks["current"],
            "longest_streak" => $streaks["longest"],
            "last_active_date" => $streaks["last_active_date"],
            "weekly_momentum" => (int) ($momentumRow["weekly_momentum"] ?? 0),
            "categories" => $categories,
            "phases" => $phases,
            "priorities" => $priorities,
            "skill_levels" => $skillLevels,
            "deadline_statuses" => $deadlineStatuses,
            "focus_topics" => $focusTopics,
            "recent_activity" => $recentActivity,
            "resume_summary" => $summary,
            "generated_on" => date("Y-m-d H:i:s"),
        ],
    ]);
} catch (Throwable $error) {
    json_response([
        "success" => false,
        "message" => "Unable to load the analytics dashboard right now.",
        "error" => $error->getMessage(),
    ], 500);
}
?>

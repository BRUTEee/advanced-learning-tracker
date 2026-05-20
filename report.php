<?php
include "auth.php";

$userId = require_login("page");

function report_escape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

function report_label(?string $value): string
{
    if ($value === null || $value === "") {
        return "Not set";
    }

    return ucwords(str_replace("_", " ", $value));
}

function report_date(?string $value): string
{
    if ($value === null || $value === "") {
        return "-";
    }

    try {
        $date = new DateTime($value);
    } catch (Throwable $error) {
        return $value;
    }

    return $date->format(strlen($value) > 10 ? "d M Y, h:i A" : "d M Y");
}

function build_report_filters(): array
{
    return [
        "search" => (string) read_input("search", ""),
        "phase" => (string) read_input("phase", "all"),
        "priority" => (string) read_input("priority", "all"),
        "category" => (string) read_input("category", "all"),
        "deadline_status" => (string) read_input("deadline_status", "all"),
        "sort" => (string) read_input("sort", "roadmap"),
    ];
}

function query_report_topics(mysqli $conn, int $userId, array $filters): array
{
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

    $orderBy = $sortMap[$filters["sort"]] ?? $sortMap["roadmap"];
    $where = ["lt.user_id = ?"];
    $types = "ii";
    $params = [$userId, $userId];

    if ($filters["search"] !== "") {
        $where[] = "(lt.title LIKE ? OR lt.category LIKE ? OR lt.notes LIKE ?)";
        $searchValue = "%" . $filters["search"] . "%";
        $types .= "sss";
        $params[] = $searchValue;
        $params[] = $searchValue;
        $params[] = $searchValue;
    }

    if (in_array($filters["phase"], ["past", "current", "future"], true)) {
        $where[] = "lt.phase = ?";
        $types .= "s";
        $params[] = $filters["phase"];
    }

    if (in_array($filters["priority"], ["low", "medium", "high"], true)) {
        $where[] = "lt.priority = ?";
        $types .= "s";
        $params[] = $filters["priority"];
    }

    if ($filters["category"] !== "" && $filters["category"] !== "all") {
        $where[] = "lt.category = ?";
        $types .= "s";
        $params[] = $filters["category"];
    }

    switch ($filters["deadline_status"]) {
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
    $topics = [];

    while ($row = $result->fetch_assoc()) {
        $row["id"] = (int) $row["id"];
        $row["progress"] = (int) $row["progress"];
        $row["activity_entries"] = (int) $row["activity_entries"];
        $topics[] = $row;
    }

    $statement->close();

    return $topics;
}

function count_breakdown(array $topics, string $field): array
{
    $counts = [];

    foreach ($topics as $topic) {
        $label = trim((string) ($topic[$field] ?? ""));
        $label = $label !== "" ? $label : "Not set";
        $counts[$label] = ($counts[$label] ?? 0) + 1;
    }

    arsort($counts);

    return $counts;
}

function topic_status(array $topic): string
{
    if (($topic["phase"] ?? "") === "past" || (int) ($topic["progress"] ?? 0) >= 100) {
        return "Completed";
    }

    if (($topic["phase"] ?? "") === "current") {
        return "In Progress";
    }

    return "Planned";
}

function report_deadline_status(array $topic): string
{
    if (topic_status($topic) === "Completed") {
        return "Completed";
    }

    if (empty($topic["target_date"])) {
        return "No Deadline";
    }

    try {
        $today = new DateTimeImmutable("today");
        $targetDate = new DateTimeImmutable($topic["target_date"]);
    } catch (Throwable $error) {
        return "Not set";
    }

    if ($targetDate < $today) {
        return "Overdue";
    }

    if ($targetDate <= $today->modify("+7 days")) {
        return "Due Soon";
    }

    return "Upcoming";
}

function report_deadline_copy(array $topic): string
{
    $status = report_deadline_status($topic);

    if ($status === "Completed") {
        return $topic["completion_date"]
            ? "Completed on " . report_date($topic["completion_date"])
            : "Completed";
    }

    if ($status === "No Deadline") {
        return "No target deadline set";
    }

    try {
        $today = new DateTimeImmutable("today");
        $targetDate = new DateTimeImmutable($topic["target_date"]);
        $days = (int) $today->diff($targetDate)->format("%r%a");
    } catch (Throwable $error) {
        return "Target " . report_date($topic["target_date"] ?? null);
    }

    if ($status === "Overdue") {
        $days = abs($days);
        return "Overdue by " . $days . " day" . ($days === 1 ? "" : "s") . " | target " . report_date($topic["target_date"]);
    }

    if ($status === "Due Soon") {
        if ($days === 0) {
            return "Due today | target " . report_date($topic["target_date"]);
        }

        return "Due in " . $days . " day" . ($days === 1 ? "" : "s") . " | target " . report_date($topic["target_date"]);
    }

    return "Upcoming | target " . report_date($topic["target_date"]);
}

function build_focus_topics(array $topics): array
{
    $priorityOrder = ["high" => 0, "medium" => 1, "low" => 2];
    $phaseOrder = ["current" => 0, "future" => 1, "past" => 2];

    $pending = array_values(array_filter($topics, static function ($topic) {
        return topic_status($topic) !== "Completed";
    }));

    usort($pending, static function ($left, $right) use ($priorityOrder, $phaseOrder) {
        $leftPriority = $priorityOrder[$left["priority"]] ?? 9;
        $rightPriority = $priorityOrder[$right["priority"]] ?? 9;

        if ($leftPriority !== $rightPriority) {
            return $leftPriority <=> $rightPriority;
        }

        $leftPhase = $phaseOrder[$left["phase"]] ?? 9;
        $rightPhase = $phaseOrder[$right["phase"]] ?? 9;

        if ($leftPhase !== $rightPhase) {
            return $leftPhase <=> $rightPhase;
        }

        $leftProgress = (int) ($left["progress"] ?? 0);
        $rightProgress = (int) ($right["progress"] ?? 0);

        if ($leftProgress !== $rightProgress) {
            return $leftProgress <=> $rightProgress;
        }

        return strcmp((string) ($left["title"] ?? ""), (string) ($right["title"] ?? ""));
    });

    return array_slice($pending, 0, 5);
}

$filters = build_report_filters();
$topics = query_report_topics($conn, $userId, $filters);
$total = count($topics);
$completed = 0;
$current = 0;
$future = 0;
$progressSum = 0;
$highPriority = 0;
$overdue = 0;
$dueSoon = 0;
$latestActivity = null;
$earliestStart = null;

foreach ($topics as $topic) {
    $progressSum += (int) $topic["progress"];

    if (topic_status($topic) === "Completed") {
        $completed++;
    }

    if (($topic["phase"] ?? "") === "current") {
        $current++;
    }

    if (($topic["phase"] ?? "") === "future") {
        $future++;
    }

    if (($topic["priority"] ?? "") === "high") {
        $highPriority++;
    }

    $deadlineStatus = report_deadline_status($topic);

    if ($deadlineStatus === "Overdue") {
        $overdue++;
    }

    if ($deadlineStatus === "Due Soon") {
        $dueSoon++;
    }

    if (($topic["last_activity_date"] ?? "") !== "" && ($latestActivity === null || $topic["last_activity_date"] > $latestActivity)) {
        $latestActivity = $topic["last_activity_date"];
    }

    if (($topic["start_date"] ?? "") !== "" && ($earliestStart === null || $topic["start_date"] < $earliestStart)) {
        $earliestStart = $topic["start_date"];
    }
}

$averageProgress = $total > 0 ? (int) round($progressSum / $total) : 0;
$completionRate = $total > 0 ? (int) round(($completed / $total) * 100) : 0;
$categoryCounts = count_breakdown($topics, "category");
$phaseCounts = count_breakdown($topics, "phase");
$focusTopics = build_focus_topics($topics);
$generatedAt = date("d M Y, h:i A");
$reportOwner = trim(current_user_name()) !== "" ? current_user_name() : current_user_email();
$autoprint = read_input("autoprint", "0") === "1";

$filterBadges = [];

if ($filters["search"] !== "") {
    $filterBadges[] = "Search: " . $filters["search"];
}

if ($filters["phase"] !== "all") {
    $filterBadges[] = "Phase: " . report_label($filters["phase"]);
}

if ($filters["priority"] !== "all") {
    $filterBadges[] = "Priority: " . report_label($filters["priority"]);
}

if ($filters["category"] !== "all" && $filters["category"] !== "") {
    $filterBadges[] = "Category: " . $filters["category"];
}

if ($filters["deadline_status"] !== "all") {
    $filterBadges[] = "Deadline: " . report_label($filters["deadline_status"]);
}

if ($filters["sort"] !== "roadmap") {
    $filterBadges[] = "Sort: " . report_label($filters["sort"]);
}

if (empty($filterBadges)) {
    $filterBadges[] = "Showing all topics";
}

$summaryParts = [];
$summaryParts[] = $total . " topic(s) in this view";
$summaryParts[] = $completed . " completed";
$summaryParts[] = $current . " currently active";
$summaryParts[] = $future . " planned next";
$summaryParts[] = $averageProgress . "% average progress";
$summaryParts[] = $overdue . " overdue";
$summaryParts[] = $dueSoon . " due soon";

if ($highPriority > 0) {
    $summaryParts[] = $highPriority . " high-priority item(s)";
}

$snapshotSummary = implode(" | ", $summaryParts) . ".";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Advanced Personal Learning Analytics and Roadmap Tracker - Learning Roadmap Report</title>
    <style>
        :root {
            color-scheme: light;
            --ink: #17324b;
            --muted: #617180;
            --line: #d8dee5;
            --soft: #f5f7f9;
            --soft-strong: #eef4f7;
            --accent: #ff6b57;
            --accent-soft: #fff2ed;
            --teal: #139c94;
            --teal-soft: #eef9f7;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 24px;
            font-family: "Trebuchet MS", "Segoe UI", sans-serif;
            color: var(--ink);
            background: #f7f3ef;
        }

        .report-shell {
            max-width: 1180px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid var(--line);
            box-shadow: 0 18px 40px rgba(23, 50, 75, 0.08);
        }

        .toolbar {
            display: flex;
            justify-content: flex-end;
            gap: 12px;
            padding: 18px 28px 0;
        }

        .toolbar button {
            border: 1px solid var(--line);
            background: #fff;
            color: var(--ink);
            padding: 10px 14px;
            border-radius: 999px;
            font: inherit;
            font-weight: 700;
            cursor: pointer;
        }

        .report-header {
            padding: 28px;
            border-bottom: 1px solid var(--line);
            background: linear-gradient(135deg, rgba(255, 107, 87, 0.1), rgba(19, 156, 148, 0.08));
        }

        .eyebrow {
            margin: 0 0 10px;
            text-transform: uppercase;
            letter-spacing: 0.18em;
            font-size: 0.76rem;
            font-weight: 700;
            color: var(--teal);
        }

        h1 {
            margin: 0;
            font-size: 2.1rem;
            line-height: 1.1;
        }

        .report-subtitle {
            margin: 14px 0 0;
            color: var(--muted);
            line-height: 1.7;
            max-width: 78ch;
        }

        .report-owner {
            margin: 12px 0 0;
            color: var(--ink);
            font-weight: 700;
        }

        .report-meta {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            margin-top: 18px;
            flex-wrap: wrap;
            color: var(--muted);
            font-size: 0.95rem;
        }

        .section {
            padding: 24px 28px;
            border-top: 1px solid var(--line);
        }

        .section-title {
            margin: 0 0 14px;
            font-size: 1.25rem;
        }

        .overview-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
            gap: 14px;
        }

        .stat-card,
        .info-card,
        .table-card {
            border: 1px solid var(--line);
            border-radius: 18px;
            background: #ffffff;
        }

        .stat-card {
            padding: 16px;
            background: var(--soft);
        }

        .stat-card span {
            display: block;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--muted);
        }

        .stat-card strong {
            display: block;
            margin-top: 8px;
            font-size: 1.75rem;
        }

        .stat-card small {
            display: block;
            margin-top: 8px;
            color: var(--muted);
            line-height: 1.5;
        }

        .scope-grid,
        .insight-grid {
            display: grid;
            grid-template-columns: 1.2fr 1fr;
            gap: 18px;
        }

        .info-card {
            padding: 18px;
        }

        .info-card h2,
        .table-card h2 {
            margin: 0 0 12px;
            font-size: 1.14rem;
        }

        .info-card p {
            margin: 0;
            color: var(--muted);
            line-height: 1.75;
        }

        .filters {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 12px;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            padding: 8px 12px;
            border-radius: 999px;
            background: var(--accent-soft);
            color: #944630;
            font-weight: 700;
            font-size: 0.9rem;
        }

        .meta-strip {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 14px;
        }

        .meta-pill {
            padding: 9px 12px;
            border-radius: 14px;
            background: var(--soft-strong);
            font-size: 0.92rem;
            color: var(--ink);
        }

        .focus-list,
        .breakdown-list {
            display: grid;
            gap: 12px;
        }

        .focus-item,
        .breakdown-item {
            display: flex;
            justify-content: space-between;
            gap: 14px;
            padding: 14px 16px;
            border-radius: 14px;
            background: var(--soft);
        }

        .focus-item strong,
        .breakdown-item strong {
            display: block;
        }

        .focus-item p,
        .breakdown-item p {
            margin: 6px 0 0;
            color: var(--muted);
            line-height: 1.55;
            font-size: 0.94rem;
        }

        .breakdown-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        .table-card {
            overflow: hidden;
        }

        .table-card__header {
            padding: 18px 18px 0;
        }

        .table-card__header p {
            margin: 8px 0 0;
            color: var(--muted);
            line-height: 1.65;
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1180px;
        }

        th,
        td {
            text-align: left;
            padding: 12px 14px;
            border-bottom: 1px solid var(--line);
            vertical-align: top;
        }

        th {
            background: #f7f9fb;
            font-size: 0.82rem;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            white-space: nowrap;
        }

        tbody tr:nth-child(even) {
            background: #fcfcfd;
        }

        .topic-cell strong {
            display: block;
            margin-bottom: 4px;
        }

        .muted {
            color: var(--muted);
        }

        .pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 6px 10px;
            border-radius: 999px;
            font-size: 0.82rem;
            font-weight: 700;
            white-space: nowrap;
        }

        .pill--completed {
            background: var(--teal-soft);
            color: #17685e;
        }

        .pill--in-progress {
            background: var(--accent-soft);
            color: #944630;
        }

        .pill--planned {
            background: #fff7e7;
            color: #946a1f;
        }

        .notes-cell {
            min-width: 220px;
            white-space: pre-wrap;
            word-break: break-word;
            line-height: 1.55;
        }

        .empty {
            padding: 28px;
            text-align: center;
            color: var(--muted);
        }

        @media (max-width: 1024px) {
            .scope-grid,
            .insight-grid,
            .breakdown-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 720px) {
            body {
                padding: 10px;
            }

            .toolbar,
            .report-header,
            .section {
                padding-left: 16px;
                padding-right: 16px;
            }

            .report-meta,
            .focus-item,
            .breakdown-item {
                flex-direction: column;
            }
        }

        @media print {
            @page {
                size: A4 landscape;
                margin: 10mm;
            }

            body {
                background: #ffffff;
                padding: 0;
                font-size: 11px;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .report-shell {
                max-width: none;
                box-shadow: none;
                border: none;
            }

            .toolbar {
                display: none;
            }

            .report-header {
                padding: 14px 16px 10px;
                break-after: avoid;
                page-break-after: avoid;
            }

            .report-subtitle {
                margin-top: 8px;
                line-height: 1.45;
            }

            .report-meta {
                margin-top: 10px;
                font-size: 10px;
            }

            .section {
                padding: 10px 16px;
                break-inside: auto;
                page-break-inside: auto;
            }

            .section-title,
            .info-card h2,
            .table-card h2 {
                margin-bottom: 8px;
                font-size: 1rem;
            }

            .overview-grid,
            .scope-grid,
            .insight-grid,
            .breakdown-grid {
                gap: 10px;
            }

            .stat-card,
            .info-card,
            .focus-item,
            .breakdown-item {
                break-inside: avoid;
                page-break-inside: avoid;
            }

            .table-card {
                break-inside: auto;
                page-break-inside: auto;
            }

            .stat-card,
            .info-card {
                padding: 10px 12px;
            }

            .stat-card strong {
                margin-top: 4px;
                font-size: 1.2rem;
            }

            .stat-card small,
            .info-card p,
            .focus-item p,
            .breakdown-item p,
            .table-card__header p {
                font-size: 10px;
                line-height: 1.35;
            }

            .filters {
                gap: 6px;
                margin-top: 8px;
            }

            .badge,
            .meta-pill {
                padding: 5px 8px;
                font-size: 9px;
            }

            .table-card__header {
                padding: 10px 12px 0;
            }

            .table-wrap {
                overflow: visible;
            }

            table {
                min-width: 0;
                table-layout: fixed;
                font-size: 9.5px;
            }

            thead {
                display: table-header-group;
            }

            tbody tr {
                break-inside: avoid;
                page-break-inside: avoid;
            }

            th,
            td {
                padding: 6px 7px;
            }

            th {
                font-size: 9px;
            }

            .notes-cell {
                min-width: 0;
                max-width: 180px;
                font-size: 9px;
                line-height: 1.35;
            }

            .muted,
            .topic-cell .muted {
                font-size: 9px;
            }
        }
    </style>
</head>
<body>
    <div class="report-shell">
        <div class="toolbar">
            <button type="button" onclick="window.print()">Print / Save as PDF</button>
            <button type="button" onclick="window.close()">Close</button>
        </div>

        <header class="report-header">
            <p class="eyebrow">Advanced Personal Learning Analytics and Roadmap Tracker</p>
            <h1>Learning Roadmap Report</h1>
            <p class="report-subtitle">
                A detailed view of the filtered learning roadmap, including progress, focus order, and the full topic table with clear date tracking.
            </p>
            <p class="report-owner">Prepared for <?php echo report_escape($reportOwner); ?></p>
            <div class="report-meta">
                <span>Generated on <?php echo report_escape($generatedAt); ?></span>
                <span><?php echo report_escape((string) $total); ?> topic(s) included</span>
            </div>
        </header>

        <section class="section">
            <h2 class="section-title">Overview</h2>
            <div class="overview-grid">
                <div class="stat-card">
                    <span>Total Topics</span>
                    <strong><?php echo report_escape((string) $total); ?></strong>
                    <small>Topics included in this report.</small>
                </div>
                <div class="stat-card">
                    <span>Completed</span>
                    <strong><?php echo report_escape((string) $completed); ?></strong>
                    <small><?php echo report_escape((string) $completionRate); ?>% completion rate.</small>
                </div>
                <div class="stat-card">
                    <span>Current Focus</span>
                    <strong><?php echo report_escape((string) $current); ?></strong>
                    <small>Topics actively in progress.</small>
                </div>
                <div class="stat-card">
                    <span>Future Roadmap</span>
                    <strong><?php echo report_escape((string) $future); ?></strong>
                    <small>Planned topics still ahead.</small>
                </div>
                <div class="stat-card">
                    <span>Overdue</span>
                    <strong><?php echo report_escape((string) $overdue); ?></strong>
                    <small>Topics past their target deadline.</small>
                </div>
                <div class="stat-card">
                    <span>Due Soon</span>
                    <strong><?php echo report_escape((string) $dueSoon); ?></strong>
                    <small>Topics due within the next 7 days.</small>
                </div>
                <div class="stat-card">
                    <span>Average Progress</span>
                    <strong><?php echo report_escape((string) $averageProgress); ?>%</strong>
                    <small>Across the topics in this report.</small>
                </div>
                <div class="stat-card">
                    <span>High Priority</span>
                    <strong><?php echo report_escape((string) $highPriority); ?></strong>
                    <small>Topics marked high priority.</small>
                </div>
            </div>
        </section>

        <section class="section">
            <div class="scope-grid">
                <div class="info-card">
                    <h2>Report Snapshot</h2>
                    <p><?php echo report_escape($snapshotSummary); ?></p>
                    <div class="meta-strip">
                        <span class="meta-pill">First start date: <?php echo report_escape(report_date($earliestStart)); ?></span>
                        <span class="meta-pill">Latest activity: <?php echo report_escape(report_date($latestActivity)); ?></span>
                    </div>
                </div>

                <div class="info-card">
                    <h2>Applied View</h2>
                    <div class="filters">
                        <?php foreach ($filterBadges as $badge): ?>
                            <span class="badge"><?php echo report_escape($badge); ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </section>

        <section class="section">
            <div class="insight-grid">
                <div class="info-card">
                    <h2>Recommended Focus</h2>
                    <div class="focus-list">
                        <?php if (empty($focusTopics)): ?>
                            <div class="focus-item">
                                <div>
                                    <strong>No pending focus topics</strong>
                                    <p>Everything in this view is either completed or there are no matching topics yet.</p>
                                </div>
                            </div>
                        <?php else: ?>
                            <?php foreach ($focusTopics as $topic): ?>
                                <div class="focus-item">
                                    <div>
                                        <strong><?php echo report_escape($topic["title"]); ?></strong>
                                        <p>
                                            <?php echo report_escape(report_label($topic["priority"])); ?> priority |
                                            <?php echo report_escape(report_label($topic["phase"])); ?> |
                                            <?php echo report_escape((string) $topic["progress"]); ?>% complete |
                                            <?php echo report_escape(report_deadline_copy($topic)); ?>
                                        </p>
                                    </div>
                                    <div class="muted">Last active <?php echo report_escape(report_date($topic["last_activity_date"])); ?></div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="info-card">
                    <h2>Roadmap Breakdown</h2>
                    <div class="breakdown-grid">
                        <div class="breakdown-list">
                            <?php if (empty($phaseCounts)): ?>
                                <div class="breakdown-item">
                                    <div>
                                        <strong>No phase data</strong>
                                        <p>Add topics to generate phase insights.</p>
                                    </div>
                                </div>
                            <?php else: ?>
                                <?php foreach ($phaseCounts as $label => $count): ?>
                                    <div class="breakdown-item">
                                        <div>
                                            <strong><?php echo report_escape(report_label((string) $label)); ?></strong>
                                            <p>Topics in this phase</p>
                                        </div>
                                        <strong><?php echo report_escape((string) $count); ?></strong>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <div class="breakdown-list">
                            <?php if (empty($categoryCounts)): ?>
                                <div class="breakdown-item">
                                    <div>
                                        <strong>No category data</strong>
                                        <p>Add topics to generate category insights.</p>
                                    </div>
                                </div>
                            <?php else: ?>
                                <?php foreach (array_slice($categoryCounts, 0, 6, true) as $label => $count): ?>
                                    <div class="breakdown-item">
                                        <div>
                                            <strong><?php echo report_escape(report_label((string) $label)); ?></strong>
                                            <p>Topics in this category</p>
                                        </div>
                                        <strong><?php echo report_escape((string) $count); ?></strong>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="section">
            <div class="table-card">
                <div class="table-card__header">
                    <h2>Detailed Roadmap Table</h2>
                    <p>This table keeps the dates separate so the timeline of every learning topic is easier to read in one place.</p>
                </div>

                <?php if (empty($topics)): ?>
                    <div class="empty">No learning topics match the current filters.</div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Topic</th>
                                    <th>Category</th>
                                    <th>Phase</th>
                                    <th>Status</th>
                                    <th>Deadline Status</th>
                                    <th>Progress</th>
                                    <th>Skill Level</th>
                                    <th>Priority</th>
                                    <th>Start Date</th>
                                    <th>Target Deadline</th>
                                    <th>Last Active</th>
                                    <th>Completed On</th>
                                    <th>Activity Count</th>
                                    <th>Notes</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($topics as $topic): ?>
                                    <?php $status = topic_status($topic); ?>
                                    <tr>
                                        <td class="topic-cell">
                                            <strong><?php echo report_escape($topic["title"]); ?></strong>
                                            <span class="muted">ID <?php echo report_escape((string) $topic["id"]); ?></span>
                                        </td>
                                        <td><?php echo report_escape($topic["category"]); ?></td>
                                        <td><?php echo report_escape(report_label($topic["phase"])); ?></td>
                                        <td>
                                            <span class="pill pill--<?php echo report_escape(strtolower(str_replace(" ", "-", $status))); ?>">
                                                <?php echo report_escape($status); ?>
                                            </span>
                                        </td>
                                        <td><?php echo report_escape(report_deadline_status($topic)); ?></td>
                                        <td><?php echo report_escape((string) $topic["progress"]); ?>%</td>
                                        <td><?php echo report_escape(report_label($topic["skill_level"])); ?></td>
                                        <td><?php echo report_escape(report_label($topic["priority"])); ?></td>
                                        <td><?php echo report_escape(report_date($topic["start_date"])); ?></td>
                                        <td><?php echo report_escape(report_date($topic["target_date"] ?? null)); ?></td>
                                        <td><?php echo report_escape(report_date($topic["last_activity_date"])); ?></td>
                                        <td><?php echo report_escape(report_date($topic["completion_date"])); ?></td>
                                        <td><?php echo report_escape((string) $topic["activity_entries"]); ?></td>
                                        <td class="notes-cell"><?php echo report_escape($topic["notes"] ?: "No notes added."); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <?php if ($autoprint): ?>
        <script>
            window.addEventListener("load", () => {
                window.print();
            });
        </script>
    <?php endif; ?>
</body>
</html>

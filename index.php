<?php
include "auth.php";
require_login("page");

$currentUserName = current_user_name();
$currentUserEmail = current_user_email();
$userInitial = strtoupper(substr(trim($currentUserName) !== "" ? trim($currentUserName) : "U", 0, 1));
$styleVersion = file_exists(__DIR__ . "/style.css") ? (string) filemtime(__DIR__ . "/style.css") : "1";
$scriptVersion = file_exists(__DIR__ . "/script.js") ? (string) filemtime(__DIR__ . "/script.js") : "1";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Advanced Personal Learning Analytics and Roadmap Tracker</title>
    <link rel="stylesheet" href="style.css?v=<?php echo urlencode($styleVersion); ?>">
</head>
<body>
    <div class="page-shell">
        <div class="topbar">
            <div class="brand-lockup">
                <p class="topbar__label">Advanced Personal Learning Analytics and Roadmap Tracker</p>
            </div>

            <details class="account-menu">
                <summary class="account-menu__toggle">
                    <span class="account-menu__avatar"><?php echo htmlspecialchars($userInitial, ENT_QUOTES, "UTF-8"); ?></span>
                    <span class="account-menu__summary">Account</span>
                </summary>

                <div class="account-menu__panel">
                    <p class="account-menu__eyebrow">Signed In</p>
                    <strong class="account-menu__name"><?php echo htmlspecialchars($currentUserName, ENT_QUOTES, "UTF-8"); ?></strong>
                    <p class="account-menu__email"><?php echo htmlspecialchars($currentUserEmail, ENT_QUOTES, "UTF-8"); ?></p>
                    <a class="ghost-button hero-link-button account-menu__logout" href="logout.php">Log Out</a>
                </div>
            </details>
        </div>

        <header class="hero">
            <div class="hero__copy">
                <h1>Plan, track, and complete your learning roadmap in one place.</h1>
                <p class="hero__text">
                    Organize subjects, projects, assignments, and self-study work with clear phases,
                    deadlines, progress tracking, and analytics inside one private dashboard.
                </p>
                <div class="hero__signals">
                    <span class="hero__signal">Track deadlines</span>
                    <span class="hero__signal">Review progress</span>
                    <span class="hero__signal">Export reports</span>
                </div>
            </div>

            <div class="hero__actions">
                <div class="hero__actions-head">
                    <p class="section-label">Quick Actions</p>
                    <h3>Manage this workspace</h3>
                    <p>Refresh the dashboard, export the current view, or add the next learning topic.</p>
                </div>
                <button type="button" class="ghost-button" id="refreshButton">Refresh Dashboard</button>
                <button type="button" class="ghost-button" id="exportCsvButton">Export CSV</button>
                <button type="button" class="ghost-button" id="exportPdfButton">Open PDF Report</button>
                <button type="button" class="primary-button" id="jumpToFormButton">Add Learning Topic</button>
                <p class="hero__note">Exports follow your current filters and stay private to this account.</p>
            </div>
        </header>

        <div class="feedback" id="feedback" role="status" aria-live="polite"></div>

        <section class="stats-grid">
            <article class="metric-card accent-coral">
                <p class="metric-card__label">Total Topics</p>
                <h2 class="metric-card__value" id="metricTotal">0</h2>
                <p class="metric-card__meta">Every active, completed, and planned topic in your roadmap.</p>
            </article>

            <article class="metric-card accent-teal">
                <p class="metric-card__label">Completed</p>
                <h2 class="metric-card__value" id="metricCompleted">0</h2>
                <p class="metric-card__meta"><span id="metricCompletionRate">0%</span> completion rate across the tracker.</p>
            </article>

            <article class="metric-card accent-gold">
                <p class="metric-card__label">Current Focus</p>
                <h2 class="metric-card__value" id="metricCurrent">0</h2>
                <p class="metric-card__meta">Topics currently in progress right now.</p>
            </article>

            <article class="metric-card accent-navy">
                <p class="metric-card__label">Future Roadmap</p>
                <h2 class="metric-card__value" id="metricFuture">0</h2>
                <p class="metric-card__meta"><span id="metricHighPriority">0</span> high-priority topics need planning.</p>
            </article>

            <article class="metric-card accent-red">
                <p class="metric-card__label">Overdue</p>
                <h2 class="metric-card__value" id="metricOverdue">0</h2>
                <p class="metric-card__meta">Topics that have already passed their target date.</p>
            </article>

            <article class="metric-card accent-orange">
                <p class="metric-card__label">Due Soon</p>
                <h2 class="metric-card__value" id="metricDueSoon">0</h2>
                <p class="metric-card__meta">Topics due within the next 7 days.</p>
            </article>

            <article class="metric-card accent-rose">
                <p class="metric-card__label">Average Progress</p>
                <h2 class="metric-card__value" id="metricAverageProgress">0%</h2>
                <p class="metric-card__meta"><span id="metricWeeklyMomentum">0</span> progress points logged in the last 7 days.</p>
            </article>

            <article class="metric-card accent-mint">
                <p class="metric-card__label">Learning Streak</p>
                <h2 class="metric-card__value" id="metricStreak">0</h2>
                <p class="metric-card__meta">Longest streak so far: <span id="metricLongestStreak">0</span> days.</p>
            </article>
        </section>

        <section class="content-grid">
            <article class="panel panel--wide">
                <div class="panel__header">
                    <div>
                        <p class="section-label">Analytics</p>
                        <h2>Learning distribution and skill coverage</h2>
                    </div>
                    <p class="panel__subtitle">See coverage across categories, phases, deadlines, and skill levels.</p>
                </div>

                <div class="chart-grid">
                    <div class="chart-card">
                        <h3>Category Spread</h3>
                        <div class="breakdown-list" id="categoryBreakdown"></div>
                    </div>

                    <div class="chart-card">
                        <h3>Phase Coverage</h3>
                        <div class="breakdown-list" id="phaseBreakdown"></div>
                    </div>

                    <div class="chart-card">
                        <h3>Priority Mix</h3>
                        <div class="breakdown-list" id="priorityBreakdown"></div>
                    </div>

                    <div class="chart-card">
                        <h3>Skill Levels</h3>
                        <div class="breakdown-list" id="skillLevelBreakdown"></div>
                    </div>

                    <div class="chart-card chart-card--wide">
                        <h3>Deadline Health</h3>
                        <div class="breakdown-list" id="deadlineBreakdown"></div>
                    </div>
                </div>
            </article>

            <article class="panel panel--insights">
                <div class="panel__header">
                    <div>
                        <p class="section-label">Intelligence</p>
                        <h2>Roadmap insights</h2>
                    </div>
                    <p class="panel__subtitle" id="generatedOn">Updated just now</p>
                </div>

                <p class="summary-copy" id="resumeSummary">
                    Start adding your topics to generate a learning summary, roadmap insights, and recent activity.
                </p>

                <div class="insight-strip">
                    <div>
                        <span class="insight-strip__label">Current Streak</span>
                        <strong id="insightStreak">0 days</strong>
                    </div>
                    <div>
                        <span class="insight-strip__label">Longest Streak</span>
                        <strong id="insightLongestStreak">0 days</strong>
                    </div>
                    <div>
                        <span class="insight-strip__label">Last Active</span>
                        <strong id="insightLastActive">No activity</strong>
                    </div>
                </div>

                <div class="stack-block">
                    <h3>Priority Focus</h3>
                    <div class="focus-list" id="focusList"></div>
                </div>

                <div class="stack-block">
                    <h3>Recent Activity</h3>
                    <div class="activity-list" id="recentActivity"></div>
                </div>
            </article>
        </section>

        <section class="builder-grid">
            <article class="panel" id="plannerPanel">
                <div class="panel__header">
                    <div>
                        <p class="section-label">Planner</p>
                        <h2 id="formTitle">Add a new learning topic</h2>
                    </div>
                    <p class="panel__subtitle">Capture the topic, deadline, and final completion details in one place.</p>
                </div>

                <div class="planner-guide">
                    <article class="guide-card">
                        <h3>Start Date</h3>
                        <p>The day you begin or intend to begin the topic.</p>
                    </article>

                    <article class="guide-card">
                        <h3>Target Deadline</h3>
                        <p>Your planned finish date. This powers overdue and due-soon tracking.</p>
                    </article>

                    <article class="guide-card">
                        <h3>Completed On</h3>
                        <p>The real day you finished. It stays inactive until the topic is marked complete.</p>
                    </article>
                </div>

                <form id="topicForm" class="tracker-form">
                    <input type="hidden" id="topicId" name="id">

                    <label>
                        Topic Title
                        <input type="text" id="title" name="title" placeholder="Example: Advanced JavaScript Patterns" required>
                    </label>

                    <label>
                        Category
                        <input type="text" id="category" name="category" placeholder="Example: Web Development" required>
                    </label>

                    <label>
                        Phase
                        <select id="phase" name="phase">
                            <option value="current">Current</option>
                            <option value="future">Future</option>
                            <option value="past">Past</option>
                        </select>
                    </label>

                    <label>
                        Skill Level
                        <select id="skillLevel" name="skill_level">
                            <option value="beginner">Beginner</option>
                            <option value="intermediate">Intermediate</option>
                            <option value="advanced">Advanced</option>
                        </select>
                    </label>

                    <label>
                        Priority
                        <select id="priority" name="priority">
                            <option value="medium">Medium</option>
                            <option value="high">High</option>
                            <option value="low">Low</option>
                        </select>
                    </label>

                    <label>
                        Progress
                        <input type="number" id="progress" name="progress" min="0" max="100" value="0" placeholder="0 to 100">
                    </label>

                    <div class="date-grid full-width">
                        <label>
                            Start Date
                            <input type="date" id="startDate" name="start_date">
                            <span class="field-note">When this topic starts on your roadmap.</span>
                        </label>

                        <label>
                            Target Deadline
                            <input type="date" id="targetDate" name="target_date">
                            <span class="field-note">The date you want to finish by.</span>
                        </label>

                        <label>
                            Completed On
                            <input type="date" id="completionDate" name="completion_date">
                            <span class="field-note" id="completionDateHelper">Set after completion.</span>
                        </label>
                    </div>

                    <label class="full-width">
                        Notes
                        <textarea id="notes" name="notes" rows="4" placeholder="Capture project ideas, milestones, blockers, resources, or next steps."></textarea>
                    </label>

                    <div class="form-actions full-width">
                        <button type="submit" class="primary-button" id="submitButton">Save Topic</button>
                        <button type="button" class="ghost-button" id="cancelEditButton" hidden>Cancel Edit</button>
                    </div>
                </form>
            </article>

            <article class="panel panel--navigator">
                <div class="panel__header">
                    <div>
                        <p class="section-label">Navigator</p>
                        <h2>Filter the roadmap</h2>
                    </div>
                    <p class="panel__subtitle">Create a focused view of the workspace in seconds.</p>
                </div>

                <div class="filter-grid">
                    <label>
                        Search
                        <input type="text" id="searchInput" placeholder="Search title, category, or notes">
                    </label>

                    <label>
                        Phase
                        <select id="filterPhase">
                            <option value="all">All phases</option>
                            <option value="current">Current</option>
                            <option value="future">Future</option>
                            <option value="past">Past</option>
                        </select>
                    </label>

                    <label>
                        Priority
                        <select id="filterPriority">
                            <option value="all">All priorities</option>
                            <option value="high">High</option>
                            <option value="medium">Medium</option>
                            <option value="low">Low</option>
                        </select>
                    </label>

                    <label>
                        Category
                        <select id="filterCategory">
                            <option value="all">All categories</option>
                        </select>
                    </label>

                    <label>
                        Deadline Status
                        <select id="filterDeadlineStatus">
                            <option value="all">All deadlines</option>
                            <option value="overdue">Overdue</option>
                            <option value="due_soon">Due soon</option>
                            <option value="upcoming">Upcoming</option>
                            <option value="no_deadline">No deadline</option>
                            <option value="completed">Completed</option>
                        </select>
                    </label>

                    <label>
                        Sort By
                        <select id="filterSort">
                            <option value="roadmap">Roadmap order</option>
                            <option value="deadline_soonest">Deadline soonest</option>
                            <option value="deadline_latest">Deadline latest</option>
                            <option value="priority">Priority first</option>
                            <option value="recent">Recently created</option>
                            <option value="title">Title A-Z</option>
                            <option value="progress_desc">Progress high-low</option>
                            <option value="progress_asc">Progress low-high</option>
                        </select>
                    </label>
                </div>

                <div class="filter-actions">
                    <button type="button" class="primary-button" id="applyFiltersButton">Apply Filters</button>
                    <button type="button" class="ghost-button" id="resetFiltersButton">Reset Filters</button>
                </div>

                <div class="navigator-stack">
                    <div class="navigator-block">
                        <div class="navigator-block__header">
                            <h3>Board snapshot</h3>
                            <p>See how the current filtered view is split across the roadmap.</p>
                        </div>
                        <div class="snapshot-grid">
                            <article class="snapshot-card">
                                <span>In View</span>
                                <strong id="snapshotTotal">0</strong>
                            </article>
                            <article class="snapshot-card">
                                <span>Current</span>
                                <strong id="snapshotCurrent">0</strong>
                            </article>
                            <article class="snapshot-card">
                                <span>Future</span>
                                <strong id="snapshotFuture">0</strong>
                            </article>
                            <article class="snapshot-card">
                                <span>Past</span>
                                <strong id="snapshotPast">0</strong>
                            </article>
                        </div>
                    </div>

                    <div class="navigator-block">
                        <div class="navigator-block__header">
                            <h3>Quick views</h3>
                            <p>Jump into the most common roadmap cuts without rebuilding filters manually.</p>
                        </div>
                        <div class="preset-grid">
                            <button type="button" class="ghost-button small quick-view-button" data-preset="current_focus">Current Focus</button>
                            <button type="button" class="ghost-button small quick-view-button" data-preset="due_soon">Due Soon</button>
                            <button type="button" class="ghost-button small quick-view-button" data-preset="high_priority">High Priority</button>
                            <button type="button" class="ghost-button small quick-view-button" data-preset="completed">Completed</button>
                        </div>
                    </div>
                </div>
            </article>
        </section>

        <section class="panel roadmap-board">
            <div class="panel__header">
                <div>
                    <p class="section-label">Roadmap Board</p>
                    <h2>Current, future, and completed work</h2>
                </div>
                <p class="panel__subtitle">Switch between active, planned, and completed roadmap cards.</p>
            </div>

            <div class="roadmap-tabs" role="tablist" aria-label="Roadmap phases">
                <button type="button" class="roadmap-tab is-active" data-roadmap-tab-target="current" role="tab" aria-selected="true">
                    <span class="roadmap-tab__title">Current</span>
                    <span class="roadmap-tab__meta" id="roadmapCurrentCount">0 topic(s)</span>
                </button>
                <button type="button" class="roadmap-tab" data-roadmap-tab-target="future" role="tab" aria-selected="false">
                    <span class="roadmap-tab__title">Future</span>
                    <span class="roadmap-tab__meta" id="roadmapFutureCount">0 topic(s)</span>
                </button>
                <button type="button" class="roadmap-tab" data-roadmap-tab-target="past" role="tab" aria-selected="false">
                    <span class="roadmap-tab__title">Past</span>
                    <span class="roadmap-tab__meta" id="roadmapPastCount">0 topic(s)</span>
                </button>
            </div>

            <div class="roadmap-panels">
                <section class="roadmap-panel is-active" data-roadmap-panel="current" role="tabpanel">
                    <div class="roadmap-column__header">
                        <h3>Current</h3>
                        <span>Topics actively being learned right now</span>
                    </div>
                    <div class="roadmap-column__list" id="roadmapCurrent"></div>
                </section>

                <section class="roadmap-panel" data-roadmap-panel="future" role="tabpanel" hidden>
                    <div class="roadmap-column__header">
                        <h3>Future</h3>
                        <span>Topics planned but not started yet</span>
                    </div>
                    <div class="roadmap-column__list" id="roadmapFuture"></div>
                </section>

                <section class="roadmap-panel" data-roadmap-panel="past" role="tabpanel" hidden>
                    <div class="roadmap-column__header">
                        <h3>Past</h3>
                        <span>Topics already completed and logged</span>
                    </div>
                    <div class="roadmap-column__list" id="roadmapPast"></div>
                </section>
            </div>
        </section>

        <section class="panel">
            <div class="panel__header">
                <div>
                    <p class="section-label">Tracker</p>
                    <h2>All learning topics</h2>
                </div>
                <p class="panel__subtitle" id="resultsCount">0 topics in view</p>
            </div>

            <div class="topic-grid" id="list"></div>
        </section>
    </div>

    <script src="script.js?v=<?php echo urlencode($scriptVersion); ?>"></script>
</body>
</html>

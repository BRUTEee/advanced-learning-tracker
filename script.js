const state = {
    topics: [],
    stats: null,
    editingTopicId: null,
    activeRoadmapTab: "current",
    filters: {
        search: "",
        phase: "all",
        priority: "all",
        category: "all",
        deadline_status: "all",
        sort: "roadmap",
    },
};

const elements = {};
let filterDebounceId = null;

document.addEventListener("DOMContentLoaded", () => {
    cacheElements();
    bindEvents();
    resetForm();
    refreshDashboard();
});

function cacheElements() {
    const ids = [
        "feedback",
        "plannerPanel",
        "topicForm",
        "topicId",
        "title",
        "category",
        "phase",
        "skillLevel",
        "priority",
        "progress",
        "startDate",
        "targetDate",
        "completionDate",
        "completionDateHelper",
        "notes",
        "submitButton",
        "cancelEditButton",
        "formTitle",
        "refreshButton",
        "exportCsvButton",
        "exportPdfButton",
        "jumpToFormButton",
        "searchInput",
        "filterPhase",
        "filterPriority",
        "filterCategory",
        "filterDeadlineStatus",
        "filterSort",
        "applyFiltersButton",
        "resetFiltersButton",
        "snapshotTotal",
        "snapshotCurrent",
        "snapshotFuture",
        "snapshotPast",
        "list",
        "resultsCount",
        "roadmapCurrent",
        "roadmapCurrentCount",
        "roadmapFuture",
        "roadmapFutureCount",
        "roadmapPast",
        "roadmapPastCount",
        "categoryBreakdown",
        "phaseBreakdown",
        "priorityBreakdown",
        "skillLevelBreakdown",
        "deadlineBreakdown",
        "resumeSummary",
        "generatedOn",
        "focusList",
        "recentActivity",
        "metricTotal",
        "metricCompleted",
        "metricCurrent",
        "metricFuture",
        "metricCompletionRate",
        "metricHighPriority",
        "metricOverdue",
        "metricDueSoon",
        "metricAverageProgress",
        "metricWeeklyMomentum",
        "metricStreak",
        "metricLongestStreak",
        "insightStreak",
        "insightLongestStreak",
        "insightLastActive",
    ];

    ids.forEach((id) => {
        elements[id] = document.getElementById(id);
    });

    elements.quickViewButtons = Array.from(document.querySelectorAll(".quick-view-button"));
    elements.roadmapTabButtons = Array.from(document.querySelectorAll(".roadmap-tab"));
    elements.roadmapPanels = Array.from(document.querySelectorAll(".roadmap-panel"));
}

function bindEvents() {
    elements.topicForm.addEventListener("submit", handleTopicSubmit);
    elements.cancelEditButton.addEventListener("click", resetForm);
    elements.phase.addEventListener("change", syncCompletionFields);
    elements.progress.addEventListener("input", syncCompletionFields);
    elements.applyFiltersButton.addEventListener("click", applyFilters);
    elements.resetFiltersButton.addEventListener("click", resetFilters);
    elements.refreshButton.addEventListener("click", () => refreshDashboard(true));
    elements.exportCsvButton.addEventListener("click", exportCsv);
    elements.exportPdfButton.addEventListener("click", openPdfReport);
    elements.jumpToFormButton.addEventListener("click", () => {
        elements.plannerPanel.scrollIntoView({ behavior: "smooth", block: "start" });
        elements.title.focus();
    });
    elements.list.addEventListener("click", handleListAction);
    elements.searchInput.addEventListener("input", queueFilterApply);
    elements.filterPhase.addEventListener("change", applyFilters);
    elements.filterPriority.addEventListener("change", applyFilters);
    elements.filterCategory.addEventListener("change", applyFilters);
    elements.filterDeadlineStatus.addEventListener("change", applyFilters);
    elements.filterSort.addEventListener("change", applyFilters);
    elements.quickViewButtons.forEach((button) => {
        button.addEventListener("click", handleQuickView);
    });
    elements.roadmapTabButtons.forEach((button) => {
        button.addEventListener("click", () => switchRoadmapTab(button.dataset.roadmapTabTarget || "current"));
    });
}

async function refreshDashboard(showSuccessMessage = false) {
    try {
        await Promise.all([loadTopics(), loadStats()]);

        if (showSuccessMessage) {
            showFeedback("Dashboard refreshed successfully.", "success");
        }
    } catch (error) {
        showFeedback(error.message, "error");
    }
}

async function loadTopics() {
    const query = buildFilterQueryString();
    const payload = await requestJson(`fetch.php${query}`);

    state.topics = payload.data || [];

    populateCategoryFilter(payload.meta?.categories || []);
    renderNavigatorSnapshot();
    syncQuickViewState();
    renderTopicList();
    renderRoadmap();
    elements.resultsCount.textContent = `${state.topics.length} topic${state.topics.length === 1 ? "" : "s"} in view`;
}

function exportCsv() {
    syncFiltersFromInputs();

    window.location.href = `export.php${buildFilterQueryString()}`;
}

function openPdfReport() {
    syncFiltersFromInputs();

    const separator = buildFilterQueryString() ? "&" : "?";
    const url = `report.php${buildFilterQueryString()}${separator}autoprint=1`;
    window.open(url, "_blank", "noopener");
}

async function loadStats() {
    const payload = await requestJson("stats.php");
    state.stats = payload.data || null;
    renderMetrics();
    renderBreakdowns();
    renderInsights();
}

async function handleTopicSubmit(event) {
    event.preventDefault();

    syncCompletionFields();

    const formData = new FormData(elements.topicForm);
    const isEditing = Boolean(state.editingTopicId);
    const endpoint = isEditing ? "update.php" : "add.php";

    if (isEditing) {
        formData.set("id", state.editingTopicId);
    }

    try {
        const payload = await requestJson(endpoint, {
            method: "POST",
            body: formData,
        });

        showFeedback(payload.message, "success");
        resetForm();
        await refreshDashboard();
    } catch (error) {
        showFeedback(error.message, "error");
    }
}

function handleListAction(event) {
    const button = event.target.closest("button[data-action]");

    if (!button) {
        return;
    }

    const id = Number(button.dataset.id || 0);

    if (!id) {
        return;
    }

    const action = button.dataset.action;

    if (action === "edit") {
        startEditing(id);
        return;
    }

    if (action === "complete") {
        quickCompleteTopic(id);
        return;
    }

    if (action === "delete") {
        deleteTopic(id);
    }
}

async function deleteTopic(id) {
    const topic = state.topics.find((item) => item.id === id);

    if (!topic) {
        return;
    }

    const confirmed = window.confirm(`Delete "${topic.title}" from the tracker?`);

    if (!confirmed) {
        return;
    }

    const formData = new FormData();
    formData.set("id", id);

    try {
        const payload = await requestJson("delete.php", {
            method: "POST",
            body: formData,
        });

        showFeedback(payload.message, "success");

        if (state.editingTopicId === String(id)) {
            resetForm();
        }

        await refreshDashboard();
    } catch (error) {
        showFeedback(error.message, "error");
    }
}

async function quickCompleteTopic(id) {
    const topic = state.topics.find((item) => item.id === id);

    if (!topic) {
        return;
    }

    const formData = new FormData();
    formData.set("id", id);
    formData.set("title", topic.title);
    formData.set("category", topic.category);
    formData.set("phase", "past");
    formData.set("skill_level", topic.skill_level);
    formData.set("priority", topic.priority);
    formData.set("progress", "100");
    formData.set("start_date", topic.start_date);
    formData.set("target_date", topic.target_date || "");
    formData.set("completion_date", topic.completion_date || todayString());
    formData.set("notes", topic.notes || "");

    try {
        const payload = await requestJson("update.php", {
            method: "POST",
            body: formData,
        });

        showFeedback(payload.message, "success");
        await refreshDashboard();
    } catch (error) {
        showFeedback(error.message, "error");
    }
}

function startEditing(id) {
    const topic = state.topics.find((item) => item.id === id);

    if (!topic) {
        return;
    }

    state.editingTopicId = String(id);
    elements.topicId.value = String(id);
    elements.title.value = topic.title || "";
    elements.category.value = topic.category || "";
    elements.phase.value = topic.phase || "current";
    elements.skillLevel.value = topic.skill_level || "beginner";
    elements.priority.value = topic.priority || "medium";
    elements.progress.value = topic.progress ?? 0;
    elements.startDate.value = topic.start_date || todayString();
    elements.targetDate.value = topic.target_date || "";
    elements.completionDate.value = topic.completion_date || "";
    elements.notes.value = topic.notes || "";
    elements.submitButton.textContent = "Update Topic";
    elements.formTitle.textContent = `Editing: ${topic.title}`;
    elements.cancelEditButton.hidden = false;
    syncCompletionFields();

    elements.plannerPanel.scrollIntoView({ behavior: "smooth", block: "start" });
    elements.title.focus();
}

function resetForm() {
    state.editingTopicId = null;
    elements.topicForm.reset();
    elements.topicId.value = "";
    elements.phase.value = "current";
    elements.skillLevel.value = "beginner";
    elements.priority.value = "medium";
    elements.progress.value = "0";
    elements.startDate.value = todayString();
    elements.targetDate.value = "";
    elements.completionDate.value = "";
    elements.submitButton.textContent = "Save Topic";
    elements.formTitle.textContent = "Add a new learning topic";
    elements.cancelEditButton.hidden = true;
    syncCompletionFields();
}

function syncCompletionFields() {
    const progress = Number(elements.progress.value || 0);
    const isCompleted = elements.phase.value === "past" || progress >= 100;

    if (isCompleted) {
        elements.phase.value = "past";
        elements.progress.value = "100";
        elements.completionDate.disabled = false;
        elements.completionDateHelper.textContent = "Actual finish date.";

        if (!elements.completionDate.value) {
            elements.completionDate.value = todayString();
        }

        return;
    }

    elements.completionDate.disabled = true;
    elements.completionDateHelper.textContent = "Set after completion.";
    elements.completionDate.value = "";
}

function applyFilters() {
    syncFiltersFromInputs();
    loadTopics().catch((error) => showFeedback(error.message, "error"));
}

function syncFiltersFromInputs() {
    state.filters.search = elements.searchInput.value.trim();
    state.filters.phase = elements.filterPhase.value;
    state.filters.priority = elements.filterPriority.value;
    state.filters.category = elements.filterCategory.value;
    state.filters.deadline_status = elements.filterDeadlineStatus.value;
    state.filters.sort = elements.filterSort.value;
}

function queueFilterApply() {
    window.clearTimeout(filterDebounceId);
    filterDebounceId = window.setTimeout(() => {
        applyFilters();
    }, 250);
}

function buildFilterQueryString() {
    const params = new URLSearchParams();

    Object.entries(state.filters).forEach(([key, value]) => {
        if (value && value !== "all") {
            params.set(key, value);
        }
    });

    return params.toString() ? `?${params.toString()}` : "";
}

function resetFilters() {
    elements.searchInput.value = "";
    elements.filterPhase.value = "all";
    elements.filterPriority.value = "all";
    elements.filterCategory.value = "all";
    elements.filterDeadlineStatus.value = "all";
    elements.filterSort.value = "roadmap";

    state.filters = {
        search: "",
        phase: "all",
        priority: "all",
        category: "all",
        deadline_status: "all",
        sort: "roadmap",
    };
    state.activeRoadmapTab = "current";

    loadTopics().catch((error) => showFeedback(error.message, "error"));
}

function handleQuickView(event) {
    const preset = event.currentTarget.dataset.preset || "";

    elements.searchInput.value = "";
    elements.filterCategory.value = "all";

    switch (preset) {
        case "current_focus":
            state.activeRoadmapTab = "current";
            elements.filterPhase.value = "current";
            elements.filterPriority.value = "all";
            elements.filterDeadlineStatus.value = "all";
            elements.filterSort.value = "roadmap";
            break;
        case "due_soon":
            state.activeRoadmapTab = "current";
            elements.filterPhase.value = "all";
            elements.filterPriority.value = "all";
            elements.filterDeadlineStatus.value = "due_soon";
            elements.filterSort.value = "deadline_soonest";
            break;
        case "high_priority":
            state.activeRoadmapTab = "current";
            elements.filterPhase.value = "all";
            elements.filterPriority.value = "high";
            elements.filterDeadlineStatus.value = "all";
            elements.filterSort.value = "priority";
            break;
        case "completed":
            state.activeRoadmapTab = "past";
            elements.filterPhase.value = "past";
            elements.filterPriority.value = "all";
            elements.filterDeadlineStatus.value = "all";
            elements.filterSort.value = "recent";
            break;
        default:
            return;
    }

    applyFilters();
}

function renderNavigatorSnapshot() {
    const counts = {
        total: state.topics.length,
        current: 0,
        future: 0,
        past: 0,
    };

    state.topics.forEach((topic) => {
        if (topic.phase === "current") {
            counts.current += 1;
        } else if (topic.phase === "future") {
            counts.future += 1;
        } else if (topic.phase === "past") {
            counts.past += 1;
        }
    });

    elements.snapshotTotal.textContent = counts.total;
    elements.snapshotCurrent.textContent = counts.current;
    elements.snapshotFuture.textContent = counts.future;
    elements.snapshotPast.textContent = counts.past;
}

function syncQuickViewState() {
    const activePreset = getActivePreset();

    elements.quickViewButtons.forEach((button) => {
        button.classList.toggle("is-active", button.dataset.preset === activePreset);
    });
}

function getActivePreset() {
    const { search, category, phase, priority, deadline_status: deadlineStatus, sort } = state.filters;

    if (search || category !== "all") {
        return "";
    }

    if (phase === "current" && priority === "all" && deadlineStatus === "all" && sort === "roadmap") {
        return "current_focus";
    }

    if (phase === "all" && priority === "all" && deadlineStatus === "due_soon" && sort === "deadline_soonest") {
        return "due_soon";
    }

    if (phase === "all" && priority === "high" && deadlineStatus === "all" && sort === "priority") {
        return "high_priority";
    }

    if (phase === "past" && priority === "all" && deadlineStatus === "all" && sort === "recent") {
        return "completed";
    }

    return "";
}

function renderMetrics() {
    const stats = state.stats || {};

    elements.metricTotal.textContent = stats.total || 0;
    elements.metricCompleted.textContent = stats.completed || 0;
    elements.metricCurrent.textContent = stats.current || 0;
    elements.metricFuture.textContent = stats.future || 0;
    elements.metricCompletionRate.textContent = `${stats.completion_rate || 0}%`;
    elements.metricHighPriority.textContent = stats.high_priority || 0;
    elements.metricOverdue.textContent = stats.overdue || 0;
    elements.metricDueSoon.textContent = stats.due_soon || 0;
    elements.metricAverageProgress.textContent = `${stats.average_progress || 0}%`;
    elements.metricWeeklyMomentum.textContent = stats.weekly_momentum || 0;
    elements.metricStreak.textContent = stats.streak || 0;
    elements.metricLongestStreak.textContent = stats.longest_streak || 0;
}

function renderBreakdowns() {
    const stats = state.stats || {};

    renderBreakdownList(elements.categoryBreakdown, stats.categories || []);
    renderBreakdownList(elements.phaseBreakdown, stats.phases || []);
    renderBreakdownList(elements.priorityBreakdown, stats.priorities || []);
    renderBreakdownList(elements.skillLevelBreakdown, stats.skill_levels || []);
    renderBreakdownList(elements.deadlineBreakdown, stats.deadline_statuses || []);
}

function renderInsights() {
    const stats = state.stats || {};

    elements.resumeSummary.textContent = stats.resume_summary || "No learning summary available yet.";
    elements.generatedOn.textContent = stats.generated_on
        ? `Updated on ${formatDateTime(stats.generated_on)}`
        : "Updated just now";
    elements.insightStreak.textContent = `${stats.streak || 0} days`;
    elements.insightLongestStreak.textContent = `${stats.longest_streak || 0} days`;
    elements.insightLastActive.textContent = stats.last_active_date
        ? formatDate(stats.last_active_date)
        : "No activity";

    renderFocusList(stats.focus_topics || []);
    renderRecentActivity(stats.recent_activity || []);
}

function renderBreakdownList(container, items) {
    if (!items.length) {
        container.innerHTML = `<div class="empty-state compact">No data yet.</div>`;
        return;
    }

    const maxCount = Math.max(...items.map((item) => Number(item.count || 0)), 1);

    container.innerHTML = items
        .map((item, index) => {
            const count = Number(item.count || 0);
            const width = Math.max(12, Math.round((count / maxCount) * 100));
            const colorClass = `tone-${(index % 6) + 1}`;

            return `
                <div class="breakdown-item">
                    <div class="breakdown-item__top">
                        <span>${escapeHtml(formatLabel(item.label))}</span>
                        <strong>${count}</strong>
                    </div>
                    <div class="breakdown-item__track">
                        <span class="breakdown-item__bar ${colorClass}" style="width:${width}%"></span>
                    </div>
                </div>
            `;
        })
        .join("");
}

function renderFocusList(items) {
    if (!items.length) {
        elements.focusList.innerHTML = `<div class="empty-state compact">No focus topics yet.</div>`;
        return;
    }

    elements.focusList.innerHTML = items
        .map((topic) => `
            <div class="focus-item">
                <div>
                    <strong>${escapeHtml(topic.title)}</strong>
                    <p>${escapeHtml(topic.category)} · ${escapeHtml(formatLabel(topic.phase))} · ${escapeHtml(describeDeadline(topic))}</p>
                </div>
                <span class="pill pill--${escapeHtml(classToken(topic.deadline_status || topic.priority))}">${escapeHtml(formatLabel(topic.deadline_status || topic.priority))}</span>
            </div>
        `)
        .join("");
}

function renderRecentActivity(items) {
    if (!items.length) {
        elements.recentActivity.innerHTML = `<div class="empty-state compact">No activity logged yet.</div>`;
        return;
    }

    elements.recentActivity.innerHTML = items
        .map((activity) => {
            const change = Number(activity.progress_change || 0);
            const direction = change >= 0 ? "+" : "";

            return `
                <div class="activity-item">
                    <div>
                        <strong>${escapeHtml(activity.title)}</strong>
                        <p>${formatDate(activity.activity_date)} · ${escapeHtml(formatLabel(activity.phase))}</p>
                    </div>
                    <span class="activity-change ${change >= 0 ? "positive" : "negative"}">${direction}${change}</span>
                </div>
            `;
        })
        .join("");
}

function renderRoadmap() {
    const groups = {
        current: [],
        future: [],
        past: [],
    };

    state.topics.forEach((topic) => {
        const phase = topic.phase || "future";
        if (groups[phase]) {
            groups[phase].push(topic);
        }
    });

    elements.roadmapCurrentCount.textContent = `${groups.current.length} topic${groups.current.length === 1 ? "" : "s"}`;
    elements.roadmapFutureCount.textContent = `${groups.future.length} topic${groups.future.length === 1 ? "" : "s"}`;
    elements.roadmapPastCount.textContent = `${groups.past.length} topic${groups.past.length === 1 ? "" : "s"}`;

    state.activeRoadmapTab = pickRoadmapTab(groups);
    renderRoadmapColumn(elements.roadmapCurrent, groups.current, "No current topics.");
    renderRoadmapColumn(elements.roadmapFuture, groups.future, "No future topics.");
    renderRoadmapColumn(elements.roadmapPast, groups.past, "No completed topics yet.");
    syncRoadmapTabs();
}

function renderRoadmapColumn(container, items, emptyMessage) {
    if (!items.length) {
        container.innerHTML = `<div class="empty-state compact">${emptyMessage}</div>`;
        return;
    }

    container.innerHTML = items
        .map((topic) => `
            <div class="roadmap-item">
                <div class="roadmap-item__title">
                    <div>
                        <strong>${escapeHtml(topic.title)}</strong>
                        <span class="roadmap-item__meta">${escapeHtml(topic.category)}</span>
                    </div>
                    <span class="pill pill--${escapeHtml(classToken(topic.deadline_status || topic.priority))}">${escapeHtml(formatLabel(topic.deadline_status || topic.priority))}</span>
                </div>
                <p>${topic.progress}% complete</p>
                <p>${escapeHtml(describeDeadline(topic))}</p>
            </div>
        `)
        .join("");
}

function pickRoadmapTab(groups) {
    const filteredPhase = state.filters.phase;

    if (["current", "future", "past"].includes(filteredPhase)) {
        return filteredPhase;
    }

    if (groups[state.activeRoadmapTab]?.length) {
        return state.activeRoadmapTab;
    }

    if (groups.current.length) {
        return "current";
    }

    if (groups.future.length) {
        return "future";
    }

    if (groups.past.length) {
        return "past";
    }

    return "current";
}

function switchRoadmapTab(tabKey) {
    state.activeRoadmapTab = ["current", "future", "past"].includes(tabKey) ? tabKey : "current";
    syncRoadmapTabs();
}

function syncRoadmapTabs() {
    elements.roadmapTabButtons.forEach((button) => {
        const isActive = button.dataset.roadmapTabTarget === state.activeRoadmapTab;
        button.classList.toggle("is-active", isActive);
        button.setAttribute("aria-selected", isActive ? "true" : "false");
    });

    elements.roadmapPanels.forEach((panel) => {
        const isActive = panel.dataset.roadmapPanel === state.activeRoadmapTab;
        panel.classList.toggle("is-active", isActive);
        panel.hidden = !isActive;
    });
}

function renderTopicList() {
    if (!state.topics.length) {
        elements.list.innerHTML = `
            <div class="empty-state">
                No topics match the current filters. Try resetting the filters or add a new topic to start building your roadmap.
            </div>
        `;
        return;
    }

    elements.list.innerHTML = state.topics
        .map((topic) => {
            const completed = topic.phase === "past" || Number(topic.progress) >= 100;
            const phaseClass = classToken(topic.phase);
            const deadlineClass = classToken(topic.deadline_status || "no_deadline");

            return `
                <article class="topic-card">
                    <div class="topic-card__top">
                        <div>
                            <p class="topic-card__category">${escapeHtml(topic.category)}</p>
                            <h3>${escapeHtml(topic.title)}</h3>
                        </div>
                        <div class="topic-card__status-stack">
                            <span class="pill pill--${escapeHtml(phaseClass)}">${escapeHtml(formatLabel(topic.phase))}</span>
                            <span class="pill pill--${escapeHtml(deadlineClass)}">${escapeHtml(formatLabel(topic.deadline_status || "no_deadline"))}</span>
                        </div>
                    </div>

                    <div class="topic-card__meta">
                        <span class="meta-chip">Priority: ${escapeHtml(formatLabel(topic.priority))}</span>
                        <span class="meta-chip">Skill: ${escapeHtml(formatLabel(topic.skill_level))}</span>
                        <span class="meta-chip">Started: ${escapeHtml(formatDate(topic.start_date))}</span>
                        <span class="meta-chip">Deadline: ${escapeHtml(topic.target_date ? formatDate(topic.target_date) : "Not set")}</span>
                        <span class="meta-chip">Activities: ${Number(topic.activity_entries || 0)}</span>
                    </div>

                    <div class="progress-block">
                        <div class="progress-block__label">
                            <span>Progress</span>
                            <strong>${topic.progress}%</strong>
                        </div>
                        <div class="progress-track">
                            <span class="progress-fill" style="width:${Math.max(0, Number(topic.progress || 0))}%"></span>
                        </div>
                    </div>

                    <p class="topic-card__notes">
                        ${topic.notes ? escapeHtml(topic.notes) : "No notes added yet. Use notes for blockers, resources, and next steps."}
                    </p>

                    <div class="deadline-banner deadline-banner--${escapeHtml(deadlineClass)}">
                        ${escapeHtml(describeDeadline(topic))}
                    </div>

                    <div class="topic-card__footer">
                        <div class="topic-card__dates">
                            <span>Last active: ${escapeHtml(formatDate(topic.last_activity_date))}</span>
                            <span>Target deadline: ${escapeHtml(topic.target_date ? formatDate(topic.target_date) : "Not set")}</span>
                            <span>${completed && topic.completion_date ? `Completed on: ${escapeHtml(formatDate(topic.completion_date))}` : "Completion date appears after finishing"}</span>
                        </div>

                        <div class="card-actions">
                            <button type="button" class="ghost-button small" data-action="edit" data-id="${topic.id}">Edit</button>
                            <button type="button" class="ghost-button small" data-action="complete" data-id="${topic.id}" ${completed ? "disabled" : ""}>Mark Complete</button>
                            <button type="button" class="danger-button small" data-action="delete" data-id="${topic.id}">Delete</button>
                        </div>
                    </div>
                </article>
            `;
        })
        .join("");
}

function populateCategoryFilter(categories) {
    const selectedValue = state.filters.category || "all";
    const options = ["<option value=\"all\">All categories</option>"]
        .concat(
            categories.map(
                (category) => `<option value="${escapeAttribute(category)}">${escapeHtml(category)}</option>`
            )
        )
        .join("");

    elements.filterCategory.innerHTML = options;
    elements.filterCategory.value = categories.includes(selectedValue) ? selectedValue : "all";
}

function showFeedback(message, type = "success") {
    elements.feedback.textContent = message;
    elements.feedback.className = `feedback feedback--visible feedback--${type}`;

    clearTimeout(showFeedback.timeoutId);
    showFeedback.timeoutId = window.setTimeout(() => {
        elements.feedback.className = "feedback";
    }, 4000);
}

async function requestJson(url, options = {}) {
    const response = await fetch(url, options);
    const text = await response.text();

    let payload;

    try {
        payload = JSON.parse(text);
    } catch (error) {
        throw new Error("The server returned an unexpected response.");
    }

    if (payload.auth_required) {
        window.location.replace("login.php");
        throw new Error("Your session has expired. Redirecting to sign in.");
    }

    if (!response.ok || !payload.success) {
        throw new Error(payload.message || "Something went wrong.");
    }

    return payload;
}

function formatLabel(value) {
    if (!value) {
        return "Not set";
    }

    return String(value)
        .replace(/_/g, " ")
        .replace(/\b\w/g, (letter) => letter.toUpperCase());
}

function classToken(value) {
    return String(value || "")
        .trim()
        .toLowerCase()
        .replace(/\s+/g, "-")
        .replace(/_/g, "-");
}

function formatDate(value) {
    if (!value) {
        return "Not set";
    }

    const date = new Date(`${value}T00:00:00`);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return date.toLocaleDateString("en-IN", {
        day: "2-digit",
        month: "short",
        year: "numeric",
    });
}

function formatDateTime(value) {
    const formatted = value.replace(" ", "T");
    const date = new Date(formatted);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return date.toLocaleString("en-IN", {
        day: "2-digit",
        month: "short",
        year: "numeric",
        hour: "numeric",
        minute: "2-digit",
    });
}

function describeDeadline(topic) {
    const status = topic.deadline_status || "no_deadline";
    const days = topic.days_to_deadline;

    if (status === "completed") {
        return topic.completion_date
            ? `Completed on ${formatDate(topic.completion_date)}`
            : "Completed";
    }

    if (!topic.target_date) {
        return "No target deadline set";
    }

    if (status === "overdue") {
        const overdueDays = Math.abs(Number(days || 0));
        return `Overdue by ${overdueDays} day${overdueDays === 1 ? "" : "s"} · target ${formatDate(topic.target_date)}`;
    }

    if (status === "due_soon") {
        const dueDays = Number(days || 0);
        if (dueDays === 0) {
            return `Due today · target ${formatDate(topic.target_date)}`;
        }

        return `Due in ${dueDays} day${dueDays === 1 ? "" : "s"} · target ${formatDate(topic.target_date)}`;
    }

    if (status === "upcoming") {
        return `Upcoming deadline · target ${formatDate(topic.target_date)}`;
    }

    return `Target date ${formatDate(topic.target_date)}`;
}

function todayString() {
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, "0");
    const day = String(now.getDate()).padStart(2, "0");
    return `${year}-${month}-${day}`;
}

function escapeHtml(value) {
    return String(value)
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#39;");
}

function escapeAttribute(value) {
    return escapeHtml(value);
}

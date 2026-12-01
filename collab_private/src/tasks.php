<?php declare(strict_types=1);
/**
 * FILE: src/tasks.php  --  TASKS (assign a to-do to a project member)
 *
 * PURPOSE
 *   Any member of a project can give a task to any member (themselves included): a short title,
 *   an optional note and an optional due date. The person it is for sees it in a "Your open
 *   tasks" box on the project page and on the start page. Tasks can be marked done and reopened.
 *
 *   Like approvals and locks, tasks are records that are never edited or deleted:
 *     - `tasks`       one row per task, written once.
 *     - `task_events` one row each time a task is marked done or reopened.
 *   A task's CURRENT state is its newest event (highest id): "done" or "reopen" (= open again);
 *   no events at all means open. So the history can always show who did what and when.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Loaded by app.php. Used by task.php (the buttons), project.php and index.php (display),
 *   history.php (timeline events) and archive.php (tasks.txt in the zip).
 *
 * WHAT IT CONNECTS TO
 *   The tasks and task_events tables (migration 12 in db.php), project_members, clean_text()
 *   and is_valid_date() from helpers.php.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

const TASK_TITLE_MAX = 120;
const TASK_NOTE_MAX = 500;

/**
 * Check what was typed into the Assign form. Returns "" when it is fine, else a message.
 * $assignee must be a member of the project (checked against project_members, never trusted from the form).
 */
function task_problem(int $project_id, int $assignee, string $title, string $note, string $due): string
{
    if ($title === "") {
        return "A task needs a title.";
    }

    if (mb_strlen($title, "UTF-8") > TASK_TITLE_MAX) {
        return "The task title is limited to " . TASK_TITLE_MAX . " characters.";
    }

    if (mb_strlen($note, "UTF-8") > TASK_NOTE_MAX) {
        return "The task note is limited to " . TASK_NOTE_MAX . " characters.";
    }

    if ($due !== "" && !is_valid_date($due)) {
        return "The due date must be a real date (YYYY-MM-DD).";
    }

    $stmt = db()->prepare("SELECT 1 FROM project_members WHERE project_id = ? AND user_id = ?");
    $stmt->execute([$project_id, $assignee]);

    if ($stmt->fetchColumn() === false) {
        return "That person isn't in this project.";
    }

    return "";
}

/**
 * Save a new task and bump the project's last-activity, so it rises on everyone's list (same as an upload).
 * Call task_problem() first. Returns the new task's id.
 */
function create_task(int $project_id, int $by, int $assignee, string $title, string $note, string $due): int
{
    $pdo = db();
    $now = time();
    $pdo->exec("BEGIN IMMEDIATE");

    try {
        $stmt = $pdo->prepare(
            "INSERT INTO tasks (project_id, title, note, due_date, assigned_to, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$project_id, $title, $note, $due !== "" ? $due : null, $assignee, $by, $now]);
        $id = (int)$pdo->lastInsertId();
        $stmt = $pdo->prepare("UPDATE projects SET last_activity_at = ?, last_activity_by = ? WHERE id = ?");
        $stmt->execute([$now, $by, $project_id]);
        $pdo->exec("COMMIT");
    } catch (Throwable $e) {
        $pdo->exec("ROLLBACK");

        throw $e;
    }

    return $id;
}

/**
 * Tasks of one project, newest first, each with names and its current state.
 * Extra fields: assignee_name, creator_name, done (0/1), done_by_name and done_at (the newest 'done' event, when done).
 *
 * @return array<int, array<string, mixed>>
 */
function task_list(int $project_id): array
{
    // The newest event per task decides the state (see the header). The subselect finds the highest event id for each task.
    $stmt = db()->prepare(
        "SELECT t.*, a.display_name AS assignee_name, c.display_name AS creator_name,
                CASE WHEN e.action = 'done' THEN 1 ELSE 0 END AS done,
                CASE WHEN e.action = 'done' THEN e.created_at END AS done_at,
                CASE WHEN e.action = 'done' THEN d.display_name END AS done_by_name
         FROM tasks t
         JOIN users a ON a.id = t.assigned_to
         JOIN users c ON c.id = t.created_by
         LEFT JOIN task_events e ON e.id = (SELECT MAX(x.id) FROM task_events x WHERE x.task_id = t.id)
         LEFT JOIN users d ON d.id = e.created_by
         WHERE t.project_id = ?
         ORDER BY t.id DESC"
    );
    $stmt->execute([$project_id]);

    return $stmt->fetchAll();
}

/**
 * Mark a task done or open it again. Allowed for: the person it is assigned to, the person who gave it,
 * and the project's creator. Returns "done", "reopened", "nochange" (already in that state),
 * "missing" (no such task in this project) or "denied".
 *
 * @param array<string, mixed> $project the project row (for created_by)
 */
function set_task_state(array $project, int $task_id, int $user_id, bool $done): string
{
    $pdo = db();
    $pid = (int)$project["id"];
    $pdo->exec("BEGIN IMMEDIATE");

    try {
        // The task must belong to THIS project (so a forged id from another project does nothing).
        $stmt = $pdo->prepare("SELECT assigned_to, created_by FROM tasks WHERE id = ? AND project_id = ?");
        $stmt->execute([$task_id, $pid]);
        $task = $stmt->fetch();

        if (!is_array($task)) {
            $pdo->exec("ROLLBACK");

            return "missing";
        }

        // SECURITY: only the three kinds of people listed above.
        if ($user_id !== (int)$task["assigned_to"] && $user_id !== (int)$task["created_by"] && $user_id !== (int)$project["created_by"]) {
            $pdo->exec("ROLLBACK");

            return "denied";
        }

        // Nothing to record when it is already in the wanted state (a double click, or two people at once).
        $stmt = $pdo->prepare("SELECT action FROM task_events WHERE task_id = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$task_id]);
        $is_done = $stmt->fetchColumn() === "done";

        if ($is_done === $done) {
            $pdo->exec("ROLLBACK");

            return "nochange";
        }

        $now = time();
        $stmt = $pdo->prepare("INSERT INTO task_events (task_id, project_id, action, created_by, created_at) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$task_id, $pid, $done ? "done" : "reopen", $user_id, $now]);
        $stmt = $pdo->prepare("UPDATE projects SET last_activity_at = ?, last_activity_by = ? WHERE id = ?");
        $stmt->execute([$now, $user_id, $pid]);
        $pdo->exec("COMMIT");
    } catch (Throwable $e) {
        $pdo->exec("ROLLBACK");

        throw $e;
    }

    return $done ? "done" : "reopened";
}

/**
 * Every done / reopen event of one project, oldest first, with the task's title and who it was for
 * (used by project_history() so they show up in the timeline and count as news).
 *
 * @return array<int, array<string, mixed>>
 */
function task_event_records(int $project_id): array
{
    $stmt = db()->prepare(
        "SELECT e.id, e.task_id, e.action, e.created_by, e.created_at, u.display_name AS by_name,
                t.title, a.display_name AS assignee_name
         FROM task_events e
         JOIN tasks t ON t.id = e.task_id
         JOIN users u ON u.id = e.created_by
         JOIN users a ON a.id = t.assigned_to
         WHERE e.project_id = ?
         ORDER BY e.id"
    );
    $stmt->execute([$project_id]);

    return $stmt->fetchAll();
}

/**
 * Open tasks assigned to this person in all the projects they belong to, soonest due date first
 * (tasks with no date last). Used for the "Your open tasks" boxes.
 * A person who has left a project (been removed) no longer sees its tasks: the join on project_members does that.
 *
 * @return array<int, array<string, mixed>>
 */
function my_open_tasks(int $user_id, ?int $project_id = null): array
{
    $sql = "SELECT t.*, p.title AS project_title, c.display_name AS creator_name
            FROM tasks t
            JOIN projects p ON p.id = t.project_id
            JOIN project_members m ON m.project_id = t.project_id AND m.user_id = ?
            JOIN users c ON c.id = t.created_by
            WHERE t.assigned_to = ?
              AND COALESCE((SELECT x.action FROM task_events x WHERE x.task_id = t.id ORDER BY x.id DESC LIMIT 1), 'reopen') <> 'done'";
    $args = [$user_id, $user_id];

    if ($project_id !== null) {
        $sql .= " AND t.project_id = ?";
        $args[] = $project_id;
    }

    // Dated tasks first (soonest first), then undated ones, oldest first.
    $stmt = db()->prepare($sql . " ORDER BY t.due_date IS NULL, t.due_date, t.id");
    $stmt->execute($args);

    return $stmt->fetchAll();
}

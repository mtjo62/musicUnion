<?php declare(strict_types=1);
/**
 * FILE: task.php  --  ASSIGN / DONE / REOPEN  (the task buttons)
 *
 * PURPOSE
 *   The one place that handles the step 10 task buttons. It has no page of its own: it checks the
 *   request, does the action, sets a message and sends the person back to where they came from
 *   (the project page, or the start page for the "Your open tasks" box).
 *
 *   assign : any member gives a task to any member of the project (themselves included).
 *   done   : the person it is for, the person who gave it, or the project's creator marks it done.
 *   reopen : the same people open it again.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Small forms on project.php and index.php POST here with a hidden 'action'. A plain link (GET) gets 405.
 *
 * WHAT IT CONNECTS TO
 *   task_problem(), create_task(), set_task_state() in src/tasks.php; require_project() (membership gate).
 *   Nothing here sends email: a task becomes "news" for the others the same way an upload does, and
 *   goes out when someone presses "Email an update now".
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

// Must be logged in, must POST, must carry the security token, and must be a member of the project.
$user = require_login();
$uid = (int)$user["id"];
require_post();
csrf_check();
$project = require_project($user, true);
$pid = (int)$project["id"];

// Where to go afterwards: the start page or the project's Tasks section. Only these two are allowed.
$back = post_string("back") === "index" ? "index.php" : "project.php?id=" . $pid . "#tasks";
$action = post_string("action");

if ($action === "assign") {
    $title = clean_text(post_string("title"));
    $note = clean_text(post_string("note"), true);
    $due = trim(post_string("due"));
    $raw = post_string("assignee");
    $assignee = ctype_digit($raw) && strlen($raw) <= 9 ? (int)$raw : 0;
    $problem = task_problem($pid, $assignee, $title, $note, $due);

    if ($problem !== "") {
        flash_set($problem . " Nothing was saved.");
    } else {
        create_task($pid, $uid, $assignee, $title, $note, $due);
        flash_set($assignee === $uid
            ? "Task added to your list."
            : "Task given. They will see it when they next open the project; press \"Email an update now\" to tell them by email.");
    }
} elseif ($action === "done" || $action === "reopen") {
    $raw = post_string("task");
    $task_id = ctype_digit($raw) && strlen($raw) <= 9 ? (int)$raw : 0;
    $result = set_task_state($project, $task_id, $uid, $action === "done");

    if ($result === "denied") {
        http_response_code(403);
        exit("Only the person it is for, the person who gave it, or the project creator can do that.");
    }

    flash_set([
        "done" => "Task marked done.",
        "reopened" => "Task opened again.",
        "nochange" => "That task was already " . ($action === "done" ? "done." : "open."),
        "missing" => "That task doesn't exist.",
    ][$result]);
}

redirect($back);

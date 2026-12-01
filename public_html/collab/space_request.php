<?php declare(strict_types=1);
/**
 * FILE: space_request.php  --  A PROJECT'S MANAGER ASKS THE OWNERS FOR MORE SPACE
 *
 * PURPOSE
 *   Records a short request ("we need more room for the album stems") and emails the site's owners when email is set up.
 *   Only the project's creator (the manager) can ask, and only once a day per project. Owners see open requests on the
 *   Storage page and the start page, and answer by changing the limit (project_limit.php). Nothing is queued or approved
 *   in any other way, and nothing happens to the project until an owner changes the limit.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   POST only, from the Storage limit section of project.php. Fields: csrf, id (project), message (up to 200 characters).
 *
 * WHAT IT CONNECTS TO
 *   storage_alerts.php (create_storage_request and friends), mail.php (send_email), projects.php (require_project, is_creator).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

$user = require_login();
require_post();
csrf_check();
$project = require_project($user);
$pid = (int)$project["id"];

// Only the manager may ask. Anyone else is refused even if they forge the request.
if (!is_creator($project, $user)) {
    http_response_code(403);
    exit("Only the project creator can do that.");
}

$message = clean_text(post_string("message"));
$back = "project.php?id=" . $pid;

if (mb_strlen($message, "UTF-8") > STORAGE_REQUEST_MESSAGE_MAX) {
    flash_set("Keep the message to " . STORAGE_REQUEST_MESSAGE_MAX . " characters or fewer.");
    redirect($back);
}

if (storage_request_recent($pid)) {
    flash_set("You already asked in the last day. The owners can see the request on their Storage page.");
    redirect($back);
}

create_storage_request($pid, (int)$user["id"], $message);

// Email every active owner who has email alerts on. If email isn't set up, the request still shows in the app.
$sent = 0;

if (email_enabled()) {
    $base = rtrim((string)config("base_url", ""), "/");
    $app = (string)config("app_name", "Collab");
    $limit_mb = $project["storage_limit_mb"] !== null ? (int)$project["storage_limit_mb"] : 0;
    $owners = db()->query("SELECT display_name, email FROM users WHERE role = 'owner' AND disabled = 0 AND email_notify = 1")->fetchAll();

    foreach ($owners as $o) {
        $body = "Hi " . $o["display_name"] . ",\n\n"
            . $user["display_name"] . " is asking for more storage space for \"" . $project["title"] . "\".\n\n"
            . "Now: " . format_bytes(project_storage_bytes($pid)) . " used of " . ($limit_mb > 0 ? format_bytes($limit_mb * 1048576) : "no limit") . ".\n"
            . ($message !== "" ? "Their message: " . $message . "\n" : "")
            . "\nIf you agree, change the project's limit on the Storage page. Nothing changes until you do."
            . ($base !== "" ? "\n\n  " . $base . "/storage.php" : "") . "\n";
        $result = send_email((string)$o["email"], $app . ": " . $user["display_name"] . " asks for more space in \"" . $project["title"] . "\"", $body, $base !== "" ? $base . "/account.php" : "");

        if ($result["ok"]) {
            $sent++;
        } else {
            error_log("musicUnion space request email to " . $o["email"] . " failed: " . $result["error"]);
        }
    }
}

flash_set($sent > 0
    ? "Your request was sent to the site owners."
    : "Your request was recorded. The owners will see it on their Storage page and start page.");
redirect($back);

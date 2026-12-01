<?php declare(strict_types=1);
/**
 * FILE: project_limit.php  --  AN OWNER CHANGES A PROJECT'S STORAGE LIMIT
 *
 * PURPOSE
 *   Saves a project's storage limit (whole megabytes; blank = no limit of its own). Only the site's OWNERS may do this
 *   (since step 11d); a project's manager asks for more space with space_request.php instead. Owners need not be members
 *   of the project, which is why this is its own page and not part of project.php. Changing the limit also closes any
 *   open "more space" request for the project (see open_storage_request() in src/storage_alerts.php).
 *
 * HOW A REQUEST REACHES THIS FILE
 *   POST only, from the Storage page (storage.php) or, when the owner is also a member, the project page.
 *   Fields: csrf, id (project), storage_limit_mb, back ("storage" or "project").
 *
 * WHAT IT CONNECTS TO
 *   versions.php (parse_limit_mb, set_project_limit, project_storage_bytes, format_bytes), auth.php (require_owner).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

$owner = require_owner();
require_post();
csrf_check();

$raw = post_string("id");
$stmt = db()->prepare("SELECT id, title FROM projects WHERE id = ?");
$stmt->execute([ctype_digit($raw) && strlen($raw) <= 12 ? (int)$raw : 0]);
$project = $stmt->fetch();

if (!is_array($project)) {
    flash_set("That project doesn't exist.");
    redirect("storage.php");
}

$pid = (int)$project["id"];
$back = post_string("back") === "project" ? "project.php?id=" . $pid : "storage.php";
[$mb, $problem] = parse_limit_mb(post_string("storage_limit_mb"));

if ($problem !== "") {
    flash_set($problem);
    redirect($back);
}

set_project_limit($pid, $mb);
$now_used = project_storage_bytes($pid);
$name = "\"" . $project["title"] . "\": ";

if ($mb === null) {
    flash_set($name . "no storage limit of its own now.");
} elseif ($now_used > $mb * 1048576) {
    flash_set($name . "limit saved (" . format_bytes($mb * 1048576) . "). It already uses " . format_bytes($now_used)
        . ", so new uploads are blocked until some audio is removed or the limit is raised.");
} else {
    flash_set($name . "storage limit saved: " . format_bytes($mb * 1048576) . ".");
}

redirect($back);

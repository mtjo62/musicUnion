<?php declare(strict_types=1);
/**
 * FILE: project_archive.php  --  DOWNLOAD A PROJECT ARCHIVE (.zip)
 *
 * PURPOSE
 *   The "Download project archive (zip)" button on the delete page posts here. It sends one zip
 *   with the project's audio, versions list, lyrics, history and a README, so a copy can be kept
 *   before the project is deleted. The button can be pressed again (the zip is simply rebuilt).
 *   The page remembers only when it was last requested and by whom.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   POST from project_delete.php. A plain link (GET) gets 405, so nobody can start a big
 *   download by a link on another site.
 *
 * WHAT IT CONNECTS TO
 *   find_project_for_deletion() (same rule as deleting: the creator or the site owner), or, once the site owners have
 *   locked an inactive project (step 12), any member (winddown_member_download_ok() in src/winddown.php),
 *   archive_entries() and archive_send() in src/archive.php.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

$user = require_login();
require_post();
csrf_check();

$raw = post_string("id");
$project = ctype_digit($raw) && strlen($raw) <= 12 ? find_project_for_deletion((int)$raw, $user) : null;

// STEP 12: once an inactive project has been locked by the site owners (stage "locked" or "final"), EVERY member may
// download it, so nobody loses their work. $member_download remembers this so errors go back to the project page.
$member_download = false;

if ($project === null && ctype_digit($raw) && strlen($raw) <= 12) {
    $candidate = find_project_for_user((int)$raw, (int)$user["id"]);

    if ($candidate !== null && winddown_member_download_ok($candidate)) {
        $project = $candidate;
        $member_download = true;
    }
}

// Everyone else gets "Not found", the same as the delete page itself.
if ($project === null) {
    http_response_code(404);
    exit("Not found.");
}

$pid = (int)$project["id"];

// Work out the list and the exact size first. If it is too big, go back to the delete page with a message.
$archive = archive_entries($project, (string)$user["display_name"]);

if ($archive["error"] !== "") {
    flash_set($archive["error"]);
    redirect(($member_download ? "project.php?id=" : "project_delete.php?id=") . $pid);
}

// Remember that it was requested (shown on the delete page), then stream the zip. The record is written first
// because nothing can be written after the download has started.
$stmt = db()->prepare("UPDATE projects SET archive_at = ?, archive_by = ? WHERE id = ?");
$stmt->execute([time(), (int)$user["id"], $pid]);

archive_send($archive, ((archive_slug((string)$project["title"]) ?: "project") . "_archive_" . date("Y-m-d") . ".zip"));

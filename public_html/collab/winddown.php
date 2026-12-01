<?php declare(strict_types=1);
/**
 * FILE: winddown.php  --  OWNER'S BUTTONS FOR INACTIVE PROJECTS (step 12)
 *
 * PURPOSE
 *   The start page shows site owners a banner for each project that has been inactive long enough for the next stage
 *   (send an inactivity notice, lock it, send a final notice, or delete it). The button posts here with the project
 *   id and the stage. This file re-checks that the stage really is the next one and really is due (the page may be
 *   out of date), then does it. Nothing happens by itself and nothing is deleted here: "delete" only goes to the
 *   existing delete page, which asks the owner to type the project's title.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   POST from index.php. A plain link (GET) gets 405.
 *
 * WHAT IT CONNECTS TO
 *   require_owner() (auth.php), winddown_status() and winddown_run() (src/winddown.php), find a project row in projects.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

// Owners only, POST only, with the security token.
$owner = require_owner();
require_post();
csrf_check();

$raw = post_string("id");
$stage = post_string("stage");
$stmt = db()->prepare("SELECT id, title, status, last_activity_at FROM projects WHERE id = ?");
$stmt->execute([ctype_digit($raw) && strlen($raw) <= 12 ? (int)$raw : 0]);
$project = $stmt->fetch();

if (!is_array($project)) {
    flash_set("That project doesn't exist.");
    redirect("index.php");
}

$status = winddown_status($project);
// The button names the stage ('notice', 'lock', 'final'); it must match what is due now, or nothing is done.
$wanted = ["notice" => "notice", "lock" => "locked", "final" => "final"][$stage] ?? "";

if ($wanted === "" || $status["next"] !== $stage || !$status["due"]) {
    flash_set("\"" . $project["title"] . "\" is not due for that step (it may have had activity since the page was drawn), so nothing was done.");
    redirect("index.php");
}

flash_set("\"" . $project["title"] . "\": " . winddown_run($project, $wanted, $owner));
redirect("index.php");

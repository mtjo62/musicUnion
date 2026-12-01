<?php declare(strict_types=1);
/**
 * FILE: approve.php  --  APPROVE / WITHDRAW / LOCK / UNLOCK  (the project creator's buttons)
 *
 * PURPOSE
 *   The one place that handles the step 8 buttons. It has no page of its own: it checks the
 *   request, does the action, sets a message, and sends the person back to the page they
 *   came from (project.php or lyrics.php). Keeping all four actions here means the
 *   rules (creator only, CSRF, note length) are written once.
 *
 *   approve  : mark one version or one lyric revision as Approved (optional note; optionally
 *              lock at the same time).
 *   withdraw : take an approval back (optionally unlocking the matching area in the same click). The old
 *              approval stays in the history.
 *   lock     : stop new lyric revisions ('lyrics') or new uploads and audio deletion ('uploads').
 *   unlock   : open the area again.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Small forms on project.php (per version, and the Locks section) and on lyrics.php (the
 *   shown revision) POST here with a hidden 'action'. A plain link (GET) gets 405.
 *
 * WHAT IT CONNECTS TO
 *   approve_item(), withdraw_approval(), set_project_lock() in src/approvals.php;
 *   require_project() (membership gate) and is_creator() in src/projects.php.
 *   Nothing here sends email: approvals and locks become "news" in the banner and the
 *   update emails the same way uploads do, and go out when someone presses "Email an update now".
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

// SECURITY: only the project's creator (the 'project manager') may do any of this, even if someone forges the request.
if (!is_creator($project, $user)) {
    http_response_code(403);
    exit("Only the project creator can do that.");
}

$action = post_string("action");
$note = clean_text(post_string("note"));

// Where to go afterwards: the lyrics page (for a lyrics revision) or the project page. Only these two are allowed.
$back = post_string("back") === "lyrics" ? "lyrics.php?id=" . $pid : "project.php?id=" . $pid;

// A note is optional but short.
if (mb_strlen($note, "UTF-8") > 200) {
    flash_set("The note is limited to 200 characters. Nothing was changed.");
    redirect($back);
}

// The item an approval is about: its type and its number (version number or lyric revision number).
$type = post_string("type");
$raw_number = post_string("number");
$number = ctype_digit($raw_number) && strlen($raw_number) <= 9 ? (int)$raw_number : 0;
$what = $type === "version" ? "v" . $number : "lyrics revision " . $number;

if ($action === "approve") {
    $result = approve_item($pid, $uid, $type, $number, $note);

    if ($result === "approved") {
        $message = ucfirst($what) . " approved.";

        // Optional tick-box: lock the matching area in the same click ('uploads' for a version, 'lyrics' for lyrics).
        if (post_string("also_lock") === "1") {
            $area = $type === "version" ? "uploads" : "lyrics";

            if (set_project_lock($pid, $uid, $area, true, "Locked when " . $what . " was approved") === "done") {
                $message .= " " . ucfirst(lock_areas()[$area]) . " are now locked.";
            }
        }

        // Only mention the email button when it really exists (email set up and someone has news waiting).
        $tell = email_enabled() && pending_notifications($project, $uid) !== []
            ? " Others will see it when they next look; press \"Email an update now\" to tell them by email."
            : " Others will see it when they next open the project.";
        flash_set($message . $tell);
    } elseif ($result === "already") {
        flash_set(ucfirst($what) . " is already approved.");
    } elseif ($result === "audio_removed") {
        flash_set("v" . $number . " can't be approved because its audio was deleted.");
    } else {
        flash_set("That item doesn't exist.");
    }
} elseif ($action === "withdraw") {
    $result = withdraw_approval($pid, $uid, $type, $number, $note);
    $message = $result === "withdrawn"
        ? "The approval of " . $what . " was withdrawn. The earlier approval stays in the history."
        : ucfirst($what) . " isn't approved, so there was nothing to withdraw.";

    // Optional tick-box: also open the matching lock in the same click (the mirror of "Also lock" when approving).
    if ($result === "withdrawn" && post_string("also_unlock") === "1") {
        $area = $type === "version" ? "uploads" : "lyrics";

        if (set_project_lock($pid, $uid, $area, false, "Unlocked when the approval of " . $what . " was withdrawn") === "done") {
            $message .= " " . ucfirst(lock_areas()[$area]) . " are now unlocked.";
        }
    }

    flash_set($message);
} elseif ($action === "lock" || $action === "unlock") {
    $area = post_string("area");

    if (!isset(lock_areas()[$area])) {
        flash_set("That can't be locked.");
    } else {
        $result = set_project_lock($pid, $uid, $area, $action === "lock", $note);
        flash_set($result === "done"
            ? ucfirst(lock_areas()[$area]) . ($action === "lock" ? " are now locked." : " are now unlocked.")
            : ucfirst(lock_areas()[$area]) . ($action === "lock" ? " are already locked." : " are already unlocked."));
    }
}

redirect($back);

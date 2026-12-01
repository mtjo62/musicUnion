<?php declare(strict_types=1);
/**
 * FILE: version_delete.php  --  DELETE ONE VERSION'S AUDIO FILE (record is kept)
 *
 * PURPOSE
 *   Confirmation page for removing just the audio of a version, to free disk space.
 *   The version's record (who, when, stage, notes, AI details) stays forever; only the
 *   file is deleted. Allowed for the uploader and for the project creator.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   'Delete audio' links on project.php and storage.php. GET shows the warning; the
 *   button POSTs back here.
 *
 * WHAT IT CONNECTS TO
 *   find_version_for_user(), can_delete_audio(), remove_version_audio() (versions.php).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

// Must be logged in.
$user = require_login();
$uid = (int)$user["id"];
$is_post = ($_SERVER["REQUEST_METHOD"] ?? "") === "POST";
$raw = $is_post ? post_string("id") : get_string("id");
// Find the version, but only if this user is a member of its project (otherwise 404, same as 'doesn't exist').
$version = ctype_digit($raw) && strlen($raw) <= 12 ? find_version_for_user((int)$raw, $uid) : null;

if ($version === null) {
    http_response_code(404);
    exit("Not found.");
}

$pid = (int)$version["project_id"];

// Already removed earlier: nothing to do, go back with a message.
if ($version["audio_removed_at"] !== null) {
    flash_set("The audio for that version was already removed.");
    redirect("project.php?id=" . $pid);
}

// Permission: only the uploader or the project creator. Everyone else gets 403.
if (!can_delete_audio($version, $uid, (int)$version["project_creator"])) {
    http_response_code(403);
    exit("Only the uploader or the project creator can delete this audio.");
}

// STEP 8: while uploads are locked the audio files are frozen (so approved files can't disappear).
if (area_is_locked($pid, "uploads")) {
    flash_set("Uploads are locked, so audio can't be deleted right now. The project creator can unlock them.");
    redirect("project.php?id=" . $pid);
}

// Confirmed: delete the file, keep the record, go back to the project.
if ($is_post) {
    csrf_check();

    try {
        remove_version_audio((int)$version["id"], $uid);
    } catch (ProjectLockedException $e) {
        // A lock pressed in the same instant: nothing was deleted.
        flash_set("Uploads were just locked, so the audio was not deleted.");
        redirect("project.php?id=" . $pid);
    }

    flash_set("Audio removed for version " . (int)$version["version_number"] . ". Its notes and history are kept.");
    redirect("project.php?id=" . $pid);
}

// Otherwise show the warning page (with a 'download a copy first' link).
page_start("Delete audio", $user);
?>
<p>You are about to delete the audio file for <strong>version <?= (int)$version["version_number"] ?><?= $version["title"] !== "" ? " (" . h((string)$version["title"]) . ")" : "" ?></strong> in <strong><?= h((string)$version["project_title"]) ?></strong>.</p>
<p>The file is removed from the server for good and <strong>can't be recovered</strong>. The record stays: who uploaded it, when, the stage, and the notes. Anyone who needs the audio should download it first.</p>
<p><a href="audio.php?id=<?= (int)$version["id"] ?>&amp;dl=1">Download a copy first</a> (<?= h(format_bytes((int)$version["size_bytes"])) ?>)</p>
<?php /*
   The confirm button. Cancel just returns to the project.
*/ ?>
<form method="post" action="version_delete.php">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$version["id"] ?>">
    <?php /* STEP 13e: wide gap between the delete button and Cancel (see .form-actions in style.css). */ ?>
    <div class="form-actions">
        <button type="submit">Delete the audio</button>
        <a href="project.php?id=<?= $pid ?>">Cancel</a>
    </div>
</form>
<?php
page_end();

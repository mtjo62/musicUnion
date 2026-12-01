<?php declare(strict_types=1);
/**
 * FILE: project_delete.php  --  DELETE A WHOLE PROJECT (with a confirmation step)
 *
 * PURPOSE
 *   The one place anything is permanently destroyed. Allowed only for the project's
 *   creator or the site owner. To prevent accidents the person must type the project's
 *   exact title. Shows exactly what will be lost and offers links to save copies first.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   'Delete this project' on project.php, or 'Delete...' on the owner's Storage page.
 *   GET shows the confirmation; POST (with the typed title) performs the deletion.
 *
 * WHAT IT CONNECTS TO
 *   find_project_for_deletion() and delete_project() (projects.php), site_storage_by_project()
 *   (versions.php) for the file count and size.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

/**
 * Delete a whole project for good: versions, audio, lyrics, history. Only the project's creator or
 * the site owner. The person has to type the project's title, so it can't happen by accident.
 */

// Must be logged in.
$user = require_login();
$is_post = ($_SERVER["REQUEST_METHOD"] ?? "") === "POST";
$raw = $is_post ? post_string("id") : get_string("id");
// Find the project only if this user is its creator or the site owner. Everyone else sees 404.
$project = ctype_digit($raw) && strlen($raw) <= 12 ? find_project_for_deletion((int)$raw, $user) : null;

if ($project === null) {
    http_response_code(404);
    exit("Not found.");
}

$pid = (int)$project["id"];
$title = (string)$project["title"];
$error = "";

// Confirmation submitted. The typed title must match exactly (compared in constant time).
if ($is_post) {
    csrf_check();

    if (!hash_equals($title, trim(post_string("confirm_title")))) {
        $error = "That doesn't match the project's title. Type it exactly as shown.";
    } else {
        // Delete the database rows, then the audio files. $left = how many files could not be removed (we tell the person).
        $left = delete_project($pid);
        flash_set("Deleted the project \u{201C}" . $title . "\u{201D}."
            . ($left > 0 ? " " . $left . " audio file(s) could not be removed from the server; ask your host or remove them from the data/audio folder." : ""));
        redirect("index.php");
    }
}

// Is this person actually a member? The owner may not be, which changes which links we offer.
$member = find_project_for_user($pid, (int)$user["id"]) !== null;
$files = 0;
$bytes = 0;

// Look up how many audio files and bytes will be removed, for the warning text.
foreach (site_storage_by_project() as $row) {
    if ((int)$row["id"] === $pid) {
        $files = (int)$row["files"];
        $bytes = (int)$row["bytes"];
    }
}

// STEP 9: the project archive section. Work out how big the zip will be (audio files that still exist plus a few
// small text files) so the person is warned it can take a while, and who last asked for one and when.
$flash = flash_take();
$audio_files = 0;
$audio_bytes = 0;

foreach (list_versions($pid) as $v) {
    if ($v["audio_removed_at"] === null && version_file_path(is_string($v["stored_name"]) ? $v["stored_name"] : null) !== null) {
        $audio_files++;
        $audio_bytes += (int)$v["size_bytes"];
    }
}

$last_by = "";

if ($project["archive_at"] !== null && $project["archive_by"] !== null) {
    $stmt = db()->prepare("SELECT display_name FROM users WHERE id = ?");
    $stmt->execute([(int)$project["archive_by"]]);
    $last_by = (string)($stmt->fetchColumn() ?: "someone");
}

page_start("Delete project", $user);

if ($flash !== "") {
    echo "<p class=\"notice\">" . h($flash) . "</p>\n";
}

show_error($error);
?>
<?php /*
   The warning, the 'keep a copy first' links (members only), and the confirmation form.
*/ ?>
<p>You are about to delete <strong><?= h($title) ?></strong> (started by <?= h((string)$project["creator_name"]) ?>).</p>
<p><strong>This can't be undone.</strong> It removes <?= $files ?> audio file<?= $files === 1 ? "" : "s" ?> (<?= h(format_bytes($bytes)) ?>),
    every version's record and notes, all lyric revisions, the member list and the project history.
    Nothing is kept anywhere, and no backup is made.</p>
<?php if ($member) : ?>
<p>Keep a copy first: <a href="export.php?id=<?= $pid ?>">CSV of the versions</a> &middot;
    <a href="history.php?id=<?= $pid ?>">Project history</a> (print to PDF) &middot;
    <a href="lyrics.php?id=<?= $pid ?>">Lyrics</a>. Download any audio you want to keep from the project page.</p>
<?php endif; ?>
<?php /*
   STEP 9: the archive. A POST button (a link could be triggered from another site). It can be pressed again.
   The size notice is the warning that a big project takes a while before the browser starts saving.
*/ ?>
<h2>Save a copy first</h2>
<p>The archive is one zip with <?= $audio_files ?> audio file<?= $audio_files === 1 ? "" : "s" ?> (<?= h(format_bytes($audio_bytes)) ?>),
    the versions list, every lyric revision, the full history and a README.</p>
<form method="post" action="project_archive.php" class="inline">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $pid ?>">
    <button type="submit">Download project archive (zip)</button>
</form>
<p class="muted">Large archives can take a minute or two to start downloading<?= $audio_bytes > 200 * 1048576 ? " (this one is " . h(format_bytes($audio_bytes)) . ")" : "" ?>.
    Keep this page open until your browser finishes the download, then check that the zip opens before deleting.
    <?php if ($last_by !== "") : ?>Last requested on <?= h(date("Y-m-d H:i", (int)$project["archive_at"])) ?> by <?= h($last_by) ?>.<?php endif; ?></p>
<h2>Delete</h2>
<form method="post" action="project_delete.php">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $pid ?>">
    <label>Type the project title to confirm
        <input type="text" name="confirm_title" autocomplete="off" required>
    </label>
    <?php /* STEP 13e/13f: the button and Cancel sit in .form-actions, which keeps a wide gap between them (a slip of the thumb on a phone must not delete a project). */ ?>
    <div class="form-actions">
        <button type="submit">Delete this project for good</button>
        <a href="<?= $member ? "project.php?id=" . $pid : "storage.php" ?>">Cancel</a>
    </div>
</form>
<?php
page_end();

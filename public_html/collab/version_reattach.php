<?php declare(strict_types=1);
/**
 * FILE: version_reattach.php  --  PUT THE ORIGINAL AUDIO FILE BACK (step 13)
 *
 * PURPOSE
 *   When a version's audio file has gone missing from the server, the uploader or the project creator can upload the ORIGINAL
 *   file here. It is saved only if its size and SHA-256 fingerprint match what was recorded at the first upload. Nothing else
 *   about the version changes, and the repair is recorded in the project history.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   The "put it back here" link on project.php and the links on files_check.php. GET shows the form; the form posts back here.
 *
 * WHAT IT CONNECTS TO
 *   find_version_for_user() (members only), can_reattach_audio() and reattach_audio() in src/reattach.php.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

$user = require_login();
$uid = (int)$user["id"];
$is_post = ($_SERVER["REQUEST_METHOD"] ?? "") === "POST";
$raw = $is_post ? post_string("id") : get_string("id");
$version = ctype_digit($raw) && strlen($raw) <= 12 ? find_version_for_user((int)$raw, $uid) : null;

if ($version === null) {
    http_response_code(404);
    exit("Not found.");
}

if (!can_reattach_audio($version, $uid)) {
    http_response_code(403);
    exit("Only the uploader or the project creator can put this audio back.");
}

$pid = (int)$version["project_id"];

// Not missing (or deliberately removed): nothing to do.
if (!audio_file_missing($version)) {
    flash_set($version["audio_removed_at"] !== null ? "That audio was removed on purpose, so it can't be put back." : "That version's audio file is not missing.");
    redirect("project.php?id=" . $pid);
}

$error = "";

if ($is_post) {
    $length = (int)($_SERVER["CONTENT_LENGTH"] ?? 0);
    $file = $_FILES["audio"] ?? null;

    if ($_POST === [] && $_FILES === [] && $length > 0) {
        $error = "That file is larger than this server accepts. Ask the person who runs this site about the upload limit.";
    } else {
        csrf_check();

        if (!is_array($file) || !isset($file["error"]) || is_array($file["error"])) {
            $error = "Choose the original file.";
        } elseif ((int)$file["error"] !== UPLOAD_ERR_OK) {
            $error = upload_error_message((int)$file["error"]);
        } elseif (!is_uploaded_file((string)$file["tmp_name"])) {
            $error = "The upload could not be verified.";
        } else {
            $result = reattach_audio($version, (string)$file["tmp_name"], $uid, (string)$file["name"]);
            $error = $result["error"];

            if ($error === "") {
                $n = count($result["restored"]);
                flash_set("The original file for v" . (int)$version["version_number"] . " is back."
                    . ($n > 1 ? " The same file also fits " . ($n - 1) . " other missing version" . ($n === 2 ? "" : "s") . " of yours, which now have their audio too." : "")
                    . " See the project history for how each file was checked.");
                redirect("project.php?id=" . $pid);
            }
        }
    }
}

page_start("Put the original audio back", $user);
show_error($error);
?>
<p>Version <?= (int)$version["version_number"] ?> of <strong><?= h((string)$version["project_title"]) ?></strong>
    (<?= h(strtoupper((string)$version["format"])) ?>, <?= h(format_bytes((int)$version["size_bytes"])) ?>, uploaded by <?= h((string)$version["uploader_name"]) ?>
    on <?= h(date("Y-m-d", (int)$version["uploaded_at"])) ?>) has lost its audio file on the server.</p>
<p>Upload the original file again. It is accepted only if it is exactly the same file: the same size and the same SHA-256 fingerprint that was recorded
    when it was first uploaded. A different or changed file is refused and nothing is saved. The original name was
    <strong><?= h((string)$version["original_name"]) ?></strong>.</p>
<?php if (preg_match('/^[a-f0-9]{64}$/', (string)$version["sha256"]) === 1) : ?>
<p class="hint">Fingerprint on record: <code><?= h((string)$version["sha256"]) ?></code></p>
<?php else : ?>
<p class="hint">This version was uploaded before fingerprints were recorded, so the file can only be checked by its size and its file name (it must be named
    <strong><?= h((string)$version["original_name"]) ?></strong>). The history will say so.</p>
<?php endif; ?>
<p class="hint">If you uploaded the same file more than once, this one file also fills in the other missing versions that match it (the ones you're allowed to repair).</p>
<form method="post" action="version_reattach.php" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int)$version["id"] ?>">
    <label>Original file
        <input type="file" name="audio" required>
    </label>
    <?php /* STEP 13e: same button/Cancel spacing as the delete pages (see .form-actions in style.css). */ ?>
    <div class="form-actions">
        <button type="submit">Put the file back</button>
        <a href="project.php?id=<?= $pid ?>">Cancel</a>
    </div>
</form>
<?php
page_end();

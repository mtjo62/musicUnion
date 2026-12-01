<?php declare(strict_types=1);
/**
 * FILE: version_new.php  --  UPLOAD A NEW AUDIO VERSION (the busiest page)
 *
 * PURPOSE
 *   The upload form and everything that checks an upload before it is accepted: file
 *   size, type (by looking inside the file, not trusting its name), the project's allowed
 *   formats, project and site storage limits, the 'made from' link, and the AI
 *   provenance fields. Only if every check passes is the file saved and a record created.
 *   Files are never overwritten: each upload becomes the next version number.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   'Add a version' on project.php?id=N (the id stays in the address for GET and POST).
 *   GET shows the form; POST (multipart/form-data, carrying the file) performs the upload.
 *
 * WHAT IT CONNECTS TO
 *   versions.php (limits, format detection, create_version, file_sha256, audio_dir),
 *   projects.php (require_project), lyrics.php (AI_TOOL_MAX / AI_PROMPT_MAX constants),
 *   helpers.php. The saved file is served later by audio.php.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

// Must be logged in and a member of the project in the address (otherwise 404).
$user = require_login();
$uid = (int)$user["id"];
$project = require_project($user);   // the id comes from the URL, on GET and on POST
$pid = (int)$project["id"];
$is_post = ($_SERVER["REQUEST_METHOD"] ?? "") === "POST";

// STEP 8: if the creator locked uploads, show the explanation instead of the form (for opening AND uploading).
if (area_is_locked($pid, "uploads")) {
    page_start("Uploads are locked", $user);
    echo "<p><a href=\"project.php?id=" . $pid . "\">&larr; " . h((string)$project["title"]) . "</a></p>\n";
    echo "<p class=\"notice locked\">" . h(lock_message($pid, "uploads")) . "</p>\n";
    page_end();
    exit;
}

// Work out all the limits and allowed formats up front; they feed both the checks and the hint text on the form.
$max = max_upload_bytes();
$used = storage_used_bytes();
$limit = storage_limit_bytes();
$project_used = project_storage_bytes($pid);
$project_limit = project_limit_bytes($project);   // 0 = this project has no limit of its own
$site_formats = site_allowed_formats();
$allowed = project_allowed_formats($project);
$stages = stage_options();

// Form field values, with defaults. They are filled back into the form if an error occurs so nothing typed is lost.
$error = "";
$title = "";
$stage = "Demo";
$tempo_key = "";
$ai_used = false;
$ai_note = "";
$ai_tool = "";
$ai_prompt = "";
$source = "";
$note = "";
$existing = list_versions($pid);   // for the "made from" list

// Upload submitted.
if ($is_post) {
    $length = (int)($_SERVER["CONTENT_LENGTH"] ?? 0);

    // If the file was bigger than PHP's post_max_size, PHP discards the whole request and $_POST/$_FILES arrive EMPTY. Detect that and explain.
    if ($_POST === [] && $_FILES === [] && $length > 0) {
        // PHP drops the whole request when it exceeds post_max_size
        $error = "That upload is larger than this server accepts (" . format_bytes($max)
            . " per file). Try FLAC or MP3, or ask your host to raise upload_max_filesize and post_max_size.";
    } else {
        // A normal submission. First the security token.
        csrf_check();

        // Clean every text field. AI fields are kept only if the AI box was ticked.
        $title = clean_text(post_string("title"));
        $stage = post_string("stage");
        $tempo_key = clean_text(post_string("tempo_key"));
        $ai_used = post_string("ai_used") === "1";
        $ai_note = $ai_used ? clean_text(post_string("ai_note")) : "";
        $ai_tool = $ai_used ? clean_text(post_string("ai_tool")) : "";
        $ai_prompt = $ai_used ? clean_text(post_string("ai_prompt")) : "";
        $source = post_string("source_version");
        $note = clean_text(post_string("note"), true);
        $file = $_FILES["audio"] ?? null;

        // VALIDATION CHAIN: the first failing check sets $error and the rest are skipped. Order: field lengths -> 'made from' -> was a file sent -> did PHP receive it OK -> is it a genuine HTTP upload.
        if (!in_array($stage, $stages, true)) {
            $error = "Choose a stage.";
        } elseif (mb_strlen($title, "UTF-8") > 60) {
            $error = "The title is limited to 60 characters.";
        } elseif (mb_strlen($tempo_key, "UTF-8") > 40) {
            $error = "Tempo/key is limited to 40 characters.";
        } elseif (mb_strlen($ai_note, "UTF-8") > 120) {
            $error = "The AI note is limited to 120 characters.";
        } elseif (mb_strlen($ai_tool, "UTF-8") > AI_TOOL_MAX) {
            $error = "The AI tool is limited to " . AI_TOOL_MAX . " characters.";
        } elseif (mb_strlen($ai_prompt, "UTF-8") > AI_PROMPT_MAX) {
            $error = "The prompt/settings note is limited to " . AI_PROMPT_MAX . " characters.";
        } elseif ($source !== "" && !(ctype_digit($source) && strlen($source) <= 9 && version_number_exists($pid, (int)$source))) {
            $error = "Choose a version from this project for \"made from\", or leave it as none.";
        } elseif (mb_strlen($note, "UTF-8") > 2000) {
            $error = "The note is limited to 2000 characters.";
        } elseif (!is_array($file) || !isset($file["error"]) || is_array($file["error"])) {
            $error = "Choose an audio file to upload.";
        } elseif ((int)$file["error"] !== UPLOAD_ERR_OK) {
            $error = upload_error_message((int)$file["error"]);
        } elseif (!is_uploaded_file((string)$file["tmp_name"])) {
            $error = "The upload could not be verified.";
        // The upload itself is acceptable so far: inspect the file (size, extension, and the real format from its first bytes).
        } else {
            $tmp = (string)$file["tmp_name"];
            $size = (int)filesize($tmp);
            $original = (string)$file["name"];
            $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
            $detected = detect_audio_format($tmp);

            // FILE CHECKS: not empty, not over the per-file limit, extension allowed by the app / the site / this project, contents match the extension, then project and site storage space.
            if ($size <= 0) {
                $error = "That file is empty.";
            } elseif ($size > $max) {
                $error = "That file is " . format_bytes($size) . ", and the limit is " . format_bytes($max) . " per file.";
            } elseif (!in_array($ext, supported_formats(), true)) {
                $error = "Only " . format_list($allowed) . " files are accepted"
                    . ($allowed === supported_formats() ? "." : " here.");
            } elseif (!in_array($ext, $site_formats, true)) {
                $error = strtoupper($ext) . " files aren't accepted on this server, to save space. Convert to "
                    . format_list($site_formats) . " first"
                    . (in_array("flac", $site_formats, true) ? " (FLAC is lossless and usually about half the size of WAV; use a 24-bit WAV as the source)." : ".");
            } elseif (!in_array($ext, $allowed, true)) {
                $error = strtoupper($ext) . " files aren't accepted in this project (the project creator chose "
                    . format_list($allowed) . "). Convert the file, or ask the creator to allow " . strtoupper($ext) . ".";
            } elseif ($detected !== $ext) {
                $error = "That file doesn't look like a real ." . $ext . " file. If it is, re-export it and try again.";
            } elseif ($project_limit > 0 && $project_used + $size > $project_limit) {
                $error = "This project's storage limit is reached (" . format_bytes(max(0, $project_limit - $project_used))
                    . " free of " . format_bytes($project_limit) . "). Ask the project creator to raise it, or remove audio you no longer need.";
            } elseif ($used + $size > $limit) {
                $error = "Not enough storage left on the site (" . format_bytes(max(0, $limit - $used)) . " free). Remove audio you no longer need first.";
            } else {
                // All checks passed. Pick a random 32-hex-character file name (nobody can guess it) and move the file into the private audio folder.
                $stored = bin2hex(random_bytes(16)) . "." . $ext;
                $dest = audio_dir() . "/" . $stored;

                if (!move_uploaded_file($tmp, $dest)) {
                    error_log("move_uploaded_file failed for project " . $pid);
                    $error = "The server couldn't save the file.";
                } else {
                    // Owner read/write, group read only; then fingerprint the file with SHA-256.
                    @chmod($dest, 0640);
                    $sha256 = file_sha256($dest);

                    // Create the database record. If that fails, delete the file we just saved so nothing is left orphaned.
                    try {
                        create_version($pid, $uid, [
                            "title"         => $title,
                            "stage"         => $stage,
                            "note"          => $note,
                            "tempo_key"     => $tempo_key,
                            "ai_used"       => $ai_used,
                            "ai_note"       => $ai_note,
                            "ai_tool"       => $ai_tool,
                            "ai_prompt"     => $ai_prompt,
                            "source_version_number" => $source !== "" ? (int)$source : null,
                            "sha256"        => $sha256,
                            "original_name" => mb_substr(clean_text(basename(str_replace("\\", "/", $original))), 0, 120, "UTF-8"),
                            "stored_name"   => $stored,
                            "format"        => $ext,
                            "size_bytes"    => $size,
                        ]);
                    // STEP 8: a lock pressed while the file was uploading is caught inside create_version(). The
                    // saved file is removed again and the person is told; no record was made.
                    } catch (ProjectLockedException $e) {
                        @unlink($dest);
                        flash_set("Uploads were locked while your file was uploading, so it was not added. Ask the project creator to unlock uploads.");
                        redirect("project.php?id=" . $pid);
                    } catch (Throwable $e) {
                        @unlink($dest);

                        throw $e;
                    }

                    // Success message, plus a warning if the project or the site is now 80%+ full. Then back to the project page.
                    $percent = storage_percent($used + $size, $limit);
                    $message = "Version uploaded.";

                    if ($project_limit > 0 && storage_percent($project_used + $size, $project_limit) >= 80) {
                        $message .= " Heads up: this project's storage is now "
                            . storage_percent($project_used + $size, $project_limit) . "% full ("
                            . format_bytes($project_used + $size) . " of " . format_bytes($project_limit) . ").";
                    }

                    if ($percent >= 80) {
                        $message .= " Heads up: site storage is now " . $percent . "% full ("
                            . format_bytes($used + $size) . " of " . format_bytes($limit) . ").";
                    }

                    flash_set($message);
                    redirect("project.php?id=" . $pid);
                }
            }
        }
    }
}

// Show the form (or a message if the server has uploads switched off).
page_start("Add a version", $user);
// Reminder: someone in this project may not have been told about recent changes (see notify_box in src/layout.php).
notify_box($project, (int)$user["id"]);
echo "<p><a href=\"project.php?id=" . $pid . "\">&larr; " . h((string)$project["title"]) . "</a></p>\n";
show_error($error);

if ($max <= 0) {
    echo "<p class=\"error\">Uploads are switched off on this server.</p>\n";
    page_end();
    exit;
}
?>
<?php /*
   Hints: accepted formats, size limit, current usage.
*/ ?>
<p class="hint"><?= h(format_list($allowed)) ?>, up to <?= h(format_bytes($max)) ?> per file.
    <?= $project_limit > 0 ? "This project: " . h(format_bytes($project_used)) . " of " . h(format_bytes($project_limit)) . " used. " : "" ?>
    Site storage: <?= h(format_bytes($used)) ?> of <?= h(format_bytes($limit)) ?> used.
    Uploads can take a while on a slow connection, so wait for the page to finish.</p>
<?php if (in_array("wav", $allowed, true) && in_array("flac", $allowed, true)) : ?>
<p class="hint">Tip: FLAC is lossless like WAV but usually about half the size, so it uploads faster and uses less space.</p>
<?php elseif (!in_array("wav", $allowed, true)) : ?>
<p class="hint">WAV isn't accepted here. Convert to FLAC for lossless quality (free tools such as Audacity can do it; use a 24-bit WAV as the source), or use MP3.</p>
<?php endif; ?>
<?php /*
   The upload form. enctype=multipart/form-data is what allows a file to be sent.
*/ ?>
<?php /*
   data-max-bytes / data-max-text feed upload_check.js, which warns about an over-size file BEFORE the upload starts
   (a host firewall can otherwise answer with a bare 500 page). The server still checks the size itself.
*/ ?>
<p class="error" id="size-warning" role="alert" hidden></p>
<form method="post" action="version_new.php?id=<?= $pid ?>" enctype="multipart/form-data" data-max-bytes="<?= (int)$max ?>" data-max-text="<?= h(format_bytes($max)) ?>">
    <?= csrf_field() ?>
    <label>Audio file
        <input type="file" name="audio" accept="<?= h(implode(",", array_map(static fn(string $f): string => "." . $f, $allowed))) ?>" required>
    </label>
    <label>Stage
        <select name="stage" required>
            <?php foreach ($stages as $s) : ?>
            <option value="<?= h($s) ?>"<?= $s === $stage ? " selected" : "" ?>><?= h($s) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Title (optional)
        <input type="text" name="title" value="<?= h($title) ?>" maxlength="60" placeholder="e.g. acoustic mix">
    </label>
    <label>Tempo / key (optional)
        <input type="text" name="tempo_key" value="<?= h($tempo_key) ?>" maxlength="40" placeholder="e.g. 105 BPM, Am">
    </label>
    <?php /*
       'Made from': pick an earlier version of this project to record where this one came from.
    */ ?>
    <label>Made from (optional)
        <select name="source_version">
            <option value="">None / not applicable</option>
            <?php foreach ($existing as $e) : ?>
            <option value="<?= (int)$e["version_number"] ?>"<?= $source === (string)(int)$e["version_number"] ? " selected" : "" ?>>v<?= (int)$e["version_number"] ?><?= $e["title"] !== "" ? " - " . h((string)$e["title"]) : "" ?> (<?= h((string)$e["stage"]) ?>)</option>
            <?php endforeach; ?>
        </select>
    </label>
    <?php /*
       AI provenance fields (saved only when the tick box is ticked).
    */ ?>
    <fieldset>
        <legend>AI</legend>
        <label class="check">
            <input type="checkbox" name="ai_used" value="1"<?= $ai_used ? " checked" : "" ?>> AI was used on this version
        </label>
        <p class="hint">The three fields below are only saved if the box above is ticked.</p>
        <label>AI tool and model
            <input type="text" name="ai_tool" value="<?= h($ai_tool) ?>" maxlength="<?= AI_TOOL_MAX ?>" placeholder="e.g. Suno v4.5">
        </label>
        <label>What the AI did
            <input type="text" name="ai_note" value="<?= h($ai_note) ?>" maxlength="120" placeholder="e.g. vocal and lead guitar stems">
        </label>
        <label>Prompt or settings (optional)
            <input type="text" name="ai_prompt" value="<?= h($ai_prompt) ?>" maxlength="<?= AI_PROMPT_MAX ?>" placeholder="e.g. style prompt, or where it is saved">
        </label>
    </fieldset>
    <label>Note (optional)
        <textarea name="note" rows="5" maxlength="2000"><?= h($note) ?></textarea>
    </label>
    <button type="submit">Upload version</button>
</form>
<script src="upload_check.js"></script>
<?php
page_end();

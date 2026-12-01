<?php declare(strict_types=1);
/**
 * FILE: project_new.php  --  CREATE A NEW PROJECT
 *
 * PURPOSE
 *   A small form (title + optional note). Any logged-in person may create a project; they
 *   become its first member and its 'creator' (the one with admin powers over it).
 *
 * HOW A REQUEST REACHES THIS FILE
 *   The 'New project' button on the start page. GET shows the form; POST creates it.
 *
 * WHAT IT CONNECTS TO
 *   create_project() (projects.php), clean_text() (helpers.php), csrf, layout.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

// Must be logged in.
$user = require_login();
$error = "";
$title = "";
$note = "";

// Form submitted.
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    csrf_check();

    // Clean the inputs (control characters removed; the note may keep line breaks).
    $title = clean_text(post_string("title"));
    $note = clean_text(post_string("note"), true);

    // Validate lengths: title 1-100 characters, note up to 1000.
    if ($title === "" || mb_strlen($title, "UTF-8") > 100) {
        $error = "Enter a title (up to 100 characters).";
    } elseif (mb_strlen($note, "UTF-8") > 1000) {
        $error = "The note is limited to 1000 characters.";
    } else {
        // Create it and jump straight to the new project's page.
        $id = create_project((int)$user["id"], $title, $note);
        redirect("project.php?id=" . $id);
    }
}

page_start("New project", $user);
show_error($error);
?>
<?php /*
   The form.
*/ ?>
<?php /*
   STEP 11d: tell the new manager up front about the storage limit, the upload limit and the formats to use.
*/ ?>
<?php $default_mb = (int)config("default_project_limit_mb", 0); ?>
<div class="notice">
    <p><strong>Before you start:</strong>
    <?= $default_mb > 0 ? "each project holds up to " . h(format_bytes($default_mb * 1048576)) . " of audio. If you need more, you can ask the site owners from the project page." : "this project will have no storage limit of its own, but the site's total space is shared." ?></p>
    <p>Uploads are limited to <?= h(format_bytes(max_upload_bytes())) ?> per file. Use <strong>MP3 for demos</strong> and <strong>FLAC for production versions</strong> (lossless, about half the size of WAV). Downloading and deleting old audio you no longer need frees space.</p>
</div>
<form method="post" action="project_new.php">
    <?= csrf_field() ?>
    <label>Title
        <input type="text" name="title" value="<?= h($title) ?>" maxlength="100" required autofocus>
    </label>
    <label>Note (optional)
        <textarea name="note" rows="4" maxlength="1000"><?= h($note) ?></textarea>
    </label>
    <button type="submit">Create project</button>
</form>
<?php
page_end();

<?php declare(strict_types=1);
/**
 * FILE: files_check.php  --  WHICH AUDIO FILES ARE MISSING FROM THE SERVER? (step 13, site owners only)
 *
 * PURPOSE
 *   Lists every version whose audio file is not on the server although nobody removed it in the app. It only reads and
 *   reports; it changes nothing. The uploader or the project creator can put the original back from the version's link.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   'Files' in the owner's Admin menu, and a banner on the owner's start page when something is missing.
 *
 * WHAT IT CONNECTS TO
 *   require_owner() (auth.php), missing_audio_versions() (src/reattach.php).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

$user = require_owner();
$missing = missing_audio_versions();

page_start("Files check", $user);
?>
<p>This looks for versions whose audio file is not on the server. Audio that someone removed on purpose in the app is not listed (the project history shows those).</p>
<?php if ($missing === []) : ?>
<p class="notice">All audio files are present.</p>
<?php else : ?>
<p class="error" role="alert"><?= count($missing) ?> audio file<?= count($missing) === 1 ? " is" : "s are" ?> missing. If the person who uploaded it still has the original, they (or the project creator) can put it back.</p>
<?php table_start("Missing audio files", true) ?>
    <tr><th>Project</th><th>Version</th><th>Uploaded by</th><th>Date</th><th>Original</th><th>Fingerprint</th><th></th></tr>
    <?php foreach ($missing as $v) : ?>
    <tr>
        <td><?= h((string)$v["project_title"]) ?></td>
        <td>v<?= (int)$v["version_number"] ?></td>
        <td><?= h((string)$v["uploader_name"]) ?></td>
        <td><?= h(date("Y-m-d", (int)$v["uploaded_at"])) ?></td>
        <td><?= h((string)$v["original_name"]) ?> (<?= h(strtoupper((string)$v["format"])) ?>, <?= h(format_bytes((int)$v["size_bytes"])) ?>)</td>
        <td><code><?= h(substr((string)$v["sha256"], 0, 12)) ?></code></td>
        <td><a href="version_reattach.php?id=<?= (int)$v["id"] ?>">Put the original back</a></td>
    </tr>
    <?php endforeach; ?>
<?php table_end() ?>
<p class="hint">The link opens only for the uploader and the project creator. If that isn't you, ask them.</p>
<?php endif; ?>
<?php
page_end();

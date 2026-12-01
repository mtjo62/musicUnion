<?php declare(strict_types=1);
/**
 * FILE: storage.php  --  WHERE THE DISK SPACE IS GOING
 *
 * PURPOSE
 *   Two views. Without ?id=: the owner sees every project and every person with sizes
 *   (titles and sizes only; the owner still can't open projects they aren't in).
 *   With ?id=N: any member sees one project's usage, who uploaded what, and the 10
 *   largest files with links to delete audio. Nothing is deleted from here.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   'Storage' in the owner's navigation, and the storage link on each project page.
 *
 * WHAT IT CONNECTS TO
 *   Usage/limit functions in versions.php; require_project() (projects.php) for the
 *   per-project view; version_delete.php and project_delete.php (links).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

/**
 * Where the space is going. With ?id= it shows one project (any member). Without it, the
 * site owner sees every project and person. Nothing here deletes anything on its own.
 */

// Any logged-in user may load this page; the owner-only part is checked below.
$user = require_login();
$uid = (int)$user["id"];
// Whole-site numbers for the bar at the top.
$used = storage_used_bytes();
$limit = storage_limit_bytes();
$pct = storage_percent($used, $limit);

// No ?id=: this is the site-wide view, which is for the owner only (others get 404).
if (get_string("id") === "") {
    if ($user["role"] !== "owner") {
        http_response_code(404);
        exit("Not found.");
    }

    $flash = flash_take();
    page_start("Storage", $user);

    // STEP 11d: show the one-time message (for example "storage limit saved") after an owner changes a limit.
    if ($flash !== "") {
        echo "<p class=\"notice\">" . h($flash) . "</p>\n";
    }
    ?>
<?php /*
   Site-wide usage line; the 'warn' style appears at 80% or more.
*/ ?>
<p class="storage<?= $pct >= 80 ? " warn" : "" ?>">Site storage: <?= h(format_bytes($used)) ?> of <?= h(format_bytes($limit)) ?> used (<?= $pct ?>%).</p>
<p class="hint">As owner you can see how much each project and person is using. Titles and sizes only: you can't open a project you aren't a member of.</p>

<?php /*
   STEP 11d: managers asking for more space (open requests only; changing the project's limit closes one).
*/ ?>
<?php $requests = open_storage_requests(); ?>
<?php if ($requests !== []) : ?>
<h2 id="requests">Asking for more space</h2>
<?php foreach ($requests as $rq) : ?>
<p class="notice"><strong><?= h($rq["title"]) ?></strong>: <?= h((string)$rq["requester_name"]) ?> asked on <?= h(date("Y-m-d", (int)$rq["created_at"])) ?>.
    Using <?= h(format_bytes((int)$rq["used"])) ?> of <?= $rq["storage_limit_mb"] === null ? "no limit" : h(format_bytes((int)$rq["storage_limit_mb"] * 1048576)) ?>.
    <?= $rq["message"] !== "" ? "Message: " . h((string)$rq["message"]) : "" ?> Change the limit in the table below.</p>
<?php endforeach; ?>
<?php endif; ?>

<?php /*
   Table: usage per project, with a limit form (owners only change limits) and a Delete link to the confirm page.
*/ ?>
<h2>By project</h2>
<?php table_start("Storage by project", true) ?>
    <thead><tr><th>Project</th><th>Started by</th><th>Files</th><th>Used</th><th>Its limit (MB)</th><th></th></tr></thead>
    <tbody>
    <?php foreach (site_storage_by_project() as $row) : ?>
        <tr>
            <td><?= h((string)$row["title"]) ?></td>
            <td><?= h((string)$row["creator_name"]) ?></td>
            <td><?= (int)$row["files"] ?></td>
            <td><?= h(format_bytes((int)$row["bytes"])) ?></td>
            <td>
                <form method="post" action="project_limit.php" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$row["id"] ?>">
                    <input type="hidden" name="back" value="storage">
                    <input type="text" name="storage_limit_mb" value="<?= $row["storage_limit_mb"] !== null ? (int)$row["storage_limit_mb"] : "" ?>" inputmode="numeric" maxlength="7" size="7" aria-label="Storage limit in MB for <?= h((string)$row["title"]) ?> (blank = none)" placeholder="none">
                    <button type="submit">Save</button>
                </form>
            </td>
            <td><a href="project_delete.php?id=<?= (int)$row["id"] ?>">Delete&hellip;</a></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
<?php table_end() ?>

<?php /*
   Table: usage per uploader.
*/ ?>
<h2>By person</h2>
<?php table_start("Storage by person", false) ?>
    <thead><tr><th>Uploaded by</th><th>Files</th><th>Used</th></tr></thead>
    <tbody>
    <?php foreach (site_storage_by_person() as $row) : ?>
        <tr>
            <td><?= h((string)$row["display_name"]) ?></td>
            <td><?= (int)$row["files"] ?></td>
            <td><?= h(format_bytes((int)$row["bytes"])) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
<?php table_end() ?>
    <?php
    page_end();
    exit;
}

// With ?id=: the per-project view. require_project() 404s for non-members.
$project = require_project($user);
$pid = (int)$project["id"];
$p_used = project_storage_bytes($pid);
$p_limit = project_limit_bytes($project);
$p_pct = $p_limit > 0 ? storage_percent($p_used, $p_limit) : 0;

page_start("Storage: " . (string)$project["title"], $user);
// Reminder: someone in this project may not have been told about recent changes (see notify_box in src/layout.php).
notify_box($project, (int)$user["id"]);
echo "<p><a href=\"project.php?id=" . $pid . "\">&larr; " . h((string)$project["title"]) . "</a></p>\n";
?>
<?php /*
   Usage line for this project and for the site.
*/ ?>
<p class="storage<?= $p_pct >= 80 ? " warn" : "" ?>">
    This project: <?= h(format_bytes($p_used)) ?><?= $p_limit > 0 ? " of " . h(format_bytes($p_limit)) . " (" . $p_pct . "%)" : " (no limit of its own)" ?>.
    Site: <?= h(format_bytes($used)) ?> of <?= h(format_bytes($limit)) ?> (<?= $pct ?>%).
</p>
<p class="hint">Deleting audio frees the space and keeps the version's record. Only the uploader or the project creator can delete a file.</p>

<?php /*
   Usage by person, then the 10 largest files (the best place to free up space).
*/ ?>
<h2>By person</h2>
<?php $people = storage_by_person($pid); ?>
<?php if ($people === []) : ?>
<p class="hint">No audio is stored in this project.</p>
<?php else : ?>
<?php table_start("Storage by person", false) ?>
    <thead><tr><th>Uploaded by</th><th>Files</th><th>Used</th></tr></thead>
    <tbody>
    <?php foreach ($people as $row) : ?>
        <tr>
            <td><?= h((string)$row["display_name"]) ?></td>
            <td><?= (int)$row["files"] ?></td>
            <td><?= h(format_bytes((int)$row["bytes"])) ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
<?php table_end() ?>

<h2>Largest files</h2>
<?php table_start("Largest files", true) ?>
    <thead><tr><th>Version</th><th>Format</th><th>Size</th><th>Uploaded by</th><th>Date</th><th></th></tr></thead>
    <tbody>
    <?php foreach (largest_versions($pid, 10) as $v) : ?>
        <tr>
            <td>v<?= (int)$v["version_number"] ?><?= $v["title"] !== "" ? " " . h((string)$v["title"]) : "" ?></td>
            <td><?= h(strtoupper((string)$v["format"])) ?></td>
            <td><?= h(format_bytes((int)$v["size_bytes"])) ?></td>
            <td><?= h((string)$v["uploader_name"]) ?></td>
            <td><?= h(date("Y-m-d", (int)$v["uploaded_at"])) ?></td>
            <td>
                <?php /*
                   Show 'Delete audio' only to people allowed to (the uploader or the project creator).
                */ ?>
                <?php if (!area_is_locked($pid, "uploads") && can_delete_audio($v, $uid, (int)$project["created_by"])) : ?>
                <a href="version_delete.php?id=<?= (int)$v["id"] ?>">Delete audio</a>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
<?php table_end() ?>
<?php endif; ?>
<?php
page_end();

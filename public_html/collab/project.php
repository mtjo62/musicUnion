<?php declare(strict_types=1);
/**
 * FILE: project.php  --  THE PROJECT'S MAIN PAGE (the hub for one song)
 *
 * PURPOSE
 *   Shows a project: what changed since your last visit, the list of audio versions
 *   (with players), the latest lyrics, and the members. If you are the project's
 *   creator it also has the admin forms: add/remove members, accepted formats, storage
 *   limit, pause/resume, locks, and a link to delete the project. Step 8: versions and
 *   lyrics show an Approved badge, and the creator gets Approve / Withdraw buttons and the
 *   Locks section (they post to approve.php).
 *
 * HOW A REQUEST REACHES THIS FILE
 *   GET project.php?id=N from the project list. The creator's forms POST back here with
 *   a hidden 'action' (add_member, remove_member, pause, resume, set_formats, set_limit).
 *
 * WHAT IT CONNECTS TO
 *   require_project() (projects.php) = the membership gate; versions.php, lyrics.php,
 *   history.php (for 'since your last visit'), helpers. Links onward: version_new.php,
 *   audio.php, version_delete.php, lyrics.php, lyrics_edit.php, history.php, export.php,
 *   storage.php, project_delete.php.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

// Must be logged in, and a member of this project (otherwise 404).
$user = require_login();
$uid = (int)$user["id"];
// POST requests carry the project id in the form; GET requests carry it in the address.
$is_post = ($_SERVER["REQUEST_METHOD"] ?? "") === "POST";
$project = require_project($user, $is_post);
$pid = (int)$project["id"];
// Is the viewer the project's creator? Controls which admin forms appear and which actions are allowed.
$creator = is_creator($project, $user);
$error = "";

// A form was submitted.
if ($is_post) {
    csrf_check();

    $action = post_string("action");

    // notify: ANY member may press "Email an update now". It emails the other members who have news
    // they have not seen (see notify_run in src/notify.php). Handled before the creator-only check below.
    // Members see only counts, never the mail server's error text, so no server details leak.
    if ($action === "notify") {
        if (!email_enabled()) {
            flash_set("Email isn't set up on this site, so nothing was sent.");
        } else {
            $r = notify_run(0, $pid, $uid);

            if ($r["failed"] > 0) {
                flash_set("Some emails could not be sent. Tell the site owner (they can see the details on the Email page).");
            } elseif ($r["sent"] > 0) {
                flash_set("Update emailed to " . $r["sent"] . ($r["sent"] === 1 ? " person." : " people."));
            } elseif ($r["no_recipients"]) {
                // Nobody else has email alerts on, so there is no one to email (they can switch alerts on under Account).
                flash_set("Nothing was sent: nobody else in this project has email alerts turned on. Each person can turn them on under Account.");
            } else {
                flash_set("Nothing was sent: nobody has unseen news to email about (or someone already sent it).");
            }
        }

        redirect("project.php?id=" . $pid);
    }

    // SECURITY: every action below changes the project, so non-creators are refused outright, even if they forge the request.
    // Everything below changes the project, and only its creator may do that
    if (!$creator) {
        http_response_code(403);
        exit("Only the project creator can do that.");
    }

    // STEP 11a: edit_details: the creator fixes the title and/or the note. The old text is kept in the history (project_edits).
    if ($action === "edit_details") {
        $new_title = clean_text(post_string("title"));
        $new_note = clean_text(post_string("note"), true);

        if ($new_title === "" || mb_strlen($new_title, "UTF-8") > PROJECT_TITLE_MAX) {
            flash_set("Enter a title (up to " . PROJECT_TITLE_MAX . " characters). Nothing was changed.");
        } elseif (mb_strlen($new_note, "UTF-8") > PROJECT_NOTE_MAX) {
            flash_set("The note is limited to " . PROJECT_NOTE_MAX . " characters. Nothing was changed.");
        } else {
            flash_set(update_project_details($project, $uid, $new_title, $new_note) === "saved"
                ? "Project details saved. The earlier wording stays in the history."
                : "Nothing changed.");
        }

        redirect("project.php?id=" . $pid);
    }

    // add_member: the chosen person must be on the list of addable accounts (enabled, not already a member). Never trust the id just because it was posted.
    if ($action === "add_member") {
        $raw = post_string("user_id");
        $ok = ctype_digit($raw) && strlen($raw) <= 12;
        $allowed = $ok ? array_column(addable_users($pid), "id") : [];

        if ($ok && in_array((int)$raw, array_map("intval", $allowed), true)) {
            add_member($pid, (int)$raw, $uid);
            flash_set("Member added.");
        } else {
            flash_set("That person can't be added.");
        }

        redirect("project.php?id=" . $pid);
    // remove_member: allowed for anyone except the creator.
    } elseif ($action === "remove_member") {
        $raw = post_string("user_id");

        // The creator can't be removed (that would orphan the project)
        if (ctype_digit($raw) && strlen($raw) <= 12 && (int)$raw !== (int)$project["created_by"]) {
            remove_member($pid, (int)$raw);
            flash_set("Member removed.");
        }

        redirect("project.php?id=" . $pid);
    // pause: optional return date (must be a real YYYY-MM-DD) and note (max 200 characters).
    } elseif ($action === "pause") {
        $until = post_string("paused_until");
        $note = clean_text(post_string("pause_note"));

        if ($until !== "" && !is_valid_date($until)) {
            $error = "Enter the return date as YYYY-MM-DD, or leave it blank.";
        } elseif (mb_strlen($note, "UTF-8") > 200) {
            $error = "The pause note is limited to 200 characters.";
        } else {
            pause_project($pid, $until, $note);
            flash_set("Project paused.");
            redirect("project.php?id=" . $pid);
        }
    // resume: back to active.
    } elseif ($action === "resume") {
        resume_project($pid);
        flash_set("Project resumed.");
        redirect("project.php?id=" . $pid);
    // set_formats: only formats the site allows are kept; at least one must be chosen.
    } elseif ($action === "set_formats") {
        $picked = parse_format_list($_POST["formats"] ?? []);
        $picked = array_values(array_intersect($picked, site_allowed_formats()));

        if ($picked === []) {
            $error = "Choose at least one format.";
        } else {
            set_project_formats($pid, $picked);
            flash_set("This project now accepts " . format_list($picked) . " for new uploads.");
            redirect("project.php?id=" . $pid);
        }
    // STEP 11d: storage limits are changed by the site's owners only (project_limit.php). A forged set_limit gets a plain refusal.
    } elseif ($action === "set_limit") {
        http_response_code(403);
        exit("Only the site owners can change a project's storage limit.");
    }

    // Re-read the project so the page shows current values after a failed form.
    // Re-read after a failed pause so the page shows current values
    $project = require_project($user, true);
}

// GATHER everything the page needs (all database reading happens here, before any HTML is printed).
$flash = flash_take();
$members = project_members($pid);
$addable = $creator ? addable_users($pid) : [];
$versions = list_versions($pid);
$storage_used = storage_used_bytes();
$storage_limit = storage_limit_bytes();
$storage_pct = storage_percent($storage_used, $storage_limit);
$project_used = project_storage_bytes($pid);
$project_limit = project_limit_bytes($project);
$project_pct = $project_limit > 0 ? storage_percent($project_used, $project_limit) : 0;
$lyrics = latest_lyric_revision($pid);
$accepted = project_allowed_formats($project);
// STEP 8: which items are approved right now, and which areas are locked right now (see src/approvals.php).
$approved = approval_map($pid);
$locks = lock_state($pid);
// STEP 10: tasks of this project, and the viewer's own open ones (for the box near the top).
$tasks = task_list($pid);
$my_tasks = my_open_tasks($uid, $pid);
$today = date("Y-m-d");
$uploads_locked = isset($locks["uploads"]);
$lyrics_locked = isset($locks["lyrics"]);

// 'Since your last visit': other people's actions after the time you last opened this project (0 = never opened).
// What changed since this person last opened the project (read before mark_viewed below)
$since = (int)$project["last_viewed_at"];
$news = $since > 0 ? events_since(project_history($project), $since, $uid) : [];

// Now record that you opened it. This is done AFTER reading the previous time, otherwise the 'since' list would always be empty.
// Opening the project clears its "New" marker (done after the page data is read)
mark_viewed($pid, $uid);

// PRINT the page. Banner for paused projects first, then the project's note.
page_start((string)$project["title"], $user);

if ($flash !== "") {
    echo "<p class=\"notice\">" . h($flash) . "</p>\n";
}

show_error($error);

if ($project["status"] === "paused") {
    $text = "This project is paused";

    if ($project["paused_until"] !== null) {
        $text .= " until " . $project["paused_until"];
    }

    if ($project["pause_note"] !== "") {
        $text .= ": " . $project["pause_note"];
    }

    echo "<p class=\"notice\">" . h($text . ".") . " You can still add things; this is just a heads-up.</p>\n";
}

// STEP 12: inactivity notice / locked / final warning, shown to every member. When locked, everyone gets a download button.
$wd_text = winddown_member_notice($project);

if ($wd_text !== "") {
    echo "<p class=\"notice locked\">" . h($wd_text) . "</p>\n";

    if (winddown_member_download_ok($project)) {
        echo "<form method=\"post\" action=\"project_archive.php\">" . csrf_field() . "<input type=\"hidden\" name=\"id\" value=\"" . $pid . "\">"
            . "<button type=\"submit\">Download project archive (zip)</button></form>\n";
    }
}

if ($project["note"] !== "") {
    echo "<p>" . nl2br(h((string)$project["note"]), false) . "</p>\n";
}

// STEP 8: a clear banner whenever something is locked, so nobody wonders why a button is missing.
foreach (array_keys($locks) as $locked_area) {
    echo "<p class=\"notice locked\">" . h(lock_message($pid, (string)$locked_area))
        . ($creator ? " <a href=\"#locks\">Go to the Locks section to unlock it.</a>" : "") . "</p>\n";
}
?>
<?php /* STEP 11f: two columns on wide screens. Left: news, versions, lyrics. Right: tasks, members, controls. One column on narrow screens. */ ?>
<div class="cols"><div class="col-main">
<?php /*
   First visit message, or the 'Since your last visit' box (at most 20 lines).
*/ ?>
<?php notify_box($project, $uid); ?>
<?php if ($since === 0) : ?>
<p class="notice">This is your first visit to this project. <a href="history.php?id=<?= $pid ?>">Project history</a> tells its story so far.</p>
<?php elseif ($news !== []) : ?>
<div class="notice news">
    <strong>Since your last visit (<?= h(date("Y-m-d H:i", $since)) ?>)</strong>
    <ul>
        <?php foreach (array_slice($news, -20) as $e) : ?>
        <li><?= h(event_summary($e)) ?> <span class="hint"><?= h(date("Y-m-d H:i", $e["time"])) ?></span></li>
        <?php endforeach; ?>
    </ul>
    <?php if (count($news) > 20) : ?><span class="hint"><?= count($news) - 20 ?> earlier, see <a href="history.php?id=<?= $pid ?>">Project history</a>.</span><?php endif; ?>
</div>
<?php endif; ?>
<?php /*
   STEP 10: the viewer's own open tasks in this project, with a Done button each.
*/ ?>
<?php if ($my_tasks !== []) : ?>
<div class="notice tasks">
    <strong>Your open tasks in this project</strong>
    <ul>
        <?php foreach ($my_tasks as $t) : ?>
        <li><?= h((string)$t["title"]) ?>
            <?php if ($t["due_date"] !== null) : ?><span class="badge<?= (string)$t["due_date"] < $today ? " overdue" : " muted" ?>"><?= (string)$t["due_date"] < $today ? "Overdue " : "Due " ?><?= h((string)$t["due_date"]) ?></span><?php endif; ?>
            <span class="hint">from <?= (int)$t["created_by"] === $uid ? "you" : h((string)$t["creator_name"]) ?></span>
            <?= task_button($pid, (int)$t["id"], "done", "Done", "project") ?>
            <?php if ($t["note"] !== "") : ?><br><span class="hint"><?= nl2br(h((string)$t["note"]), false) ?></span><?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>
<?php /*
   Creator and date.
*/ ?>
<p class="hint">Created <?= h(date("Y-m-d", (int)$project["created_at"])) ?> by <?= h((string)$project["creator_name"]) ?>.</p>

<?php /*
   VERSIONS: buttons, then storage line (turns red-ish 'warn' at 80% full).
*/ ?>
<h2>Versions</h2>
<p class="hint">New uploads accepted here: <?= h(format_list($accepted)) ?>.</p>
<p>
    <?php if (!$uploads_locked) : ?>
    <a class="button" href="version_new.php?id=<?= $pid ?>">Add a version</a>
    <?php else : ?>
    <span class="hint">Uploads are locked.</span>
    <?php endif; ?>
    <?php if ($versions !== []) : ?>
    <a class="button" href="export.php?id=<?= $pid ?>">Export list (CSV)</a>
    <?php endif; ?>
    <a class="button" href="history.php?id=<?= $pid ?>">Project history</a>
</p>
<?php /*
   STEP 11c: the storage details are for the project's manager only. Members who hit a full project still get the plain
   "uploads are blocked" message when they try to upload. The manager also gets the 75% / 95% / "very big" banner (src/storage_alerts.php).
*/ ?>
<?php if ($creator) : ?>
<?php $alert = storage_alert($project, $project_used); ?>
<?php if ($alert !== null) { storage_alert_box($alert["level"] === "size" ? "This project is getting big." : "Storage is filling up.", storage_alert_text($alert), "<a href=\"storage.php?id=" . $pid . "\">Storage details</a>"); } ?>
<p class="storage<?= max($project_pct, $storage_pct) >= 80 ? " warn" : "" ?>">
    <?php if ($project_limit > 0) : ?>
    This project: <?= h(format_bytes($project_used)) ?> of <?= h(format_bytes($project_limit)) ?> (<?= $project_pct ?>%).
    <?php else : ?>
    This project: <?= h(format_bytes($project_used)) ?>.
    <?php endif; ?>
    Site: <?= h(format_bytes($storage_used)) ?> of <?= h(format_bytes($storage_limit)) ?> (<?= $storage_pct ?>%).
    <?= max($project_pct, $storage_pct) >= 80 ? "Getting full: consider removing audio you no longer need. " : "" ?>
    <a href="storage.php?id=<?= $pid ?>">Storage details</a>
</p>
<?php endif; ?>

<?php if ($versions === []) : ?>
<p class="hint">No versions yet. Add the first one.</p>
<?php endif; ?>

<?php /*
   One block per version, newest first. On wide screens the list scrolls inside its own box (keyboard-focusable and
   labelled, so it can be scrolled without a mouse), so many versions don't make the whole page very long.
*/ ?>
<?php
// STEP 11f: the newest VERSIONS_SHOWN versions are shown in full; older ones sit inside a "Older versions (N)" control that
// opens when tapped (no JavaScript), which keeps the page short on a phone. $older_numbers lets a "made from vN" link
// point at that control when vN is tucked away.
const VERSIONS_SHOWN = 3;
$older_numbers = [];

foreach (array_slice($versions, VERSIONS_SHOWN) as $ov) {
    $older_numbers[(int)$ov["version_number"]] = true;
}
?>
<?php if ($versions !== []) : ?><div class="versions-scroll" role="region" aria-label="Versions, newest first" tabindex="0"><?php endif; ?>
<?php foreach ($versions as $vi => $v) : ?>
<?php if ($vi === VERSIONS_SHOWN) : ?>
<details class="older" id="older-versions">
    <summary>Older versions (<?= count($versions) - VERSIONS_SHOWN ?>)</summary>
<?php endif; ?>
<article class="version" id="v<?= (int)$v["version_number"] ?>">
    <?php /*
       Heading: version number, title, stage badge, and a New badge if someone else added it since your last visit.
    */ ?>
    <h3>v<?= (int)$v["version_number"] ?><?= $v["title"] !== "" ? " &middot; " . h((string)$v["title"]) : "" ?> <span class="badge muted"><?= h((string)$v["stage"]) ?></span><?= isset($approved["version:" . (int)$v["version_number"]]) ? " <span class=\"badge approved\">Approved</span>" : "" ?><?= $since > 0 && (int)$v["uploaded_at"] > $since && (int)$v["uploaded_by"] !== $uid ? " <span class=\"badge\">New</span>" : "" ?></h3>
    <?php /*
       Facts line: who, when, format, size, tempo/key, and a link to the version it was made from.
    */ ?>
    <div class="hint">
        <?= h((string)$v["uploader_name"]) ?> &middot; <?= h(date("Y-m-d H:i", (int)$v["uploaded_at"])) ?>
        &middot; <?= h(strtoupper((string)$v["format"])) ?>, <?= h(format_bytes((int)$v["size_bytes"])) ?>
        <?= $v["tempo_key"] !== "" ? " &middot; " . h((string)$v["tempo_key"]) : "" ?>
        <?= $v["source_version_number"] !== null ? " &middot; made from <a href=\"#" . (isset($older_numbers[(int)$v["source_version_number"]]) ? "older-versions" : "v" . (int)$v["source_version_number"]) . "\">v" . (int)$v["source_version_number"] . "</a>" : "" ?>
    </div>
    <?php /*
       AI provenance: shows the tool, note and prompt only if the uploader said AI was used.
    */ ?>
    <?php if ((int)$v["ai_used"] === 1) : ?>
    <p><span class="badge">AI</span>
        <?= $v["ai_tool"] !== "" ? "<strong>" . h((string)$v["ai_tool"]) . "</strong>" . ($v["ai_note"] !== "" ? ": " : "") : "" ?><?= h((string)$v["ai_note"]) ?>
        <?= $v["ai_prompt"] !== "" ? "<br><span class=\"hint\">Prompt/settings: " . h((string)$v["ai_prompt"]) . "</span>" : "" ?></p>
    <?php endif; ?>
    <?php if ($v["note"] !== "") : ?>
    <p><?= nl2br(h((string)$v["note"]), false) ?></p>
    <?php endif; ?>
    <?php /*
       If the audio still exists: player + download (+ delete link for those allowed). Otherwise: a note saying who removed it and when.
    */ ?>
    <?php /* STEP 13: the file is gone from the server although nobody removed it in the app: say so, and let the uploader or creator put the original back. */ ?>
    <?php if (audio_file_missing($v)) : ?>
    <p class="notice locked">The audio file for this version is missing from the server. Nobody removed it in the app.
        <?php if ((int)$v["uploaded_by"] === $uid || (int)$project["created_by"] === $uid) : ?>
        If you still have the original, <a href="version_reattach.php?id=<?= (int)$v["id"] ?>">put it back here</a>.
        <?php else : ?>
        The uploader or the project creator can put the original back.
        <?php endif; ?></p>
    <?php elseif ($v["audio_removed_at"] === null) : ?>
    <audio controls preload="none" src="audio.php?id=<?= (int)$v["id"] ?>">Your browser can't play this; use the download link.</audio>
    <p>
        <a href="audio.php?id=<?= (int)$v["id"] ?>&amp;dl=1">Download</a>
        <?php if (!$uploads_locked && can_delete_audio($v, $uid, (int)$project["created_by"])) : ?>
        &middot; <a href="version_delete.php?id=<?= (int)$v["id"] ?>">Delete audio</a>
        <?php endif; ?>
    </p>
    <?php else : ?>
    <p class="hint">Audio removed on <?= h(date("Y-m-d", (int)$v["audio_removed_at"])) ?><?= $v["removed_by_name"] !== null ? " by " . h((string)$v["removed_by_name"]) : "" ?>.</p>
    <?php endif; ?>
    <?php /*
       STEP 8: who approved this version (everyone sees this); the creator also gets the Approve / Withdraw form.
       A version whose audio was deleted can't be newly approved, but an existing approval can still be withdrawn.
    */ ?>
    <?php $ap = $approved["version:" . (int)$v["version_number"]] ?? null; ?>
    <?php if ($ap !== null) : ?>
    <p class="hint"><?= approval_line($ap) ?></p>
    <?php endif; ?>
    <?php if ($creator && ($ap !== null || $v["audio_removed_at"] === null)) : ?>
    <p><?= approval_form($pid, "version", (int)$v["version_number"], $ap, "project", $locks["uploads"] ?? null) ?></p>
    <?php endif; ?>
</article>
<?php endforeach; ?>
<?php if (count($versions) > VERSIONS_SHOWN) : ?></details><?php endif; ?>
<?php if ($versions !== []) : ?></div><?php endif; ?>

<?php /*
   LYRICS: a short excerpt (first 8 lines) of the latest revision, plus links.
*/ ?>
<h2>Lyrics</h2>
<?php if ($lyrics === null) : ?>
<p class="hint">No lyrics yet.</p>
<?php if (!$lyrics_locked) : ?>
<p><a class="button" href="lyrics_edit.php?id=<?= $pid ?>">Write the lyrics</a></p>
<?php endif; ?>
<?php else : ?>
<?php
// STEP 8: the newest revision that is approved right now (0 = none), so a newer, unapproved revision can say so.
$approved_rev = 0;

foreach ($approved as $key => $row) {
    if ($row["item_type"] === "lyrics") {
        $approved_rev = max($approved_rev, (int)$row["item_number"]);
    }
}
?>
<p class="hint">Revision <?= (int)$lyrics["revision_number"] ?><?= $approved_rev === (int)$lyrics["revision_number"] ? " <span class=\"badge approved\">Approved</span>" : "" ?> by <?= h((string)$lyrics["author_name"]) ?> on <?= h(date("Y-m-d H:i", (int)$lyrics["created_at"])) ?><?= $since > 0 && (int)$lyrics["created_at"] > $since && (int)$lyrics["created_by"] !== $uid ? " <span class=\"badge\">New</span>" : "" ?></p>
<div class="lyrics excerpt"><?= h(implode("\n", array_slice(explode("\n", (string)$lyrics["body"]), 0, 8))) ?></div>
<?php if ($approved_rev > 0 && $approved_rev !== (int)$lyrics["revision_number"]) : ?>
<p class="hint">Approved: revision <?= $approved_rev ?>. Newer revisions have not been approved.</p>
<?php endif; ?>
<p>
    <a class="button" href="lyrics.php?id=<?= $pid ?>">Open lyrics and history</a>
    <?php if (!$lyrics_locked) : ?>
    <a class="button" href="lyrics_edit.php?id=<?= $pid ?>">Edit</a>
    <?php endif; ?>
</p>
<?php endif; ?>

<?php /*
   MEMBERS: names with a mailto: link to their email; creator gets a Remove button next to others.
*/ ?>
</div><aside class="col-side">
<?php /*
   STEP 10: all tasks of the project: open first, then done. Buttons follow the rules in set_task_state() (the server checks them too).
*/ ?>
<h2 id="tasks">Tasks</h2>
<?php if ($tasks === []) : ?>
<p class="hint">No tasks yet. Use <strong>Assign task</strong> next to a member's name below.</p>
<?php else : ?>
<ul class="projects">
    <?php foreach (array_merge(array_filter($tasks, static fn($t) => (int)$t["done"] === 0), array_filter($tasks, static fn($t) => (int)$t["done"] === 1)) as $t) : ?>
    <?php $may = $uid === (int)$t["assigned_to"] || $uid === (int)$t["created_by"] || $creator; ?>
    <li>
        <?php if ((int)$t["done"] === 1) : ?><span class="badge approved">Done</span> <s><?= h((string)$t["title"]) ?></s>
        <?php else : ?><?= h((string)$t["title"]) ?><?php endif; ?>
        <span class="hint">for <?= (int)$t["assigned_to"] === $uid ? "you" : h((string)$t["assignee_name"]) ?>,
            from <?= (int)$t["created_by"] === $uid ? "you" : h((string)$t["creator_name"]) ?>, <?= h(date("Y-m-d", (int)$t["created_at"])) ?></span>
        <?php if ($t["due_date"] !== null && (int)$t["done"] === 0) : ?><span class="badge<?= (string)$t["due_date"] < $today ? " overdue" : " muted" ?>"><?= (string)$t["due_date"] < $today ? "Overdue " : "Due " ?><?= h((string)$t["due_date"]) ?></span><?php endif; ?>
        <?php if ((int)$t["done"] === 1) : ?><span class="hint">done by <?= h((string)$t["done_by_name"]) ?> on <?= h(date("Y-m-d", (int)$t["done_at"])) ?></span><?php endif; ?>
        <?php if ($may) : ?><?= task_button($pid, (int)$t["id"], (int)$t["done"] === 1 ? "reopen" : "done", (int)$t["done"] === 1 ? "Reopen" : "Done", "project") ?><?php endif; ?>
        <?php if ($t["note"] !== "") : ?><br><span class="hint"><?= nl2br(h((string)$t["note"]), false) ?></span><?php endif; ?>
    </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>

<h2>Members</h2>
<ul class="projects">
    <?php foreach ($members as $m) : ?>
    <li>
        <?= h((string)$m["display_name"]) ?>
        <span class="hint">(<a href="<?= h("mailto:" . rawurlencode((string)$m["email"])) ?>"><?= h((string)$m["email"]) ?></a>)</span>
        <?php if ((int)$m["id"] === (int)$project["created_by"]) : ?><span class="badge muted">Creator</span><?php endif; ?>
        <?php /*
           STEP 10: "Assign task". A <details> box opens the form without any JavaScript. Any member can use it, for anyone in the project.
        */ ?>
        <details class="assign">
            <summary>Assign task</summary>
            <form method="post" action="task.php" class="taskform">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="assign">
                <input type="hidden" name="id" value="<?= $pid ?>">
                <input type="hidden" name="assignee" value="<?= (int)$m["id"] ?>">
                <label>Task for <?= h((string)$m["display_name"]) ?>
                    <input type="text" name="title" maxlength="<?= TASK_TITLE_MAX ?>" required placeholder="What needs doing?">
                </label>
                <label>Note (optional)
                    <textarea name="note" rows="2" maxlength="<?= TASK_NOTE_MAX ?>"></textarea>
                </label>
                <label>Due date (optional)
                    <input type="date" name="due">
                </label>
                <button type="submit">Give task</button>
            </form>
        </details>
        <?php if ($creator && (int)$m["id"] !== (int)$project["created_by"]) : ?>
        <form method="post" action="project.php" class="inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="remove_member">
            <input type="hidden" name="id" value="<?= $pid ?>">
            <input type="hidden" name="user_id" value="<?= (int)$m["id"] ?>">
            <button type="submit">Remove</button>
        </form>
        <?php endif; ?>
    </li>
    <?php endforeach; ?>
</ul>

<?php /*
   ADMIN FORMS (creator only): add a member, accepted formats, storage limit, pause/resume, delete.
*/ ?>
<?php if ($creator) : ?>
    <?php /*
       STEP 11a: edit the title and note. The old wording is kept in the History, so fixing a typo never loses the record.
    */ ?>
    <h2>Project details</h2>
    <form method="post" action="project.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="edit_details">
        <input type="hidden" name="id" value="<?= $pid ?>">
        <label>Title
            <input type="text" name="title" value="<?= h((string)$project["title"]) ?>" maxlength="<?= PROJECT_TITLE_MAX ?>" required>
        </label>
        <label>Note (optional)
            <textarea name="note" rows="4" maxlength="<?= PROJECT_NOTE_MAX ?>"><?= h((string)$project["note"]) ?></textarea>
        </label>
        <button type="submit">Save details</button>
    </form>
    <p class="hint">The earlier title and note stay in the project history.</p>

    <?php if ($addable !== []) : ?>
    <form method="post" action="project.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_member">
        <input type="hidden" name="id" value="<?= $pid ?>">
        <label>Add someone
            <select name="user_id" required>
                <option value="">Choose a person</option>
                <?php foreach ($addable as $a) : ?>
                <option value="<?= (int)$a["id"] ?>"><?= h((string)$a["display_name"]) ?> (<?= h((string)$a["email"]) ?>)</option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit">Add to project</button>
    </form>
    <?php else : ?>
    <p class="hint">Everyone with an account is already in this project. Invite someone new from the Invites page (owner only).</p>
    <?php endif; ?>

    <h2>Accepted formats</h2>
    <p class="hint">Which file types people can upload to this project from now on. Files already uploaded are not affected.<?= site_allowed_formats() !== supported_formats() ? " This server does not accept " . h(format_list(array_values(array_diff(supported_formats(), site_allowed_formats())))) . " at all." : "" ?></p>
    <form method="post" action="project.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="set_formats">
        <input type="hidden" name="id" value="<?= $pid ?>">
        <?php foreach (site_allowed_formats() as $f) : ?>
        <label class="check">
            <input type="checkbox" name="formats[]" value="<?= h($f) ?>"<?= in_array($f, $accepted, true) ? " checked" : "" ?>> <?= h(strtoupper($f)) ?>
        </label>
        <?php endforeach; ?>
        <button type="submit">Save formats</button>
    </form>

    <?php /*
       STEP 11d: the limit is changed by the site's owners only. The manager sees it and can ask for more space.
    */ ?>
    <h2>Storage limit</h2>
    <?php $lim_mb = $project["storage_limit_mb"] !== null ? (int)$project["storage_limit_mb"] : null; ?>
    <?php if ($user["role"] === "owner") : ?>
    <p class="hint">Caps how much audio this project can hold, so it can't fill the whole site. Leave blank for no limit of its own. Nothing is deleted automatically.</p>
    <form method="post" action="project_limit.php">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $pid ?>">
        <input type="hidden" name="back" value="project">
        <label>Limit in MB
            <input type="text" name="storage_limit_mb" value="<?= $lim_mb !== null ? $lim_mb : "" ?>" inputmode="numeric" maxlength="7" placeholder="e.g. 2000">
        </label>
        <button type="submit">Save limit</button>
    </form>
    <?php else : ?>
    <p>This project's storage limit is <strong><?= $lim_mb !== null ? h(format_bytes($lim_mb * 1048576)) : "none (it has no limit of its own)" ?></strong>. Only the site owners can change it.
        If you need more space, ask them below. Downloading and deleting old audio you no longer need also frees space.</p>
    <?php $open_req = open_storage_request($pid); ?>
    <?php if ($open_req !== null) : ?>
    <p class="notice">Your request for more space was sent <?= h(date("Y-m-d", (int)$open_req["created_at"])) ?>. The owners can see it; nothing changes until one of them changes the limit.</p>
    <?php else : ?>
    <form method="post" action="space_request.php?id=<?= $pid ?>">
        <?= csrf_field() ?>
        <label>Why you need more space (optional, up to <?= STORAGE_REQUEST_MESSAGE_MAX ?> characters)
            <input type="text" name="message" maxlength="<?= STORAGE_REQUEST_MESSAGE_MAX ?>" placeholder="e.g. stems for the album">
        </label>
        <button type="submit">Ask the owners for more space</button>
    </form>
    <?php endif; ?>
    <?php endif; ?>

    <?php /*
       STEP 8: locks. Reversible any time by the creator; each lock and unlock shows in the History.
    */ ?>
    <h2 id="locks">Locks</h2>
    <p class="hint">Lock the lyrics to stop new revisions, or lock uploads to stop new versions (and deleting audio, so approved files stay put). Nothing is deleted, and you can unlock at any time. Members are told in the usual update.</p>
    <?php lock_controls($pid, $locks); ?>

    <h2>Pause</h2>
    <?php if ($project["status"] === "paused") : ?>
    <form method="post" action="project.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="resume">
        <input type="hidden" name="id" value="<?= $pid ?>">
        <button type="submit">Resume project</button>
    </form>
    <?php else : ?>
    <p class="hint">Pausing shows a banner to everyone. It doesn't block anything.</p>
    <form method="post" action="project.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="pause">
        <input type="hidden" name="id" value="<?= $pid ?>">
        <label>Back on (optional, YYYY-MM-DD)
            <input type="text" name="paused_until" value="" placeholder="2026-12-01" maxlength="10">
        </label>
        <label>Note (optional)
            <input type="text" name="pause_note" value="" maxlength="200">
        </label>
        <button type="submit">Pause project</button>
    </form>
    <?php endif; ?>

    <h2>Delete project</h2>
    <p class="hint">Removes the whole project for good: audio, versions, lyrics and history. You will be asked to confirm.</p>
    <p><a href="project_delete.php?id=<?= $pid ?>">Delete this project&hellip;</a></p>
<?php endif; ?>
</aside></div>
<?php
page_end();

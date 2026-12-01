<?php declare(strict_types=1);
/**
 * FILE: history.php  --  THE PROJECT HISTORY (PROVENANCE) PAGE
 *
 * PURPOSE
 *   One printable timeline of how the song came to be: who started the project, who joined,
 *   every audio version (with stage, size, AI use, prompt, 'made from', SHA-256 fingerprint),
 *   removed audio, and every lyric revision (with AI help). A summary box at the top counts
 *   versions, AI-assisted versions and the tools named. 'Print / Save as PDF' in the browser
 *   makes a keepable copy. The data is entered by people, so the page says plainly that the
 *   app can't verify it.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   'Project history' on project.php (and links in the delete confirmation page).
 *
 * WHAT IT CONNECTS TO
 *   project_history(), history_summary() (src/history.php), require_project() (members only).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

// Logged in, and a member of this project.
$user = require_login();
$project = require_project($user);
$pid = (int)$project["id"];

// Build the timeline from the project's existing records, then tally the summary numbers.
$events = project_history($project);
$sum = history_summary($events);

// Small helper that turns ['Suno v4.5' => 2, ...] into 'Suno v4.5 (2), ...' (each name escaped).
/**
 * "Suno v4.5 (2), Claude (1)"
 *
 * @param array<string, int> $tools
 */
$tool_list = static function (array $tools): string {
    $parts = [];

    foreach ($tools as $name => $count) {
        $parts[] = h((string)$name) . " (" . (int)$count . ")";
    }

    return implode(", ", $parts);
};

// Print the page top. 'noprint' parts are hidden when the page is printed (see style.css).
page_start("History: " . (string)$project["title"], $user);
// Reminder: someone in this project may not have been told about recent changes (see notify_box in src/layout.php).
notify_box($project, (int)$user["id"]);
echo "<p class=\"noprint\"><a href=\"project.php?id=" . $pid . "\">&larr; " . h((string)$project["title"]) . "</a></p>\n";
?>
<?php /*
   Notes about time zone and how to save a copy.
*/ ?>
<p class="hint">Built from this project's records, oldest first, in the site's time zone (<?= h(date_default_timezone_get()) ?>).
    Printed <?= h(date("Y-m-d H:i")) ?>.
    <span class="noprint">To keep a copy, use your browser's Print and choose Save as PDF.</span></p>

<?php /*
   SUMMARY box.
*/ ?>
<h2>Summary</h2>
<ul class="summary">
    <li><?= $sum["versions"] ?> version<?= $sum["versions"] === 1 ? "" : "s" ?>,
        <?= $sum["derived"] ?> recorded as made from an earlier version.</li>
    <li>AI used on <?= $sum["ai_versions"] ?> of <?= $sum["versions"] ?> version<?= $sum["versions"] === 1 ? "" : "s" ?><?= $sum["tools"] !== [] ? ": " . $tool_list($sum["tools"]) : "" ?>.</li>
    <li><?= $sum["lyric_revisions"] ?> lyric revision<?= $sum["lyric_revisions"] === 1 ? "" : "s" ?>,
        AI helped with <?= $sum["ai_lyrics"] ?><?= $sum["lyric_tools"] !== [] ? ": " . $tool_list($sum["lyric_tools"]) : "" ?>.</li>
    <?php /*
       STEP 8: only shown once an approval or a lock has been used, so older projects look the same as before.
    */ ?>
    <?php if ($sum["approvals"] > 0) : ?>
    <li><?= $sum["approved_now"] ?> item<?= $sum["approved_now"] === 1 ? " is" : "s are" ?> approved now (<?= $sum["approvals"] ?> approval<?= $sum["approvals"] === 1 ? "" : "s" ?> recorded in all).</li>
    <?php endif; ?>
    <?php if ($sum["locked_now"] !== []) : ?>
    <li>Locked now: <?= h(implode(" and ", array_map(static fn(string $a): string => $a === "lyrics" ? "the lyrics" : "uploads", $sum["locked_now"]))) ?>.</li>
    <?php endif; ?>
</ul>
<p class="hint">These are what people entered when they uploaded or saved. The app can't check them, and anything left blank is shown as not recorded.</p>

<?php /*
   TIMELINE: one list item per event, oldest first.
*/ ?>
<h2>Timeline</h2>
<ol class="history">
<?php foreach ($events as $e) : ?>
    <li>
        <time datetime="<?= h(date("c", $e["time"])) ?>"><?= h(date("Y-m-d H:i", $e["time"])) ?></time>
        <strong><?= h($e["who"]) ?></strong>
        <?php /*
           Each kind of event reads differently. First the simple ones...
        */ ?>
        <?php if ($e["kind"] === "project") : ?>
        started the project.
        <?php elseif ($e["kind"] === "member") : ?>
        joined the project.
        <?php elseif ($e["kind"] === "reattach") : ?>
        put the original audio for v<?= (int)$e["data"]["version_number"] ?> back. It had gone missing from the server.
        <?php if ((int)$e["data"]["verified"] === 1) : ?>The file matched the SHA-256 recorded at upload:
        <?php else : ?>No fingerprint was recorded for this older version, so only the size and file name were checked. SHA-256 of the file put back:
        <?php endif; ?>
        <code><?= h((string)$e["data"]["sha256"]) ?></code>
        <?php elseif ($e["kind"] === "audio_removed") : ?>
        removed the audio for v<?= (int)$e["data"]["version_number"] ?>. The record stays.
        <?php /*
           STEP 8: approvals, withdrawals, locks and unlocks. The fingerprint is the SHA-256 of the approved file (or of the lyric text) at that moment.
        */ ?>
        <?php elseif ($e["kind"] === "approval") : $d = $e["data"]; ?>
        <?= $d["action"] === "approve" ? "<span class=\"badge approved\">Approved</span> approved" : "withdrew the approval of" ?>
        <strong><?= $d["item_type"] === "version" ? "v" . (int)$d["item_number"] : "lyrics revision " . (int)$d["item_number"] ?></strong>.
        <?= $d["note"] !== "" ? "<span class=\"detail\">Note: " . h((string)$d["note"]) . "</span>" : "" ?>
        <?= $d["fingerprint"] !== "" ? "<span class=\"detail\">SHA-256 of what was " . ($d["action"] === "approve" ? "approved" : "approved earlier") . ": <code>" . h((string)$d["fingerprint"]) . "</code></span>" : "" ?>
        <?php elseif ($e["kind"] === "lock") : $d = $e["data"]; ?>
        <?= $d["action"] === "lock" ? "locked" : "unlocked" ?> <?= $d["area"] === "lyrics" ? "the lyrics" : "uploads" ?>.
        <?= $d["note"] !== "" ? "<span class=\"detail\">Note: " . h((string)$d["note"]) . "</span>" : "" ?>
        <?php /*
           STEP 10: tasks given, and tasks marked done or reopened.
        */ ?>
        <?php elseif ($e["kind"] === "winddown") : $d = $e["data"]; ?>
        <?= $d["stage"] === "notice" ? "sent an inactivity notice for the project" : ($d["stage"] === "locked" ? "locked the project after it was inactive" : "sent a final notice that the project may be deleted") ?><?= $d["emailed"] > 0 ? " (emailed to " . (int)$d["emailed"] . " member" . ((int)$d["emailed"] === 1 ? "" : "s") . ")" : "" ?>.
        <?php elseif ($e["kind"] === "task") : $d = $e["data"]; ?>
        gave <?= (int)$d["assigned_to"] === (int)$e["uid"] ? "themselves" : h((string)$d["assignee_name"]) ?> a task: <strong><?= h((string)$d["title"]) ?></strong>.
        <?= $d["due_date"] !== "" ? "<span class=\"detail\">Due: " . h((string)$d["due_date"]) . "</span>" : "" ?>
        <?= $d["note"] !== "" ? "<span class=\"detail\">Note: " . h((string)$d["note"]) . "</span>" : "" ?>
        <?php /*
           STEP 11a: edits to the project's title or note (the old wording is kept here).
        */ ?>
        <?php elseif ($e["kind"] === "edit") : $d = $e["data"]; ?>
        <?= h(substr(event_summary($e), strlen((string)$e["who"]) + 1)) ?>.
        <?= $d["old_note"] !== $d["new_note"] ? "<span class=\"detail\">Note was: " . ($d["old_note"] !== "" ? h((string)$d["old_note"]) : "(empty)") . "</span><span class=\"detail\">Note now: " . ($d["new_note"] !== "" ? h((string)$d["new_note"]) : "(empty)") . "</span>" : "" ?>
        <?php elseif ($e["kind"] === "task_event") : $d = $e["data"]; ?>
        <?= $d["action"] === "done" ? "marked a task done" : "reopened a task" ?>: <strong><?= h((string)$d["title"]) ?></strong> (for <?= h((string)$d["assignee_name"]) ?>).
        <?php /*
           ...lyric revisions (note + AI help)...
        */ ?>
        <?php elseif ($e["kind"] === "lyrics") : ?>
        saved lyrics revision <?= (int)$e["data"]["revision_number"] ?>.
        <?= $e["data"]["summary"] !== "" ? "<span class=\"detail\">Note: " . h((string)$e["data"]["summary"]) . "</span>" : "" ?>
        <?= (int)$e["data"]["ai_assisted"] === 1 ? "<span class=\"detail\"><span class=\"badge\">AI</span> helped with this revision" . ($e["data"]["ai_tool"] !== "" ? ": " . h((string)$e["data"]["ai_tool"]) : " (tool not recorded)") . "</span>" : "" ?>
        <?php /*
           ...and finally an uploaded version: details, AI info (or 'No AI recorded'), note, original file name and the SHA-256 fingerprint.
        */ ?>
        <?php else : $v = $e["data"]; ?>
        added <strong>v<?= (int)$v["version_number"] ?></strong><?= $v["title"] !== "" ? " &ldquo;" . h((string)$v["title"]) . "&rdquo;" : "" ?>
        (<?= h((string)$v["stage"]) ?>, <?= h(strtoupper((string)$v["format"])) ?>, <?= h(format_bytes((int)$v["size_bytes"])) ?>).
        <?= $v["source_version_number"] !== null ? "<span class=\"detail\">Made from v" . (int)$v["source_version_number"] . "</span>" : "" ?>
        <?= $v["tempo_key"] !== "" ? "<span class=\"detail\">Tempo/key: " . h((string)$v["tempo_key"]) . "</span>" : "" ?>
        <?php if ((int)$v["ai_used"] === 1) : ?>
        <span class="detail"><span class="badge">AI</span>
            <?= $v["ai_tool"] !== "" ? h((string)$v["ai_tool"]) : "tool not recorded" ?><?= $v["ai_note"] !== "" ? " &mdash; " . h((string)$v["ai_note"]) : "" ?></span>
        <?= $v["ai_prompt"] !== "" ? "<span class=\"detail\">Prompt/settings: " . h((string)$v["ai_prompt"]) . "</span>" : "" ?>
        <?php else : ?>
        <span class="detail">No AI recorded for this version.</span>
        <?php endif; ?>
        <?= $v["note"] !== "" ? "<span class=\"detail\">Note: " . nl2br(h((string)$v["note"]), false) . "</span>" : "" ?>
        <?= $v["original_name"] !== "" ? "<span class=\"detail\">Original file: " . h((string)$v["original_name"]) . "</span>" : "" ?>
        <?= $v["sha256"] !== "" ? "<span class=\"detail\">SHA-256: <code>" . h((string)$v["sha256"]) . "</code></span>" : "" ?>
        <?php endif; ?>
    </li>
<?php endforeach; ?>
</ol>
<?php /*
   What the fingerprint means.
*/ ?>
<p class="hint">The SHA-256 is a fingerprint of the exact file uploaded. If someone later has a file with the same fingerprint, it is the same file. Versions uploaded before fingerprints existed show none.</p>
<?php
page_end();

<?php declare(strict_types=1);
/**
 * FILE: lyrics.php  --  VIEW LYRICS AND THEIR REVISION HISTORY
 *
 * PURPOSE
 *   Shows the latest lyrics (or an older revision with ?rev=N), who saved it and when, the AI
 *   note if any, and a table of every revision with links to view and compare. Also offers
 *   'compare any two', and a Print button (print.js) that prints just the title and lyrics. This page only READS; saving happens in lyrics_edit.php.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   'Open lyrics and history' on project.php; redirect after a lyrics save.
 *
 * WHAT IT CONNECTS TO
 *   latest_lyric_revision(), list_lyric_revisions(), get_lyric_revision() (lyrics.php in src/),
 *   require_project() (members only).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

// Logged in, and a member of the project in the address.
$user = require_login();
$project = require_project($user);
$pid = (int)$project["id"];

// Newest revision, the list of all revisions, and which one to display (default: the newest).
$latest = latest_lyric_revision($pid);
$revisions = list_lyric_revisions($pid);
$shown = $latest;

// ?rev=N picks an older revision. Bad or unknown numbers give a 404.
// ?rev=N shows an older revision
$raw = get_string("rev");

if ($raw !== "") {
    $shown = ctype_digit($raw) && strlen($raw) <= 9 ? get_lyric_revision($pid, (int)$raw) : null;

    if ($shown === null) {
        http_response_code(404);
        exit("Not found.");
    }
}

$flash = flash_take();
// STEP 8: approvals and locks for this project (see src/approvals.php). Only the creator sees the Approve / Withdraw form.
$approved = approval_map($pid);
$locks = lock_state($pid);
$lyrics_locked = isset($locks["lyrics"]);
$creator = is_creator($project, $user);

page_start("Lyrics", $user);
echo "<p class=\"noprint\"><a href=\"project.php?id=" . $pid . "\">&larr; " . h((string)$project["title"]) . "</a></p>\n";

if ($flash !== "") {
    echo "<p class=\"notice\">" . h($flash) . "</p>\n";
}

// After a save: offer to email the other members (only shows when email is set up and someone has unseen news).
notify_box($project, (int)$user["id"]);

// STEP 8: tell everyone plainly when the lyrics are locked (the buttons below disappear too).
if ($lyrics_locked) {
    echo "<p class=\"notice locked noprint\">" . h(lock_message($pid, "lyrics"))
        . ($creator ? " <a href=\"project.php?id=" . $pid . "#locks\">Go to the Locks section to unlock it.</a>" : "") . "</p>\n";
}

// No lyrics at all yet: invite the first draft and stop.
if ($latest === null || $shown === null) {
    ?>
<p class="hint">No lyrics yet. Anyone in this project can write the first draft, and every save is kept as a numbered revision.</p>
<?php if (!$lyrics_locked) : ?>
<p><a class="button" href="lyrics_edit.php?id=<?= $pid ?>">Write the lyrics</a></p>
<?php endif; ?>
    <?php
    page_end();
    exit;
}

// Is the revision on screen the latest? That decides between 'Edit' and 'Restore this wording'.
$is_latest = (int)$shown["revision_number"] === (int)$latest["revision_number"];
?>
<?php /*
   Heading with author, time, change note and AI badge.
*/ ?>
<?php /*
   Shown only on paper (class printonly): the song's title above the lyrics, since the page's own title is just "Lyrics".
*/ ?>
<p class="printonly"><strong><?= h((string)$project["title"]) ?></strong></p>
<?php $ap = $approved["lyrics:" . (int)$shown["revision_number"]] ?? null; ?>
<h2>Revision <?= (int)$shown["revision_number"] ?><?= $is_latest ? " (latest)" : "" ?><?= $ap !== null ? " <span class=\"badge approved\">Approved</span>" : "" ?></h2>
<p class="hint">
    <?= h((string)$shown["author_name"]) ?> &middot; <?= h(date("Y-m-d H:i", (int)$shown["created_at"])) ?>
    <?= $shown["summary"] !== "" ? " &middot; " . h((string)$shown["summary"]) : "" ?>
    <?= (int)$shown["ai_assisted"] === 1 ? " &middot; <span class=\"badge\">AI</span> " . h((string)$shown["ai_tool"]) : "" ?>
    <?php /* The approval line prints on paper too, so a printed copy says which revision was approved. */ ?>
    <?= $ap !== null ? "<br>" . approval_line($ap) : "" ?>
</p>
<?php if (!$is_latest) : ?>
<p class="notice">This is an older revision. The latest is revision <?= (int)$latest["revision_number"] ?>.
    <a href="lyrics.php?id=<?= $pid ?>">Go to the latest</a></p>
<?php endif; ?>

<?php /*
   The lyrics themselves. h() escapes them; CSS (white-space: pre-wrap) keeps the line breaks.
*/ ?>
<div class="lyrics"><?= h((string)$shown["body"]) ?></div>

<?php /*
   Buttons: Print (needs print.js), edit (latest) or restore (older), and 'What changed' vs the previous revision.
   The whole row has class noprint so it does not appear on the printed page.
*/ ?>
<p class="noprint">
    <button type="button" data-print>Print these lyrics</button>
    <?php if ($lyrics_locked) : ?>
    <span class="hint">Locked: no new revisions.</span>
    <?php elseif ($is_latest) : ?>
    <a class="button" href="lyrics_edit.php?id=<?= $pid ?>">Edit (saves a new revision)</a>
    <?php else : ?>
    <a class="button" href="lyrics_edit.php?id=<?= $pid ?>&amp;from=<?= (int)$shown["revision_number"] ?>">Restore this wording as a new revision</a>
    <?php endif; ?>
    <?php if ((int)$shown["revision_number"] > 1) : ?>
    <a class="button" href="lyrics_compare.php?id=<?= $pid ?>&amp;a=<?= (int)$shown["revision_number"] - 1 ?>&amp;b=<?= (int)$shown["revision_number"] ?>">What changed</a>
    <?php endif; ?>
</p>
<?php /*
   STEP 8: the creator can approve (or withdraw the approval of) the revision on screen. The fingerprint of the text is kept in the History.
*/ ?>
<?php if ($creator) : ?>
<p class="noprint"><?= approval_form($pid, "lyrics", (int)$shown["revision_number"], $ap, "lyrics", $locks["lyrics"] ?? null) ?></p>
<?php endif; ?>

<?php /*
   Table of all revisions.
*/ ?>
<h2 class="noprint">History</h2>
<?php table_start("Lyrics revisions", true, "noprint") ?>
    <thead><tr><th>Rev</th><th>Saved by</th><th>When</th><th class="wrap">Note</th><th>AI</th><th>Approval</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($revisions as $r) : ?>
        <tr>
            <td><?= (int)$r["revision_number"] ?></td>
            <td><?= h((string)$r["author_name"]) ?></td>
            <td><?= h(date("Y-m-d H:i", (int)$r["created_at"])) ?></td>
            <td class="wrap"><?= h((string)$r["summary"]) ?></td>
            <td><?= (int)$r["ai_assisted"] === 1 ? "Yes" . ($r["ai_tool"] !== "" ? ": " . h((string)$r["ai_tool"]) : "") : "" ?></td>
            <td><?= isset($approved["lyrics:" . (int)$r["revision_number"]]) ? "<span class=\"badge approved\">Approved</span>" : "" ?></td>
            <td>
                <a href="lyrics.php?id=<?= $pid ?>&amp;rev=<?= (int)$r["revision_number"] ?>">View</a>
                <?php if ((int)$r["revision_number"] > 1) : ?>
                &middot; <a href="lyrics_compare.php?id=<?= $pid ?>&amp;a=<?= (int)$r["revision_number"] - 1 ?>&amp;b=<?= (int)$r["revision_number"] ?>">Changes</a>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
<?php table_end() ?>

<?php /*
   Compare-any-two form (a GET form that goes to lyrics_compare.php).
*/ ?>
<?php if (count($revisions) > 1) : ?>
<h2 class="noprint">Compare any two</h2>
<form method="get" action="lyrics_compare.php">
    <input type="hidden" name="id" value="<?= $pid ?>">
    <label>From
        <select name="a">
            <?php foreach ($revisions as $r) : ?>
            <option value="<?= (int)$r["revision_number"] ?>"<?= (int)$r["revision_number"] === (int)$latest["revision_number"] - 1 ? " selected" : "" ?>>Revision <?= (int)$r["revision_number"] ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>To
        <select name="b">
            <?php foreach ($revisions as $r) : ?>
            <option value="<?= (int)$r["revision_number"] ?>"<?= (int)$r["revision_number"] === (int)$latest["revision_number"] ? " selected" : "" ?>>Revision <?= (int)$r["revision_number"] ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <button type="submit">Compare</button>
</form>
<?php endif; ?>
<?php /*
   print.js makes the Print button work (one of the app's two tiny JavaScript files). Without JavaScript, use the browser's own Print (Ctrl+P): the page prints the same way.
*/ ?>
<script src="print.js"></script>
<noscript><p class="hint noprint">The Print button needs JavaScript. Use your browser's Print (Ctrl+P or Cmd+P) instead; the page prints the same way.</p></noscript>
<?php
page_end();

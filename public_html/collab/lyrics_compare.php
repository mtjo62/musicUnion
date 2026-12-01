<?php declare(strict_types=1);
/**
 * FILE: lyrics_compare.php  --  SHOW WHAT CHANGED BETWEEN TWO LYRIC REVISIONS
 *
 * PURPOSE
 *   Colour-coded line-by-line comparison (a 'diff') of revision A against revision B, with
 *   counts of lines added and removed. Colours are paired with + / - marks and hidden
 *   screen-reader words ('Added:', 'Removed:') so meaning doesn't rely on colour alone.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   'What changed' / 'Changes' links and the Compare form on lyrics.php; the conflict warning
 *   in lyrics_edit.php. Address: lyrics_compare.php?id=P&a=1&b=2
 *
 * WHAT IT CONNECTS TO
 *   diff_lines(), get_lyric_revision() (src/lyrics.php); the .diff styles in style.css.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

// Logged in, member of the project.
$user = require_login();
$project = require_project($user);
$pid = (int)$project["id"];

$latest = latest_lyric_revision($pid);

// Read a revision number from the address: digits only, otherwise null.
// A missing a/b falls back to the last two revisions; a present-but-invalid one is a 404
$number = static function (string $raw): ?int {
    if ($raw === "" || !ctype_digit($raw) || strlen($raw) > 9) {
        return null;
    }

    return (int)$raw;
};

// A given-but-invalid number is a 404; a missing one falls back to 'the last two revisions'.
if ((get_string("a") !== "" && $number(get_string("a")) === null) || (get_string("b") !== "" && $number(get_string("b")) === null)) {
    http_response_code(404);
    exit("Not found.");
}

// Resolve the two revision numbers (b defaults to the newest, a to the one before it).
$b_num = $number(get_string("b")) ?? ($latest !== null ? (int)$latest["revision_number"] : 0);
$a_num = $number(get_string("a")) ?? max(1, $b_num - 1);

// Load both revisions; if either doesn't exist, 404.
$a = $a_num > 0 ? get_lyric_revision($pid, $a_num) : null;
$b = $b_num > 0 ? get_lyric_revision($pid, $b_num) : null;

if ($a === null || $b === null) {
    http_response_code(404);
    exit("Not found.");
}

// Compute the line-by-line differences and count additions and removals for the summary.
$diff = diff_lines((string)$a["body"], (string)$b["body"]);
$added = 0;
$removed = 0;

foreach ($diff as $row) {
    if ($row[0] === "add") {
        $added++;
    } elseif ($row[0] === "del") {
        $removed++;
    }
}

// Print the page.
page_start("Lyrics: revision " . (int)$a["revision_number"] . " to " . (int)$b["revision_number"], $user);
// Reminder: someone in this project may not have been told about recent changes (see notify_box in src/layout.php).
notify_box($project, (int)$user["id"]);
echo "<p><a href=\"lyrics.php?id=" . $pid . "\">&larr; Lyrics</a></p>\n";
?>
<p class="hint">
    Revision <?= (int)$a["revision_number"] ?> (<?= h((string)$a["author_name"]) ?>, <?= h(date("Y-m-d H:i", (int)$a["created_at"])) ?>)
    to revision <?= (int)$b["revision_number"] ?> (<?= h((string)$b["author_name"]) ?>, <?= h(date("Y-m-d H:i", (int)$b["created_at"])) ?>).
    <?= $added ?> line<?= $added === 1 ? "" : "s" ?> added, <?= $removed ?> removed.
</p>

<?php if ($added === 0 && $removed === 0) : ?>
<p class="notice">These two revisions have identical lyrics.</p>
<?php endif; ?>

<?php /*
   One row per line: class 'add', 'del' or same.
*/ ?>
<div class="diff">
<?php foreach ($diff as $row) : ?>
    <?php
    $kind = $row[0];
    $mark = $kind === "add" ? "+" : ($kind === "del" ? "-" : "");
    $word = $kind === "add" ? "Added: " : ($kind === "del" ? "Removed: " : "");
    ?>
    <div class="line <?= $kind ?>"><span class="mark" aria-hidden="true"><?= $mark ?></span><span class="sr"><?= $word ?></span><span class="text"><?= h($row[1]) ?></span></div>
<?php endforeach; ?>
</div>
<?php
page_end();

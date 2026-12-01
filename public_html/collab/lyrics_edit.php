<?php declare(strict_types=1);
/**
 * FILE: lyrics_edit.php  --  WRITE / EDIT LYRICS (saves a NEW revision)
 *
 * PURPOSE
 *   The editor. Saving never overwrites: it adds the next numbered revision. It protects
 *   against two people editing at once: the form remembers which revision it started from
 *   ('base'); if someone else saved meanwhile, nothing is written and the person is told, with
 *   their text kept in the box and a link to see what changed. ?from=N pre-fills the box with
 *   an older revision (the 'Restore' feature, which saves it as a new revision on top).
 *
 * HOW A REQUEST REACHES THIS FILE
 *   'Edit' / 'Write the lyrics' / 'Restore' links. GET shows the form; POST saves.
 *
 * WHAT IT CONNECTS TO
 *   add_lyric_revision(), normalize_lyrics(), lyrics_problem() (src/lyrics.php).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

// Logged in, member of the project (the id travels in the address on GET and in the form on POST).
$user = require_login();
$uid = (int)$user["id"];
$is_post = ($_SERVER["REQUEST_METHOD"] ?? "") === "POST";
$project = require_project($user, $is_post);
$pid = (int)$project["id"];

// STEP 8: if the creator locked the lyrics, show the explanation instead of the editor (for opening AND saving).
if (area_is_locked($pid, "lyrics")) {
    page_start("Lyrics are locked", $user);
    echo "<p><a href=\"lyrics.php?id=" . $pid . "\">&larr; Lyrics</a></p>\n";
    echo "<p class=\"notice locked\">" . h(lock_message($pid, "lyrics")) . "</p>\n";
    page_end();
    exit;
}

// Current newest revision number (0 = none yet).
$latest = latest_lyric_revision($pid);
$latest_number = $latest !== null ? (int)$latest["revision_number"] : 0;
$error = "";
$notice = "";
$compare_link = "";

// Starting values for the form; $base is the revision this edit starts from.
// What the form starts with: the latest wording, or an older revision being restored
$body = $latest !== null ? (string)$latest["body"] : "";
$summary = "";
$ai_assisted = false;
$ai_tool = "";
$base = $latest_number;

// Save pressed.
if ($is_post) {
    csrf_check();

    // Tidy the pasted lyrics and clean the other fields; a bad 'base' number becomes -1 (which can never match, so it counts as a conflict).
    $body = normalize_lyrics(post_string("body"));
    $summary = clean_text(post_string("summary"));
    $ai_assisted = post_string("ai_assisted") === "1";
    $ai_tool = $ai_assisted ? clean_text(post_string("ai_tool")) : "";
    $raw_base = post_string("base");
    $base = ctype_digit($raw_base) && strlen($raw_base) <= 9 ? (int)$raw_base : -1;
    // Validate lengths.
    $error = lyrics_problem($body, $summary);

    if ($error === "" && mb_strlen($ai_tool, "UTF-8") > AI_TOOL_MAX) {
        $error = "The AI tool is limited to " . AI_TOOL_MAX . " characters.";
    }

    // All good: try to save. Three outcomes: saved, unchanged, or conflict.
    if ($error === "") {
        $result = add_lyric_revision($pid, $uid, $body, $summary, $base, $ai_assisted, $ai_tool);

        if ($result["status"] === "saved") {
            flash_set("Lyrics saved as revision " . $result["revision"] . ".");
            redirect("lyrics.php?id=" . $pid);
        } elseif ($result["status"] === "locked") {
            // The lock was pressed while this person was typing (the check inside the save caught it). Nothing was saved.
            flash_set("The lyrics were locked while you were editing, so nothing was saved. Ask the project creator to unlock them.");
            redirect("lyrics.php?id=" . $pid);
        } elseif ($result["status"] === "unchanged") {
            flash_set("Nothing changed, so no new revision was saved.");
            redirect("lyrics.php?id=" . $pid);
        } else {
            // CONFLICT: show the person's own text again with a clear warning; the base moves to the new latest so a second save is allowed once they've reviewed it.
            // Someone saved while this person was typing. Their text stays in the box.
            $latest = latest_lyric_revision($pid);
            $latest_number = $latest !== null ? (int)$latest["revision_number"] : 0;
            $notice = "Revision " . $latest_number
                . ($latest !== null ? " by " . (string)$latest["author_name"] : "")
                . " was saved while you were editing. Your text is still below and has NOT been saved."
                . " Look at what changed, fold it in if you need to, then save again.";
            $compare_link = $base > 0 && $base < $latest_number
                ? "lyrics_compare.php?id=" . $pid . "&a=" . $base . "&b=" . $latest_number
                : "lyrics.php?id=" . $pid;
            $base = $latest_number;
        }
    }
// Not a save: possibly a 'Restore' request (?from=N). Load that old revision's text as the starting text.
} else {
    $from = get_string("from");

    if ($from !== "") {
        $old = ctype_digit($from) && strlen($from) <= 9 ? get_lyric_revision($pid, (int)$from) : null;

        if ($old === null) {
            http_response_code(404);
            exit("Not found.");
        }

        $body = (string)$old["body"];
        $summary = "Restored from revision " . (int)$old["revision_number"];
    }
}

// Print the page and the editor.
page_start($latest_number === 0 ? "Write the lyrics" : "Edit the lyrics", $user);
// Reminder: someone in this project may not have been told about recent changes (see notify_box in src/layout.php).
notify_box($project, (int)$user["id"]);
echo "<p><a href=\"lyrics.php?id=" . $pid . "\">&larr; Lyrics</a></p>\n";
show_error($error);

if ($notice !== "") {
    echo "<p class=\"notice\" role=\"alert\">" . h($notice) . " <a href=\"" . h($compare_link) . "\" target=\"_blank\" rel=\"noopener\">See what changed (opens in a new tab)</a></p>\n";
}
?>
<?php /*
   The form. 'base' (hidden) is what makes conflict detection possible.
*/ ?>
<p class="hint">Saving adds a new numbered revision. Earlier wording is always kept and can be compared or restored. <?= $latest_number > 0 ? "You are editing revision " . $latest_number . "." : "" ?></p>
<form method="post" action="lyrics_edit.php?id=<?= $pid ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $pid ?>">
    <input type="hidden" name="base" value="<?= $base ?>">
    <label>Lyrics
        <textarea class="lyrics-box" name="body" rows="24" maxlength="<?= LYRICS_MAX_CHARS ?>" required><?= h($body) ?></textarea>
    </label>
    <label>What changed (optional)
        <input type="text" name="summary" value="<?= h($summary) ?>" maxlength="<?= LYRICS_SUMMARY_MAX ?>" placeholder="e.g. new second verse">
    </label>
    <label class="check">
        <input type="checkbox" name="ai_assisted" value="1"<?= $ai_assisted ? " checked" : "" ?>> AI helped with this revision
    </label>
    <label>Which AI (optional, only saved if ticked)
        <input type="text" name="ai_tool" value="<?= h($ai_tool) ?>" maxlength="<?= AI_TOOL_MAX ?>" placeholder="e.g. Claude">
    </label>
    <button type="submit">Save as a new revision</button>
</form>
<?php
page_end();

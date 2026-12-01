<?php declare(strict_types=1);
/**
 * FILE: src/lyrics.php  --  LYRICS WITH A FULL REVISION HISTORY
 *
 * PURPOSE
 *   Stores lyrics as numbered revisions. Saving never overwrites: it adds revision
 *   N+1. Nothing is ever edited or deleted, so any earlier wording can be read,
 *   compared, or restored (restoring is just saving the old text as a new revision).
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Loaded by app.php. Used by lyrics.php (view), lyrics_edit.php (save),
 *   lyrics_compare.php (diff), history.php/export.php (timeline) and notify.php.
 *
 * WHAT IT CONNECTS TO
 *   The lyric_revisions table, clean_text() from helpers.php, and db().
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

/**
 * Lyrics with revision history. Every save adds a new numbered revision; nothing is
 * ever edited or deleted, so any earlier wording can be read, compared or restored
 * (restoring saves it as a new revision on top).
 */

// Limits for lyric text and notes. They keep the database and the compare screen small.
const LYRICS_MAX_CHARS = 20000;
const LYRICS_MAX_LINES = 500;
const LYRICS_SUMMARY_MAX = 120;
const AI_TOOL_MAX = 60;
const AI_PROMPT_MAX = 200;

/**
 * Tidy pasted lyrics: unix line endings, no tabs or control characters, no trailing
 * spaces on lines, and no leading or trailing blank lines.
 */
// Clean pasted lyrics: tabs become spaces, control characters are removed, trailing spaces
// are trimmed from every line, and blank lines at the very top/bottom are dropped.
function normalize_lyrics(string $text): string
{
    $text = str_replace("\t", " ", $text);
    $text = clean_text($text, true);
    $lines = array_map("rtrim", explode("\n", $text));

    return trim(implode("\n", $lines));
}

/**
 * @return string error message, or "" when the lyrics are acceptable
 */
// Validate lyrics before saving. Returns a message for the first problem, or '' if all is well.
function lyrics_problem(string $body, string $summary): string
{
    if ($body === "") {
        return "The lyrics can't be empty.";
    }

    if (mb_strlen($body, "UTF-8") > LYRICS_MAX_CHARS) {
        return "Lyrics are limited to " . number_format(LYRICS_MAX_CHARS) . " characters.";
    }

    if (substr_count($body, "\n") + 1 > LYRICS_MAX_LINES) {
        return "Lyrics are limited to " . LYRICS_MAX_LINES . " lines.";
    }

    if (mb_strlen($summary, "UTF-8") > LYRICS_SUMMARY_MAX) {
        return "The change note is limited to " . LYRICS_SUMMARY_MAX . " characters.";
    }

    return "";
}

/**
 * @return array<string, mixed>|null
 */
// The newest revision for a project (with the author's name), or null if there are none yet.
function latest_lyric_revision(int $project_id): ?array
{
    $stmt = db()->prepare(
        "SELECT r.*, u.display_name AS author_name
         FROM lyric_revisions r JOIN users u ON u.id = r.created_by
         WHERE r.project_id = ?
         ORDER BY r.revision_number DESC LIMIT 1"
    );
    $stmt->execute([$project_id]);
    $row = $stmt->fetch();

    return is_array($row) ? $row : null;
}

/**
 * @return array<string, mixed>|null
 */
// One specific revision by its number.
function get_lyric_revision(int $project_id, int $number): ?array
{
    $stmt = db()->prepare(
        "SELECT r.*, u.display_name AS author_name
         FROM lyric_revisions r JOIN users u ON u.id = r.created_by
         WHERE r.project_id = ? AND r.revision_number = ?"
    );
    $stmt->execute([$project_id, $number]);
    $row = $stmt->fetch();

    return is_array($row) ? $row : null;
}

/**
 * Newest first, without the lyric text itself
 *
 * @return array<int, array<string, mixed>>
 */
// All revisions, newest first. The body text is left out on purpose so the list stays light.
function list_lyric_revisions(int $project_id): array
{
    $stmt = db()->prepare(
        "SELECT r.id, r.revision_number, r.summary, r.created_at, r.created_by, r.ai_assisted, r.ai_tool, u.display_name AS author_name
         FROM lyric_revisions r JOIN users u ON u.id = r.created_by
         WHERE r.project_id = ?
         ORDER BY r.revision_number DESC"
    );
    $stmt->execute([$project_id]);

    return $stmt->fetchAll();
}

/**
 * Save a new revision. $base_revision is the revision the editor started from (0 if there
 * were none). If someone else saved in the meantime nothing is written, so one person's
 * save can never silently replace another's.
 *
 * @return array{status: string, revision: int} status is "saved", "unchanged", "conflict" or
 *                                              "locked" (step 8); revision is the new number, or the current latest
 */
// Save a new revision with 'optimistic concurrency'. The editor page remembers which revision
// it started from ($base_revision). If someone else saved in the meantime, the latest number no
// longer matches, nothing is written, and the caller gets 'conflict'. Possible results:
// saved / unchanged (identical text) / conflict / locked (the project's creator locked the lyrics).
function add_lyric_revision(
    int $project_id,
    int $user_id,
    string $body,
    string $summary,
    int $base_revision,
    bool $ai_assisted = false,
    string $ai_tool = ""
): array
{
    $pdo = db();
    $now = time();

    // BEGIN IMMEDIATE locks the database for writing, so two saves at once cannot both pick the same number.
    $pdo->exec("BEGIN IMMEDIATE");

    try {
        // Find the current newest revision number and text inside the lock.
        $stmt = $pdo->prepare(
            "SELECT revision_number, body FROM lyric_revisions WHERE project_id = ? ORDER BY revision_number DESC LIMIT 1"
        );
        $stmt->execute([$project_id]);
        $latest = $stmt->fetch();
        $latest_number = is_array($latest) ? (int)$latest["revision_number"] : 0;

        // STEP 8 (locks): the lyrics are locked, so nothing is written. Checked inside the transaction so a
        // lock pressed while someone was typing still wins. The editor shows the lock message.
        if (area_is_locked($project_id, "lyrics")) {
            $pdo->exec("ROLLBACK");

            return ["status" => "locked", "revision" => $latest_number];
        }

        // Someone saved while this person was editing: refuse, and report which revision is newest.
        if ($latest_number !== $base_revision) {
            $pdo->exec("ROLLBACK");

            return ["status" => "conflict", "revision" => $latest_number];
        }

        // Same text as the newest revision: nothing to record.
        if (is_array($latest) && (string)$latest["body"] === $body) {
            $pdo->exec("ROLLBACK");

            return ["status" => "unchanged", "revision" => $latest_number];
        }

        // Insert the new revision. AI fields are only kept when the author ticked the AI box.
        $number = $latest_number + 1;

        $stmt = $pdo->prepare(
            "INSERT INTO lyric_revisions (project_id, revision_number, body, summary, created_by, created_at,
                                          ai_assisted, ai_tool)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$project_id, $number, $body, $summary, $user_id, $now, $ai_assisted ? 1 : 0, $ai_assisted ? $ai_tool : ""]);

        // Bump the project's last-activity so it rises to the top of everyone's list.
        $stmt = $pdo->prepare("UPDATE projects SET last_activity_at = ?, last_activity_by = ? WHERE id = ?");
        $stmt->execute([$now, $user_id, $project_id]);

        $pdo->exec("COMMIT");
    } catch (Throwable $e) {
        $pdo->exec("ROLLBACK");

        throw $e;
    }

    return ["status" => "saved", "revision" => $number];
}

/**
 * Line-by-line comparison of two texts (longest common subsequence).
 * The text is capped at LYRICS_MAX_LINES lines, so the table stays small.
 *
 * @return array<int, array{0: string, 1: string}> list of [kind, line]; kind is "same", "add" or "del"
 */
// A line-by-line comparison (a 'diff') of two texts using the classic longest-common-
// subsequence method. Returns pairs [kind, line] where kind is same, add (only in the new
// text) or del (only in the old text). The result is what lyrics_compare.php colours.
function diff_lines(string $old, string $new): array
{
    $a = $old === "" ? [] : explode("\n", $old);
    $b = $new === "" ? [] : explode("\n", $new);
    $na = count($a);
    $nb = count($b);

    // Shortcut: skip the identical lines at the start and at the end, so the heavy work only covers the part that changed.
    // Untouched lines at the start and end are matched directly, which keeps the table small
    $start = 0;

    while ($start < $na && $start < $nb && $a[$start] === $b[$start]) {
        $start++;
    }

    $end = 0;

    while ($end < $na - $start && $end < $nb - $start && $a[$na - 1 - $end] === $b[$nb - 1 - $end]) {
        $end++;
    }

    $ma = array_slice($a, $start, $na - $start - $end);
    $mb = array_slice($b, $start, $nb - $start - $end);
    $ca = count($ma);
    $cb = count($mb);

    // Fill a table where lcs[i][j] = how many lines the remaining old/new parts have in common.
    // It is built from the bottom up.
    // lcs[i][j] = length of the common subsequence of ma[i..] and mb[j..]
    $lcs = array_fill(0, $ca + 1, array_fill(0, $cb + 1, 0));

    for ($i = $ca - 1; $i >= 0; $i--) {
        for ($j = $cb - 1; $j >= 0; $j--) {
            $lcs[$i][$j] = $ma[$i] === $mb[$j]
                ? $lcs[$i + 1][$j + 1] + 1
                : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
        }
    }

    // Walk the table from the top to rebuild the result: first the shared opening lines...
    $out = [];

    for ($k = 0; $k < $start; $k++) {
        $out[] = ["same", $a[$k]];
    }

    // ...then the changed middle: equal lines are 'same'; otherwise follow the longer common path, emitting a deletion or an addition...
    $i = 0;
    $j = 0;

    while ($i < $ca && $j < $cb) {
        if ($ma[$i] === $mb[$j]) {
            $out[] = ["same", $ma[$i]];
            $i++;
            $j++;
        } elseif ($lcs[$i + 1][$j] >= $lcs[$i][$j + 1]) {
            $out[] = ["del", $ma[$i]];
            $i++;
        } else {
            $out[] = ["add", $mb[$j]];
            $j++;
        }
    }

    // ...leftovers on either side...
    for (; $i < $ca; $i++) {
        $out[] = ["del", $ma[$i]];
    }

    for (; $j < $cb; $j++) {
        $out[] = ["add", $mb[$j]];
    }

    // ...and finally the shared closing lines.
    for ($k = $na - $end; $k < $na; $k++) {
        $out[] = ["same", $a[$k]];
    }

    return $out;
}

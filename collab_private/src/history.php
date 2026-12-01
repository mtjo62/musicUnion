<?php declare(strict_types=1);
/**
 * FILE: src/history.php  --  THE PROJECT TIMELINE AND "WHAT'S NEW" LOGIC
 *
 * PURPOSE
 *   Builds one chronological list of everything that happened in a project, so the
 *   History page can show the provenance of a song and the notification features can
 *   tell a person what is new to them.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Loaded by app.php. history.php (page) and export.php call project_history() and
 *   history_summary(); project.php and notify.php use events_since() / event_summary().
 *
 * WHAT IT CONNECTS TO
 *   list_versions() (versions.php) and list_lyric_revisions() (lyrics.php), plus the
 *   project and project_members tables. Step 8 adds approval_records() and lock_records()
 *   (approvals.php), so approvals, withdrawals, locks and unlocks appear in the timeline and
 *   count as news for the other members. It has no tables of its own on purpose.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

/**
 * Project history: one timeline built from the records the app already keeps (the project,
 * its members, versions and lyric revisions), so it also covers everything added before this
 * feature existed. Nothing here is stored separately, so it can't drift from the real data.
 *
 * Not recorded anywhere, and so not shown: people who were removed from the project, and
 * changes to the pause, format and storage settings.
 */

/**
 * Oldest first. Each event: time, kind, who, and the details for that kind.
 *
 * @param array<string, mixed> $project a row from find_project_for_user()
 * @return array<int, array{time: int, kind: string, who: string, uid: int, data: array<string, mixed>}>
 */
// Build the event list. Every event has: time (unix timestamp), kind (project, member,
// version, audio_removed or lyrics), who (display name), uid (that person's id), data
// (extra details for that kind), plus rank/id used only for sorting.
function project_history(array $project): array
{
    $pid = (int)$project["id"];
    $pdo = db();
    $events = [];

    // First event: the project was created (by whoever created_by points to).
    $events[] = [
        "time" => (int)$project["created_at"], "kind" => "project", "who" => (string)$project["creator_name"],
        "uid" => (int)$project["created_by"],
        "data" => ["title" => (string)$project["title"]], "rank" => 0, "id" => 0,
    ];

    // Every other member's join time. The creator is skipped because the line above covers them.
    $stmt = $pdo->prepare(
        "SELECT m.added_at, u.id, u.display_name
         FROM project_members m JOIN users u ON u.id = m.user_id
         WHERE m.project_id = ? AND m.user_id <> ?"
    );
    $stmt->execute([$pid, (int)$project["created_by"]]);

    foreach ($stmt->fetchAll() as $row) {
        $events[] = [
            "time" => (int)$row["added_at"], "kind" => "member", "who" => (string)$row["display_name"],
            "uid" => (int)$row["id"], "data" => [], "rank" => 1, "id" => (int)$row["id"],
        ];
    }

    // One event for each uploaded audio version...
    foreach (list_versions($pid) as $v) {
        $events[] = [
            "time" => (int)$v["uploaded_at"], "kind" => "version", "who" => (string)$v["uploader_name"],
            "uid" => (int)$v["uploaded_by"], "data" => $v, "rank" => 2, "id" => (int)$v["id"],
        ];

        // ...and a second event if its audio file was later deleted (the record itself is never deleted).
        if ($v["audio_removed_at"] !== null) {
            $events[] = [
                "time" => (int)$v["audio_removed_at"], "kind" => "audio_removed",
                "who" => $v["removed_by_name"] !== null ? (string)$v["removed_by_name"] : "Someone",
                "uid" => (int)($v["audio_removed_by"] ?? 0),
                "data" => ["version_number" => (int)$v["version_number"]], "rank" => 4, "id" => (int)$v["id"],
            ];
        }
    }

    // One event for each saved lyric revision.
    foreach (list_lyric_revisions($pid) as $r) {
        $events[] = [
            "time" => (int)$r["created_at"], "kind" => "lyrics", "who" => (string)$r["author_name"],
            "uid" => (int)$r["created_by"], "data" => $r, "rank" => 3, "id" => (int)$r["id"],
        ];
    }

    // STEP 8: one event for every approval or withdrawal (kind 'approval') and every lock or
    // unlock (kind 'lock'). They are other people's actions, so they count as news like uploads do.
    foreach (approval_records($pid) as $a) {
        $events[] = [
            "time" => (int)$a["created_at"], "kind" => "approval", "who" => (string)$a["by_name"],
            "uid" => (int)$a["created_by"],
            "data" => [
                "item_type" => (string)$a["item_type"], "item_number" => (int)$a["item_number"],
                "action" => (string)$a["action"], "note" => (string)$a["note"], "fingerprint" => (string)$a["fingerprint"],
            ],
            "rank" => 5, "id" => (int)$a["id"],
        ];
    }

    foreach (lock_records($pid) as $l) {
        $events[] = [
            "time" => (int)$l["created_at"], "kind" => "lock", "who" => (string)$l["by_name"],
            "uid" => (int)$l["created_by"],
            "data" => ["area" => (string)$l["area"], "action" => (string)$l["action"], "note" => (string)$l["note"]],
            "rank" => 6, "id" => (int)$l["id"],
        ];
    }

    // STEP 10: tasks. One event when a task is given ('task', by whoever assigned it) and one for every
    // done / reopen ('task_event'). Like approvals they are other people's actions, so they count as news.
    $stmt = $pdo->prepare(
        "SELECT t.*, a.display_name AS assignee_name, c.display_name AS creator_name
         FROM tasks t JOIN users a ON a.id = t.assigned_to JOIN users c ON c.id = t.created_by WHERE t.project_id = ?"
    );
    $stmt->execute([$pid]);

    foreach ($stmt->fetchAll() as $t) {
        $events[] = [
            "time" => (int)$t["created_at"], "kind" => "task", "who" => (string)$t["creator_name"],
            "uid" => (int)$t["created_by"],
            "data" => [
                "task_id" => (int)$t["id"], "title" => (string)$t["title"], "note" => (string)$t["note"],
                "due_date" => $t["due_date"] !== null ? (string)$t["due_date"] : "",
                "assigned_to" => (int)$t["assigned_to"], "assignee_name" => (string)$t["assignee_name"],
            ],
            "rank" => 7, "id" => (int)$t["id"],
        ];
    }

    foreach (task_event_records($pid) as $te) {
        $events[] = [
            "time" => (int)$te["created_at"], "kind" => "task_event", "who" => (string)$te["by_name"],
            "uid" => (int)$te["created_by"],
            "data" => ["task_id" => (int)$te["task_id"], "title" => (string)$te["title"], "action" => (string)$te["action"], "assignee_name" => (string)$te["assignee_name"]],
            "rank" => 8, "id" => (int)$te["id"],
        ];
    }

    // STEP 11a: edits to the project's title or note ("Alice renamed the project from X to Y"). Rank 9, so after anything else in the same second.
    $stmt = $pdo->prepare(
        "SELECT e.*, u.display_name AS by_name FROM project_edits e JOIN users u ON u.id = e.edited_by WHERE e.project_id = ? ORDER BY e.id"
    );
    $stmt->execute([$pid]);

    foreach ($stmt->fetchAll() as $pe) {
        $events[] = [
            "time" => (int)$pe["edited_at"], "kind" => "edit", "who" => (string)$pe["by_name"], "uid" => (int)$pe["edited_by"],
            "data" => ["old_title" => (string)$pe["old_title"], "new_title" => (string)$pe["new_title"], "old_note" => (string)$pe["old_note"], "new_note" => (string)$pe["new_note"]],
            "rank" => 9, "id" => (int)$pe["id"],
        ];
    }

    // STEP 13: an original audio file put back after it went missing (rank 5).
    foreach (reattach_records($pid) as $r) {
        $events[] = [
            "time" => (int)$r["created_at"], "kind" => "reattach", "who" => (string)$r["by_name"], "uid" => (int)$r["created_by"],
            "data" => ["version_number" => (int)$r["version_number"], "sha256" => (string)$r["sha256"], "verified" => (int)$r["verified"]], "rank" => 5, "id" => (int)$r["id"],
        ];
    }

    // STEP 12: inactive-project stages (notice, locked, final) pressed by a site owner. Rank 10. Every row is shown,
    // including ones that no longer count because the project became active again.
    foreach (winddown_records($pid) as $w) {
        $events[] = [
            "time" => (int)$w["created_at"], "kind" => "winddown", "who" => (string)$w["by_name"], "uid" => (int)$w["created_by"],
            "data" => ["stage" => (string)$w["stage"], "emailed" => (int)$w["emailed"]],
            "rank" => 10, "id" => (int)$w["id"],
        ];
    }

    // Sort oldest first. Ties are broken by rank (so e.g. a member joining and a version added
    // in the same second appear in a sensible order) and then by database id.
    usort($events, static function (array $a, array $b): int {
        return [$a["time"], $a["rank"], $a["id"]] <=> [$b["time"], $b["rank"], $b["id"]];
    });

    return $events;
}

/**
 * Counts for the summary at the top of the history page
 *
 * @param array<int, array{time: int, kind: string, who: string, uid: int, data: array<string, mixed>}> $events
 * @return array{versions: int, ai_versions: int, tools: array<string, int>, lyric_revisions: int, ai_lyrics: int, lyric_tools: array<string, int>, derived: int, approvals: int, approved_now: int, locked_now: array<int, string>}
 */
// Tally for the summary box: how many versions and lyric revisions, how many used AI
// (and which tools), and how many versions were derived from another version. Step 8 adds:
// approvals = how many approvals were ever recorded; approved_now = items approved right now;
// locked_now = which areas ('lyrics', 'uploads') are locked right now. Events arrive oldest
// first, so the last action seen for an item or an area is its current state.
function history_summary(array $events): array
{
    $s = ["versions" => 0, "ai_versions" => 0, "tools" => [], "lyric_revisions" => 0, "ai_lyrics" => 0, "lyric_tools" => [], "derived" => 0,
          "approvals" => 0, "approved_now" => 0, "locked_now" => []];
    $approved = [];
    $locked = [];

    foreach ($events as $e) {
        if ($e["kind"] === "version") {
            $s["versions"]++;

            if ($e["data"]["source_version_number"] !== null) {
                $s["derived"]++;
            }

            if ((int)$e["data"]["ai_used"] === 1) {
                $s["ai_versions"]++;
                $tool = trim((string)$e["data"]["ai_tool"]);
                $tool = $tool !== "" ? $tool : "(tool not recorded)";
                $s["tools"][$tool] = ($s["tools"][$tool] ?? 0) + 1;
            }
        } elseif ($e["kind"] === "approval") {
            $approved[$e["data"]["item_type"] . ":" . $e["data"]["item_number"]] = $e["data"]["action"] === "approve";

            if ($e["data"]["action"] === "approve") {
                $s["approvals"]++;
            }
        } elseif ($e["kind"] === "lock") {
            $locked[$e["data"]["area"]] = $e["data"]["action"] === "lock";
        } elseif ($e["kind"] === "lyrics") {
            $s["lyric_revisions"]++;

            if ((int)$e["data"]["ai_assisted"] === 1) {
                $s["ai_lyrics"]++;
                $tool = trim((string)$e["data"]["ai_tool"]);
                $tool = $tool !== "" ? $tool : "(tool not recorded)";
                $s["lyric_tools"][$tool] = ($s["lyric_tools"][$tool] ?? 0) + 1;
            }
        }
    }

    $s["approved_now"] = count(array_filter($approved));
    $s["locked_now"] = array_keys(array_filter($locked));

    return $s;
}

/**
 * One plain-text line for an event ("Bob added v4 (Mix)"). Escape it when printing.
 *
 * @param array{time: int, kind: string, who: string, uid: int, data: array<string, mixed>} $e
 */
// A one-line plain-text description of an event. Used in the email digest and the
// "what's new" lists. It is plain text, so callers must h() it when printing into a page.
function event_summary(array $e): string
{
    $d = $e["data"];

    switch ($e["kind"]) {
        case "project":
            return $e["who"] . " started the project";
        case "member":
            return $e["who"] . " joined the project";
        case "reattach":
            return $e["who"] . " put the original audio for v" . (int)$d["version_number"] . " back (it had gone missing from the server"
                . ((int)$d["verified"] === 1 ? ")" : "; checked by size and name only)");
        case "audio_removed":
            return $e["who"] . " removed the audio for v" . (int)$d["version_number"];
        // STEP 8: approvals and locks read like any other news item.
        case "approval":
            return $e["who"] . ($d["action"] === "approve" ? " approved " : " withdrew the approval of ")
                . ($d["item_type"] === "version" ? "v" . (int)$d["item_number"] : "lyrics revision " . (int)$d["item_number"])
                . ($d["note"] !== "" ? ": " . (string)$d["note"] : "");
        case "lock":
            return $e["who"] . ($d["action"] === "lock" ? " locked " : " unlocked ")
                . ($d["area"] === "lyrics" ? "the lyrics" : "uploads")
                . ($d["note"] !== "" ? ": " . (string)$d["note"] : "");
        // STEP 10: tasks. "Alice gave Bob a task: Redo the bridge (due 2026-12-01)" / "Bob marked a task done: ..."
        case "task":
            return $e["who"] . ((int)$d["assigned_to"] === (int)$e["uid"] ? " added a task for themselves: " : " gave " . (string)$d["assignee_name"] . " a task: ")
                . (string)$d["title"] . ($d["due_date"] !== "" ? " (due " . (string)$d["due_date"] . ")" : "");
        case "task_event":
            return $e["who"] . ($d["action"] === "done" ? " marked a task done: " : " reopened a task: ") . (string)$d["title"]
                . " (for " . (string)$d["assignee_name"] . ")";
        // STEP 11a: "Alice renamed the project from "Old" to "New"", "Alice changed the project note", or both.
        case "edit":
            $renamed = $d["old_title"] !== $d["new_title"];
            $noted = $d["old_note"] !== $d["new_note"];

            return $e["who"] . ($renamed ? " renamed the project from \"" . (string)$d["old_title"] . "\" to \"" . (string)$d["new_title"] . "\"" : "")
                . ($renamed && $noted ? " and" : "") . ($noted ? ($renamed ? " changed" : " changed") . " the project note" : "");
        // STEP 12: "Site owner Alice sent an inactivity notice" / "... locked the project after it was inactive" / "... sent a final notice"
        case "winddown":
            return $e["who"] . ($d["stage"] === "notice" ? " sent an inactivity notice for the project"
                : ($d["stage"] === "locked" ? " locked the project after it was inactive" : " sent a final notice that the project may be deleted"));
        case "lyrics":
            return $e["who"] . " saved lyrics revision " . (int)$d["revision_number"]
                . ($d["summary"] !== "" ? ": " . (string)$d["summary"] : "");
        default:
            return $e["who"] . " added v" . (int)$d["version_number"]
                . ($d["title"] !== "" ? " \"" . (string)$d["title"] . "\"" : "")
                . " (" . (string)$d["stage"] . ")";
    }
}

/**
 * What other people did after $since (a timestamp). Your own actions and the project's
 * creation are not news to you. Oldest first.
 *
 * @param array<int, array{time: int, kind: string, who: string, uid: int, data: array<string, mixed>}> $events
 * @return array<int, array{time: int, kind: string, who: string, uid: int, data: array<string, mixed>}>
 */
// Keep only events that count as news for $user_id: after the cutoff time, not done by
// that person themselves, and not the project's creation.
function events_since(array $events, int $since, int $user_id): array
{
    return array_values(array_filter(
        $events,
        static fn(array $e): bool => $e["time"] > $since && $e["uid"] !== $user_id && $e["kind"] !== "project"
    ));
}

<?php declare(strict_types=1);
/**
 * FILE: src/approvals.php  --  APPROVALS AND LOCKS (step 8)
 *
 * PURPOSE
 *   Two small features that share one idea: the project's creator (the "project manager")
 *   can make a decision about the work, and the decision is kept as a permanent record.
 *
 *   APPROVALS: the creator can mark one audio version, or one lyric revision, as "Approved",
 *   with an optional note. An approval can later be withdrawn. Neither action changes the
 *   version or the revision itself; each is a new row in the 'approvals' table, so the
 *   History page can show who approved what, when, and the file's SHA-256 fingerprint at
 *   that moment. Several items can be approved at once (for example the guitar take AND
 *   the lyrics).
 *
 *   LOCKS: the creator can lock the lyrics (no new revisions) and/or the uploads (no new
 *   versions, and no deleting audio, so approved files stay put). A lock is reversible by
 *   the creator at any time; locking and unlocking are rows in 'project_locks' and show in
 *   the History. Comments (if they are ever added) stay open on a locked project.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Loaded by app.php. The buttons post to approve.php, which calls the functions below.
 *   history.php reads the records for the timeline; versions.php and lyrics.php call
 *   area_is_locked() inside their save routines so a lock cannot be dodged.
 *
 * WHAT IT CONNECTS TO
 *   The 'approvals' and 'project_locks' tables (migration 10 in db.php), the versions and
 *   lyric_revisions tables (read only), touch_activity() in projects.php.
 *
 * WORDING
 *   "Approved" and "approval record", like the rest of the app: a record of what the
 *   project's creator decided, not a legal document.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

/**
 * Thrown when something tries to add an upload (or delete audio) while uploads are locked.
 * Pages catch it and explain; it exists so the check lives next to the database write.
 */
class ProjectLockedException extends RuntimeException
{
}

/**
 * The two things that can be locked, as area => label used in messages.
 *
 * @return array<string, string>
 */
// 'lyrics' = new lyric revisions; 'uploads' = new versions and deleting audio.
function lock_areas(): array
{
    return ["lyrics" => "the lyrics", "uploads" => "uploads"];
}

/**
 * Is this area locked right now? Looks only at the newest row for the project and area.
 * Cheap enough to call inside a save transaction.
 */
// Newest row wins: 'lock' means locked, 'unlock' (or no row at all) means open.
function area_is_locked(int $project_id, string $area): bool
{
    $stmt = db()->prepare(
        "SELECT action FROM project_locks WHERE project_id = ? AND area = ? ORDER BY id DESC LIMIT 1"
    );
    $stmt->execute([$project_id, $area]);

    return $stmt->fetchColumn() === "lock";
}

/**
 * The areas that are locked now, each with who locked it, when and the optional note.
 * An open area is simply missing from the result.
 *
 * @return array<string, array<string, mixed>> area => row (by_name, created_at, note, ...)
 */
// One query: the newest row per area (highest id), joined to the person's name; keep the 'lock' ones.
function lock_state(int $project_id): array
{
    $stmt = db()->prepare(
        "SELECT l.*, u.display_name AS by_name
         FROM project_locks l JOIN users u ON u.id = l.created_by
         WHERE l.project_id = ?
           AND l.id IN (SELECT MAX(id) FROM project_locks WHERE project_id = ? GROUP BY area)"
    );
    $stmt->execute([$project_id, $project_id]);
    $state = [];

    foreach ($stmt->fetchAll() as $row) {
        if ($row["action"] === "lock") {
            $state[(string)$row["area"]] = $row;
        }
    }

    return $state;
}

/**
 * A sentence for the page when an area is locked ("" when it is open). Escape it when printing.
 */
// Used on the project page, the lyrics page and the upload page so the wording is the same everywhere.
function lock_message(int $project_id, string $area): string
{
    $row = lock_state($project_id)[$area] ?? null;

    if ($row === null) {
        return "";
    }

    $what = $area === "lyrics"
        ? "The lyrics are locked: no new revisions can be saved."
        : "Uploads are locked: no new versions can be added and no audio can be deleted.";

    return $what . " Locked by " . (string)$row["by_name"] . " on " . date("Y-m-d H:i", (int)$row["created_at"])
        . ((string)$row["note"] !== "" ? " (" . (string)$row["note"] . ")" : "")
        . ". The project creator can unlock it.";
}

/**
 * Lock or unlock one area. Returns "done", or "nochange" if it was already in that state.
 * Never edits an old row: it adds a new one, and touches the project's last-activity time so
 * the project rises to the top of everyone's list.
 */
// The read and the insert happen inside one locked transaction so two simultaneous presses cannot both 'win'.
function set_project_lock(int $project_id, int $actor_id, string $area, bool $lock, string $note): string
{
    if (!isset(lock_areas()[$area])) {
        return "nochange";
    }

    $pdo = db();
    $pdo->exec("BEGIN IMMEDIATE");

    try {
        // Already in the wanted state? Then there is nothing to record.
        if (area_is_locked($project_id, $area) === $lock) {
            $pdo->exec("ROLLBACK");

            return "nochange";
        }

        $stmt = $pdo->prepare(
            "INSERT INTO project_locks (project_id, area, action, note, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$project_id, $area, $lock ? "lock" : "unlock", $note, $actor_id, time()]);
        touch_activity($project_id, $actor_id);
        $pdo->exec("COMMIT");
    } catch (Throwable $e) {
        $pdo->exec("ROLLBACK");

        throw $e;
    }

    return "done";
}

/**
 * Every lock/unlock row of a project, oldest first, with the person's name. For the History page.
 *
 * @return array<int, array<string, mixed>>
 */
function lock_records(int $project_id): array
{
    $stmt = db()->prepare(
        "SELECT l.*, u.display_name AS by_name
         FROM project_locks l JOIN users u ON u.id = l.created_by
         WHERE l.project_id = ? ORDER BY l.id"
    );
    $stmt->execute([$project_id]);

    return $stmt->fetchAll();
}

/**
 * Which items are approved right now. The key is "version:3" or "lyrics:5"; the value is the
 * newest approval row for that item (with by_name). Items whose newest row is a withdrawal
 * are left out.
 *
 * @return array<string, array<string, mixed>>
 */
// Same 'newest row wins' rule as the locks, but per item (type + number).
function approval_map(int $project_id): array
{
    $stmt = db()->prepare(
        "SELECT a.*, u.display_name AS by_name
         FROM approvals a JOIN users u ON u.id = a.created_by
         WHERE a.project_id = ?
           AND a.id IN (SELECT MAX(id) FROM approvals WHERE project_id = ? GROUP BY item_type, item_number)"
    );
    $stmt->execute([$project_id, $project_id]);
    $map = [];

    foreach ($stmt->fetchAll() as $row) {
        if ($row["action"] === "approve") {
            $map[(string)$row["item_type"] . ":" . (int)$row["item_number"]] = $row;
        }
    }

    return $map;
}

/**
 * Every approval and withdrawal of a project, oldest first, with the person's name. For the History page.
 *
 * @return array<int, array<string, mixed>>
 */
function approval_records(int $project_id): array
{
    $stmt = db()->prepare(
        "SELECT a.*, u.display_name AS by_name
         FROM approvals a JOIN users u ON u.id = a.created_by
         WHERE a.project_id = ? ORDER BY a.id"
    );
    $stmt->execute([$project_id]);

    return $stmt->fetchAll();
}

/**
 * Approve one version or one lyric revision.
 * Returns "approved", "already" (it is approved right now), "missing" (no such item) or
 * "audio_removed" (a version whose audio file was deleted cannot be approved).
 *
 * The fingerprint is taken at this moment: for a version, the SHA-256 recorded when it was
 * uploaded; for lyrics, the SHA-256 of that revision's text. Both are re-checkable later.
 */
function approve_item(int $project_id, int $actor_id, string $type, int $number, string $note): string
{
    $pdo = db();
    $pdo->exec("BEGIN IMMEDIATE");

    try {
        // Find the item and work out its fingerprint. Only these two types exist.
        if ($type === "version") {
            $stmt = $pdo->prepare("SELECT sha256, audio_removed_at FROM versions WHERE project_id = ? AND version_number = ?");
            $stmt->execute([$project_id, $number]);
            $row = $stmt->fetch();

            if (!is_array($row)) {
                $pdo->exec("ROLLBACK");

                return "missing";
            }

            if ($row["audio_removed_at"] !== null) {
                $pdo->exec("ROLLBACK");

                return "audio_removed";
            }

            $fingerprint = (string)$row["sha256"];
        } elseif ($type === "lyrics") {
            $stmt = $pdo->prepare("SELECT body FROM lyric_revisions WHERE project_id = ? AND revision_number = ?");
            $stmt->execute([$project_id, $number]);
            $row = $stmt->fetch();

            if (!is_array($row)) {
                $pdo->exec("ROLLBACK");

                return "missing";
            }

            $fingerprint = hash("sha256", (string)$row["body"]);
        } else {
            $pdo->exec("ROLLBACK");

            return "missing";
        }

        // Already approved right now? Nothing new to record.
        if (isset(approval_map($project_id)[$type . ":" . $number])) {
            $pdo->exec("ROLLBACK");

            return "already";
        }

        $stmt = $pdo->prepare(
            "INSERT INTO approvals (project_id, item_type, item_number, action, note, fingerprint, created_by, created_at)
             VALUES (?, ?, ?, 'approve', ?, ?, ?, ?)"
        );
        $stmt->execute([$project_id, $type, $number, $note, $fingerprint, $actor_id, time()]);
        touch_activity($project_id, $actor_id);
        $pdo->exec("COMMIT");
    } catch (Throwable $e) {
        $pdo->exec("ROLLBACK");

        throw $e;
    }

    return "approved";
}

/**
 * Withdraw an approval. Returns "withdrawn" or "not_approved" (it was not approved right now).
 * The earlier approval row stays; the withdrawal is a new row with its own date, person and note.
 */
function withdraw_approval(int $project_id, int $actor_id, string $type, int $number, string $note): string
{
    $pdo = db();
    $pdo->exec("BEGIN IMMEDIATE");

    try {
        $current = approval_map($project_id)[$type . ":" . $number] ?? null;

        if ($current === null) {
            $pdo->exec("ROLLBACK");

            return "not_approved";
        }

        // Keep the fingerprint of what had been approved, so the withdrawal row refers to the same thing.
        $stmt = $pdo->prepare(
            "INSERT INTO approvals (project_id, item_type, item_number, action, note, fingerprint, created_by, created_at)
             VALUES (?, ?, ?, 'withdraw', ?, ?, ?, ?)"
        );
        $stmt->execute([$project_id, $type, $number, $note, (string)$current["fingerprint"], $actor_id, time()]);
        touch_activity($project_id, $actor_id);
        $pdo->exec("COMMIT");
    } catch (Throwable $e) {
        $pdo->exec("ROLLBACK");

        throw $e;
    }

    return "withdrawn";
}

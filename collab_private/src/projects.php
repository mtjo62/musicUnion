<?php declare(strict_types=1);
/**
 * FILE: src/projects.php  --  PROJECTS AND WHO BELONGS TO THEM
 *
 * PURPOSE
 *   Creating, finding, pausing and deleting projects, and managing the member list.
 *   A "project" is one song and everything about it (versions, lyrics, history).
 *   THE SECURITY RULE: you can only see a project you are a member of, and only its
 *   creator can change who is in it. The membership check lives here, in
 *   find_project_for_user(), so every page that loads a project gets it automatically.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Loaded by app.php. Called from index.php (project list), project_new.php,
 *   project.php (and every page that works on one project, through require_project()),
 *   project_delete.php, history.php, versions pages, lyrics pages, audio.php.
 *
 * WHAT IT CONNECTS TO
 *   Tables projects and project_members (plus users for names). version_file_path()
 *   in versions.php is used when deleting a project's audio files.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

/**
 * Projects and membership. The rule everywhere: you can only see a project
 * you are a member of, and only its creator can change who is in it.
 */

// Create a project and make its creator the first member. The two INSERTs are wrapped in
// a transaction (BEGIN ... COMMIT): either both happen or neither does, so we never end up
// with a project that has no members.
function create_project(int $user_id, string $title, string $note): int
{
    $pdo = db();
    $now = time();

    $pdo->exec("BEGIN IMMEDIATE");

    try {
        // New projects inherit the site-wide storage cap from config (0 means no cap, stored as NULL).
        // A new project starts with the site's default limit (config "default_project_limit_mb"; 0 = none)
        $default_mb = (int)config("default_project_limit_mb", 0);

        $stmt = $pdo->prepare(
            "INSERT INTO projects (title, note, created_by, created_at, last_activity_at, last_activity_by, storage_limit_mb)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$title, $note, $user_id, $now, $now, $user_id, $default_mb > 0 ? $default_mb : null]);
        $project_id = (int)$pdo->lastInsertId();

        // The creator is a member from the start, and has 'viewed' it just now (so it isn't flagged new to them).
        $stmt = $pdo->prepare(
            "INSERT INTO project_members (project_id, user_id, added_at, last_viewed_at) VALUES (?, ?, ?, ?)"
        );
        $stmt->execute([$project_id, $user_id, $now, $now]);

        $pdo->exec("COMMIT");
    // Something went wrong: undo both inserts and rethrow the error so it gets logged.
    } catch (Throwable $e) {
        $pdo->exec("ROLLBACK");

        throw $e;
    }

    return $project_id;
}

/**
 * The project, only if this user is a member (null otherwise, so a stranger
 * can't tell "not yours" from "doesn't exist")
 *
 * @return array<string, mixed>|null
 */
// THE GATEKEEPER. The JOIN on project_members only returns a row if this user is a member.
// A non-member gets null, exactly like a project that doesn't exist, so strangers can't
// probe for which project ids are real. Also fetches the creator's name and this user's
// last_viewed_at for the page.
function find_project_for_user(int $project_id, int $user_id): ?array
{
    $stmt = db()->prepare(
        "SELECT p.*, m.last_viewed_at, u.display_name AS creator_name
         FROM projects p
         JOIN project_members m ON m.project_id = p.id AND m.user_id = ?
         JOIN users u ON u.id = p.created_by
         WHERE p.id = ?"
    );
    $stmt->execute([$user_id, $project_id]);
    $project = $stmt->fetch();

    return is_array($project) ? $project : null;
}

/**
 * Load the project named by ?id= (or the posted id), or stop with a 404.
 * Call this at the top of every project page.
 *
 * @param array<string, mixed> $user
 * @return array<string, mixed>
 */
// Used at the top of every project page: reads ?id= (or the posted id), validates that it
// is only digits (and short), loads the project via the gatekeeper above, or answers 404.
function require_project(array $user, bool $from_post = false): array
{
    $raw = $from_post ? post_string("id") : get_string("id");
    $project = ctype_digit($raw) && strlen($raw) <= 12
        ? find_project_for_user((int)$raw, (int)$user["id"])
        : null;

    if ($project === null) {
        http_response_code(404);
        exit("Not found.");
    }

    return $project;
}

/**
 * @param array<string, mixed> $project
 * @param array<string, mixed> $user
 */
// Is this user the person who created the project? (Creators get extra powers: members, pause, delete.)
function is_creator(array $project, array $user): bool
{
    return (int)$project["created_by"] === (int)$user["id"];
}

/**
 * The user's projects, newest activity first. new_count is how many things other people did
 * since this user last opened the project (0 if never opened: the start page shows "New").
 * It counts the same things the project history lists: versions, removed audio, lyric
 * revisions, people joining, and (step 8) approvals/withdrawals and locks/unlocks.
 *
 * @return array<int, array<string, mixed>>
 */
// The project list for the start page. The big query counts 'new' things per project: versions
// by other people, audio removals by others, lyric revisions by others, and people who joined,
// approvals and locks by others (step 8), all newer than this user's last visit. The seven ? placeholders
// are all the same user id.
function user_projects(int $user_id): array
{
    $stmt = db()->prepare(
        "SELECT p.id, p.title, p.status, p.last_activity_at, p.last_activity_by, m.last_viewed_at,
                u.display_name AS creator_name,
                (SELECT COUNT(*) FROM project_members x WHERE x.project_id = p.id) AS member_count,
                (SELECT COUNT(*) FROM versions v
                   WHERE v.project_id = p.id AND v.uploaded_at > m.last_viewed_at AND v.uploaded_by <> ?)
              + (SELECT COUNT(*) FROM versions v
                   WHERE v.project_id = p.id AND v.audio_removed_at > m.last_viewed_at
                     AND COALESCE(v.audio_removed_by, 0) <> ?)
              + (SELECT COUNT(*) FROM lyric_revisions r
                   WHERE r.project_id = p.id AND r.created_at > m.last_viewed_at AND r.created_by <> ?)
              + (SELECT COUNT(*) FROM project_members j
                   WHERE j.project_id = p.id AND j.added_at > m.last_viewed_at
                     AND j.user_id <> ? AND j.user_id <> p.created_by)
              + (SELECT COUNT(*) FROM approvals a
                   WHERE a.project_id = p.id AND a.created_at > m.last_viewed_at AND a.created_by <> ?)
              + (SELECT COUNT(*) FROM project_locks k
                   WHERE k.project_id = p.id AND k.created_at > m.last_viewed_at AND k.created_by <> ?)
              + (SELECT COUNT(*) FROM tasks tk
                   WHERE tk.project_id = p.id AND tk.created_at > m.last_viewed_at AND tk.created_by <> ?)
              + (SELECT COUNT(*) FROM task_events te
                   WHERE te.project_id = p.id AND te.created_at > m.last_viewed_at AND te.created_by <> ?) AS new_count
         FROM project_members m
         JOIN projects p ON p.id = m.project_id
         JOIN users u ON u.id = p.created_by
         WHERE m.user_id = ?
         ORDER BY p.last_activity_at DESC, p.id DESC"
    );
    $stmt->execute([$user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id]);

    return $stmt->fetchAll();
}

/**
 * @return array<int, array<string, mixed>>
 */
// Everyone in one project (for the member list and the emails).
function project_members(int $project_id): array
{
    $stmt = db()->prepare(
        "SELECT u.id, u.display_name, u.email, m.added_at
         FROM project_members m
         JOIN users u ON u.id = m.user_id
         WHERE m.project_id = ?
         ORDER BY m.added_at, u.display_name COLLATE NOCASE"
    );
    $stmt->execute([$project_id]);

    return $stmt->fetchAll();
}

/**
 * Active accounts not yet in this project
 *
 * @return array<int, array<string, mixed>>
 */
// Accounts that are enabled and not yet in this project (fills the 'add member' drop-down).
function addable_users(int $project_id): array
{
    $stmt = db()->prepare(
        "SELECT id, display_name, email FROM users
         WHERE disabled = 0 AND id NOT IN (SELECT user_id FROM project_members WHERE project_id = ?)
         ORDER BY display_name COLLATE NOCASE"
    );
    $stmt->execute([$project_id]);

    return $stmt->fetchAll();
}

// Add someone to a project; their last_viewed_at starts at 0 so the project shows as New to them.
function add_member(int $project_id, int $user_id, int $actor_id): void
{
    $stmt = db()->prepare(
        "INSERT INTO project_members (project_id, user_id, added_at, last_viewed_at) VALUES (?, ?, ?, 0)"
    );
    $stmt->execute([$project_id, $user_id, time()]);
    touch_activity($project_id, $actor_id);
}

// Remove someone from a project. Their past work stays; they just lose access.
function remove_member(int $project_id, int $user_id): void
{
    $stmt = db()->prepare("DELETE FROM project_members WHERE project_id = ? AND user_id = ?");
    $stmt->execute([$project_id, $user_id]);
}

/**
 * Later steps call this for new versions, lyric revisions and notes
 */
// Mark the project as recently active (moves it to the top of the list). Called whenever something is added.
function touch_activity(int $project_id, int $user_id): void
{
    $stmt = db()->prepare("UPDATE projects SET last_activity_at = ?, last_activity_by = ? WHERE id = ?");
    $stmt->execute([time(), $user_id, $project_id]);
}

// Record that this user just opened the project (this clears their 'new' badge).
function mark_viewed(int $project_id, int $user_id): void
{
    $stmt = db()->prepare("UPDATE project_members SET last_viewed_at = ? WHERE project_id = ? AND user_id = ?");
    $stmt->execute([time(), $project_id, $user_id]);
}

/**
 * Pause is informational: a banner for everyone, and (later) quieter email.
 * It never blocks uploads or edits.
 */
// Pause: stores when, an optional 'until' date and a note. It only shows a banner and delays emails.
function pause_project(int $project_id, string $until, string $note): void
{
    $stmt = db()->prepare(
        "UPDATE projects SET status = 'paused', paused_at = ?, paused_until = ?, pause_note = ? WHERE id = ?"
    );
    $stmt->execute([time(), $until !== "" ? $until : null, $note, $project_id]);
}

// Resume: back to active and clear the pause fields.
function resume_project(int $project_id): void
{
    $stmt = db()->prepare(
        "UPDATE projects SET status = 'active', paused_at = NULL, paused_until = NULL, pause_note = '' WHERE id = ?"
    );
    $stmt->execute([$project_id]);
}

/**
 * A project by id for its creator or the site owner (who may not be a member). Null if neither.
 *
 * @param array<string, mixed> $user
 * @return array<string, mixed>|null
 */
// For deleting a project: allowed for its creator OR the site owner (who may not be a member).
// Returns null for anyone else.
function find_project_for_deletion(int $project_id, array $user): ?array
{
    $stmt = db()->prepare(
        "SELECT p.*, u.display_name AS creator_name FROM projects p JOIN users u ON u.id = p.created_by WHERE p.id = ?"
    );
    $stmt->execute([$project_id]);
    $project = $stmt->fetch();

    if (!is_array($project)) {
        return null;
    }

    return ((int)$project["created_by"] === (int)$user["id"] || $user["role"] === "owner") ? $project : null;
}

/**
 * Delete a project for good: its versions, audio files, lyrics and member list.
 * Files are removed after the database change succeeds.
 *
 * @return int number of audio files that could not be removed from disk
 */
// Permanently delete a project. Order matters: first remember the audio file names, then
// delete the database rows (ON DELETE CASCADE removes versions, lyrics and members with the
// project), and only after that succeeds delete the files from disk. If a file can't be
// removed it is logged and counted, and the count is returned so the page can warn.
function delete_project(int $project_id): int
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT stored_name FROM versions WHERE project_id = ? AND stored_name IS NOT NULL");
    $stmt->execute([$project_id]);
    $files = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $pdo->exec("BEGIN IMMEDIATE");

    try {
        $pdo->prepare("DELETE FROM projects WHERE id = ?")->execute([$project_id]);
        $pdo->exec("COMMIT");
    } catch (Throwable $e) {
        $pdo->exec("ROLLBACK");

        throw $e;
    }

    $left = 0;

    foreach ($files as $name) {
        $path = version_file_path(is_string($name) ? $name : null);

        if ($path !== null && !@unlink($path)) {
            error_log("delete_project: could not remove an audio file of project " . $project_id);
            $left++;
        }
    }

    return $left;
}

// STEP 11a: limits for the project title and note (the same numbers project_new.php has always used).
const PROJECT_TITLE_MAX = 100;
const PROJECT_NOTE_MAX = 1000;

/**
 * Change a project's title and/or note. The old values are kept in project_edits (never deleted), so the
 * History can show what it used to say. Only the creator may call this (project.php checks). It does NOT count as
 * "activity" for the inactive-project rules: fixing a typo isn't working on the song.
 * Call after cleaning and length-checking the text. Returns "saved" or "unchanged".
 *
 * @param array<string, mixed> $project the current row (title, note)
 */
function update_project_details(array $project, int $by, string $title, string $note): string
{
    if ($title === (string)$project["title"] && $note === (string)$project["note"]) {
        return "unchanged";
    }

    $pdo = db();
    $pdo->exec("BEGIN IMMEDIATE");

    try {
        $stmt = $pdo->prepare(
            "INSERT INTO project_edits (project_id, old_title, new_title, old_note, new_note, edited_by, edited_at) VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([(int)$project["id"], (string)$project["title"], $title, (string)$project["note"], $note, $by, time()]);
        $stmt = $pdo->prepare("UPDATE projects SET title = ?, note = ? WHERE id = ?");
        $stmt->execute([$title, $note, (int)$project["id"]]);
        $pdo->exec("COMMIT");
    } catch (Throwable $e) {
        $pdo->exec("ROLLBACK");

        throw $e;
    }

    return "saved";
}

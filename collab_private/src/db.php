<?php declare(strict_types=1);
/**
 * FILE: src/db.php  --  THE DATABASE CONNECTION AND SCHEMA
 *
 * PURPOSE
 *   Opens the SQLite database file and makes sure its tables are up to date.
 *   SQLite stores everything in one file (<data_dir>/app.sqlite); there is no
 *   separate database server to run.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Loaded by app.php. Any code that needs data calls db() to get the connection.
 *
 * WHAT IT CONNECTS TO
 *   Everything that reads or writes data: users.php, projects.php, versions.php,
 *   lyrics.php, history.php, auth.php, notify.php.
 *
 * DATABASE TABLES (see ARCHITECTURE.md for the full picture)
 *   users, invites, login_attempts, projects, project_members, versions,
 *   lyric_revisions. Each numbered migration below adds or changes some of them.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

/**
 * SQLite connection (PDO). Schema changes are numbered migrations, tracked
 * with SQLite's built-in user_version, so later steps just add a new number.
 */
// db() = "give me the database". The first call opens the file and runs any
// missing migrations; every later call in the same request returns the same open
// connection (static $pdo).
function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        // Connection settings: ERRMODE_EXCEPTION = a failed query throws an error rather
        // than quietly returning false; FETCH_ASSOC = rows come back as ["column" => value];
        // EMULATE_PREPARES off = real prepared statements, so values never get glued into
        // the SQL text (this is what stops SQL injection).
        $pdo = new PDO("sqlite:" . (string)config("data_dir") . "/app.sqlite", null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        // foreign_keys ON: SQLite ignores "REFERENCES" rules unless asked. busy_timeout:
        // if another request is writing, wait up to 5 seconds instead of failing at once.
        $pdo->exec("PRAGMA foreign_keys = ON");
        $pdo->exec("PRAGMA busy_timeout = 5000");

        // Bring the schema up to date (see migrate() below).
        migrate($pdo);
    }

    return $pdo;
}

// MIGRATIONS = the list of schema changes, in order. The number is the schema
// version. NEVER edit an old entry once it has shipped; to change the schema, add the
// next number. A fresh install runs all of them; an existing site runs only the ones
// it hasn't seen.
function migrate(PDO $pdo): void
{
    $migrations = [
        // 1: accounts, invitations, and the table that remembers failed login attempts.
        1 => [
            "CREATE TABLE users (
                id            INTEGER PRIMARY KEY AUTOINCREMENT,
                email         TEXT NOT NULL UNIQUE COLLATE NOCASE,
                display_name  TEXT NOT NULL,
                password_hash TEXT NOT NULL,
                role          TEXT NOT NULL DEFAULT 'member' CHECK (role IN ('owner', 'member')),
                disabled      INTEGER NOT NULL DEFAULT 0 CHECK (disabled IN (0, 1)),
                created_at    INTEGER NOT NULL,
                last_login_at INTEGER
            )",
            "CREATE TABLE invites (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                token_hash  TEXT NOT NULL UNIQUE,
                email       TEXT NOT NULL COLLATE NOCASE,
                invited_by  INTEGER NOT NULL REFERENCES users(id),
                created_at  INTEGER NOT NULL,
                expires_at  INTEGER NOT NULL,
                used_at     INTEGER,
                used_by     INTEGER REFERENCES users(id)
            )",
            "CREATE TABLE login_attempts (
                id           INTEGER PRIMARY KEY AUTOINCREMENT,
                bucket       TEXT NOT NULL,
                attempted_at INTEGER NOT NULL
            )",
            "CREATE INDEX idx_login_attempts ON login_attempts (bucket, attempted_at)",
        ],
        // 2: projects and who belongs to which project (last_viewed_at powers the 'new' badges).
        2 => [
            "CREATE TABLE projects (
                id               INTEGER PRIMARY KEY AUTOINCREMENT,
                title            TEXT NOT NULL,
                note             TEXT NOT NULL DEFAULT '',
                created_by       INTEGER NOT NULL REFERENCES users(id),
                created_at       INTEGER NOT NULL,
                status           TEXT NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'paused')),
                paused_at        INTEGER,
                paused_until     TEXT,
                pause_note       TEXT NOT NULL DEFAULT '',
                last_activity_at INTEGER NOT NULL,
                last_activity_by INTEGER REFERENCES users(id)
            )",
            "CREATE TABLE project_members (
                project_id     INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
                user_id        INTEGER NOT NULL REFERENCES users(id),
                added_at       INTEGER NOT NULL,
                last_viewed_at INTEGER NOT NULL DEFAULT 0,
                PRIMARY KEY (project_id, user_id)
            )",
            "CREATE INDEX idx_project_members_user ON project_members (user_id)",
        ],
        // 3: one row per uploaded audio version. stored_name is the random file name on disk; audio_removed_at is set when only the audio file is deleted but the record stays.
        3 => [
            "CREATE TABLE versions (
                id               INTEGER PRIMARY KEY AUTOINCREMENT,
                project_id       INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
                version_number   INTEGER NOT NULL,
                title            TEXT NOT NULL DEFAULT '',
                stage            TEXT NOT NULL DEFAULT 'Other',
                note             TEXT NOT NULL DEFAULT '',
                tempo_key        TEXT NOT NULL DEFAULT '',
                ai_used          INTEGER NOT NULL DEFAULT 0 CHECK (ai_used IN (0, 1)),
                ai_note          TEXT NOT NULL DEFAULT '',
                uploaded_by      INTEGER NOT NULL REFERENCES users(id),
                uploaded_at      INTEGER NOT NULL,
                original_name    TEXT NOT NULL DEFAULT '',
                stored_name      TEXT,
                format           TEXT NOT NULL CHECK (format IN ('wav', 'mp3', 'flac')),
                size_bytes       INTEGER NOT NULL CHECK (size_bytes > 0),
                audio_removed_at INTEGER,
                audio_removed_by INTEGER REFERENCES users(id),
                UNIQUE (project_id, version_number)
            )",
        ],
        4 => [
            // Append-only: a revision is never edited or deleted, so history is always complete
            "CREATE TABLE lyric_revisions (
                id              INTEGER PRIMARY KEY AUTOINCREMENT,
                project_id      INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
                revision_number INTEGER NOT NULL,
                body            TEXT NOT NULL,
                summary         TEXT NOT NULL DEFAULT '',
                created_by      INTEGER NOT NULL REFERENCES users(id),
                created_at      INTEGER NOT NULL,
                UNIQUE (project_id, revision_number)
            )",
        ],
        // 5: optional per-project storage limit.
        5 => [
            // NULL means no per-project limit (the site-wide limit still applies)
            "ALTER TABLE projects ADD COLUMN storage_limit_mb INTEGER CHECK (storage_limit_mb IS NULL OR storage_limit_mb > 0)",
        ],
        // 6: optional per-project list of allowed audio formats.
        6 => [
            // Comma-separated list such as "mp3,flac"; NULL means "use the site's default for projects"
            "ALTER TABLE projects ADD COLUMN allowed_formats TEXT",
        ],
        7 => [
            // Provenance. All optional; old rows get blanks. source_version_number points at another
            // version of the same project (record rows are never removed, so numbers stay valid).
            "ALTER TABLE versions ADD COLUMN ai_tool TEXT NOT NULL DEFAULT ''",
            "ALTER TABLE versions ADD COLUMN ai_prompt TEXT NOT NULL DEFAULT ''",
            "ALTER TABLE versions ADD COLUMN source_version_number INTEGER",
            "ALTER TABLE versions ADD COLUMN sha256 TEXT NOT NULL DEFAULT ''",
            "ALTER TABLE lyric_revisions ADD COLUMN ai_assisted INTEGER NOT NULL DEFAULT 0 CHECK (ai_assisted IN (0, 1))",
            "ALTER TABLE lyric_revisions ADD COLUMN ai_tool TEXT NOT NULL DEFAULT ''",
        ],
        8 => [
            // Email digests. Everyone starts opted in (it only matters once SMTP is set up).
            // Existing members start "emailed up to now", so installing this never mails old news.
            "ALTER TABLE users ADD COLUMN email_notify INTEGER NOT NULL DEFAULT 1 CHECK (email_notify IN (0, 1))",
            "ALTER TABLE project_members ADD COLUMN last_notified_at INTEGER NOT NULL DEFAULT 0",
            "UPDATE project_members SET last_notified_at = CAST(strftime('%s', 'now') AS INTEGER)",
        ],
        9 => [
            // Changing a password ends every other login for that person (sessions older than this are refused)
            "ALTER TABLE users ADD COLUMN password_changed_at INTEGER NOT NULL DEFAULT 0",
        ],
        10 => [
            // Step 8: approvals and locks. Both tables are APPEND-ONLY: a withdrawal or an unlock is a
            // new row, never a change to an old one, so the history can always show exactly what happened.
            // An approval points at a version number or a lyric revision number of the same project
            // (those rows are never removed, so the numbers stay valid). 'fingerprint' is the SHA-256
            // of the approved file (versions) or of the approved lyric text (lyrics) at that moment.
            // The CURRENT state of an item is simply its newest row (highest id).
            "CREATE TABLE approvals (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                project_id  INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
                item_type   TEXT NOT NULL CHECK (item_type IN ('version', 'lyrics')),
                item_number INTEGER NOT NULL,
                action      TEXT NOT NULL CHECK (action IN ('approve', 'withdraw')),
                note        TEXT NOT NULL DEFAULT '',
                fingerprint TEXT NOT NULL DEFAULT '',
                created_by  INTEGER NOT NULL REFERENCES users(id),
                created_at  INTEGER NOT NULL
            )",
            "CREATE INDEX idx_approvals_item ON approvals (project_id, item_type, item_number)",
            // A lock stops new lyric revisions ('lyrics') or new uploads and audio deletion ('uploads').
            // Same rule: the newest row for a project and area says whether it is locked right now.
            "CREATE TABLE project_locks (
                id         INTEGER PRIMARY KEY AUTOINCREMENT,
                project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
                area       TEXT NOT NULL CHECK (area IN ('lyrics', 'uploads')),
                action     TEXT NOT NULL CHECK (action IN ('lock', 'unlock')),
                note       TEXT NOT NULL DEFAULT '',
                created_by INTEGER NOT NULL REFERENCES users(id),
                created_at INTEGER NOT NULL
            )",
            "CREATE INDEX idx_project_locks ON project_locks (project_id, area)",
        ],
        11 => [
            // Step 9: the project archive (zip) on the delete page. We only remember WHEN it was last requested
            // and BY WHOM, so the page can say "last requested on ... by ...". (The app can't know whether the
            // browser finished the download, so the wording says 'requested'.) No foreign key: the note is informational.
            "ALTER TABLE projects ADD COLUMN archive_at INTEGER",
            "ALTER TABLE projects ADD COLUMN archive_by INTEGER",
        ],
        12 => [
            // Step 10: tasks. A task is written once (never edited). Marking it done or reopening it is a NEW row in
            // task_events, so the history shows who did what and when. A task's current state is its newest event
            // (no events = open). due_date is 'YYYY-MM-DD' or NULL. assigned_to / created_by point at users.
            "CREATE TABLE tasks (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                project_id  INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
                title       TEXT NOT NULL,
                note        TEXT NOT NULL DEFAULT '',
                due_date    TEXT,
                assigned_to INTEGER NOT NULL REFERENCES users(id),
                created_by  INTEGER NOT NULL REFERENCES users(id),
                created_at  INTEGER NOT NULL
            )",
            "CREATE INDEX idx_tasks_project ON tasks (project_id)",
            "CREATE INDEX idx_tasks_assignee ON tasks (assigned_to)",
            "CREATE TABLE task_events (
                id         INTEGER PRIMARY KEY AUTOINCREMENT,
                task_id    INTEGER NOT NULL REFERENCES tasks(id) ON DELETE CASCADE,
                project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
                action     TEXT NOT NULL CHECK (action IN ('done', 'reopen')),
                created_by INTEGER NOT NULL REFERENCES users(id),
                created_at INTEGER NOT NULL
            )",
            "CREATE INDEX idx_task_events_task ON task_events (task_id)",
        ],
        13 => [
            // Step 10b: a record of every time someone was made an owner (action 'grant') or had owner rights
            // removed ('revoke'), and by whom. Append-only, like the other records. The CURRENT role stays in
            // users.role; this table only tells the story. user_id is the person affected, changed_by the owner who did it.
            "CREATE TABLE role_changes (
                id         INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id    INTEGER NOT NULL REFERENCES users(id),
                action     TEXT NOT NULL CHECK (action IN ('grant', 'revoke')),
                changed_by INTEGER NOT NULL REFERENCES users(id),
                created_at INTEGER NOT NULL
            )",
        ],
        14 => [
            // Step 11a: a record of every edit to a project's title or note (append-only). The CURRENT title/note stay
            // in projects.title / projects.note; this table keeps what they were before, who changed them and when,
            // so the History can say "Alice renamed the project from X to Y".
            "CREATE TABLE project_edits (
                id         INTEGER PRIMARY KEY AUTOINCREMENT,
                project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
                old_title  TEXT NOT NULL,
                new_title  TEXT NOT NULL,
                old_note   TEXT NOT NULL,
                new_note   TEXT NOT NULL,
                edited_by  INTEGER NOT NULL REFERENCES users(id),
                edited_at  INTEGER NOT NULL
            )",
            "CREATE INDEX idx_project_edits_project ON project_edits (project_id)",
            // Step 11c: when an owner last emailed a project's manager about storage, and who pressed the button.
            // Shown next to the owner's banner so the same warning isn't sent twice by accident.
            "ALTER TABLE projects ADD COLUMN storage_alert_at INTEGER",
            "ALTER TABLE projects ADD COLUMN storage_alert_by INTEGER",
        ],
        15 => [
            // Step 11d: a project's manager can ask the site's owners for more space (append-only). A request counts as
            // OPEN while the project's limit is still what it was when the request was made (limit_mb_at_request;
            // 0 = no limit then) and it is under 30 days old. Changing the limit therefore closes it, with no extra buttons.
            "CREATE TABLE storage_requests (
                id                 INTEGER PRIMARY KEY AUTOINCREMENT,
                project_id         INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
                requested_by       INTEGER NOT NULL REFERENCES users(id),
                limit_mb_at_request INTEGER NOT NULL,
                message            TEXT NOT NULL,
                created_at         INTEGER NOT NULL
            )",
            "CREATE INDEX idx_storage_requests_project ON storage_requests (project_id, created_at)",
        ],
        16 => [
            // Step 12: inactive-project stages. Each time a site owner presses a stage button (send notice, lock, send final
            // notice) one row is added (append-only). A row only counts while the project has had no activity since it was
            // made, so any real activity quietly ends the wind-down. 'emailed' = how many members were emailed (0 if email is off).
            "CREATE TABLE winddown_events (
                id         INTEGER PRIMARY KEY AUTOINCREMENT,
                project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
                stage      TEXT NOT NULL CHECK (stage IN ('notice', 'locked', 'final')),
                created_by INTEGER NOT NULL REFERENCES users(id),
                emailed    INTEGER NOT NULL DEFAULT 0,
                created_at INTEGER NOT NULL
            )",
            "CREATE INDEX idx_winddown_project ON winddown_events (project_id, stage)",
        ],
        17 => [
            // Step 13: re-attaching a missing audio file. Append-only record of each repair: who put the original file back,
            // when, and its SHA-256 (which had to match the fingerprint recorded when it was first uploaded).
            "CREATE TABLE audio_reattach (
                id         INTEGER PRIMARY KEY AUTOINCREMENT,
                project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
                version_id INTEGER NOT NULL REFERENCES versions(id) ON DELETE CASCADE,
                created_by INTEGER NOT NULL REFERENCES users(id),
                sha256     TEXT NOT NULL,
                size_bytes INTEGER NOT NULL,
                created_at INTEGER NOT NULL
            )",
            "CREATE INDEX idx_audio_reattach_project ON audio_reattach (project_id)",
        ],
        18 => [
            // Step 13b: versions uploaded before fingerprints were recorded can only be checked by size and file name.
            // verified = 1: the SHA-256 matched the one recorded at upload. verified = 0: only size and name were checked (the History says so).
            "ALTER TABLE audio_reattach ADD COLUMN verified INTEGER NOT NULL DEFAULT 1",
        ],
        // 19: step 14, password reset links. Only the SHA-256 hash of each link's secret is stored. created_by is NULL when the person asked for
        // the link themselves by email, or the owner's id when an owner made it on the People page. used_at = the password was changed with it;
        // replaced_at = a newer link for the same person made this one useless. Rows are never deleted: they are the record of who reset what, when.
        19 => [
            "CREATE TABLE password_resets (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id     INTEGER NOT NULL REFERENCES users(id),
                token_hash  TEXT NOT NULL UNIQUE,
                created_by  INTEGER REFERENCES users(id),
                created_at  INTEGER NOT NULL,
                expires_at  INTEGER NOT NULL,
                used_at     INTEGER,
                replaced_at INTEGER
            )",
            "CREATE INDEX idx_password_resets_user ON password_resets (user_id)",
        ],
    ];

    // Read the schema version this database is currently at. PRAGMA user_version is
    // a free number slot SQLite keeps inside the file for exactly this purpose.
    $current = (int)$pdo->query("PRAGMA user_version")->fetchColumn();

    // Run every migration newer than the current version, in order.
    foreach ($migrations as $version => $statements) {
        if ($version <= $current) {
            continue;
        }

        // A migration is wrapped in a transaction (all-or-nothing). BEGIN IMMEDIATE grabs
        // the write lock first so two simultaneous visitors cannot both run the same migration.
        // IMMEDIATE takes the write lock first, so two requests can't run the same migration
        $pdo->exec("BEGIN IMMEDIATE");

        try {
            // Re-check inside the lock: another request may have finished this migration while we waited.
            if ((int)$pdo->query("PRAGMA user_version")->fetchColumn() < $version) {
                foreach ($statements as $sql) {
                    $pdo->exec($sql);
                }

                // Record the new schema version only if every statement succeeded.
                $pdo->exec("PRAGMA user_version = " . (int)$version);
            }

            $pdo->exec("COMMIT");
        // If anything failed, undo the whole migration and rethrow so the error is logged.
        } catch (Throwable $e) {
            $pdo->exec("ROLLBACK");

            throw $e;
        }
    }
}

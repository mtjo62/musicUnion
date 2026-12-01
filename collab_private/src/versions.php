<?php declare(strict_types=1);
/**
 * FILE: src/versions.php  --  AUDIO VERSIONS, UPLOADS AND STORAGE LIMITS
 *
 * PURPOSE
 *   Everything about the audio side of a project: the list of versions, which file
 *   formats are allowed, size limits (per file, per project, whole site), checking
 *   that an uploaded file is really audio, saving the record, deleting just the audio,
 *   and the helpers that audio.php uses to stream a file in pieces.
 *   RULES: each version is a new row and a new file; nothing is overwritten. Files
 *   live in <data_dir>/audio under random names and are only ever served by audio.php
 *   after it checks the visitor is a member of that project.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Loaded by app.php. Used by version_new.php (upload), version_delete.php,
 *   audio.php (streaming), project.php (list), storage.php (owner's usage report),
 *   history.php (events), projects.php (delete files), export.php.
 *
 * WHAT IT CONNECTS TO
 *   Table versions (plus users and projects), the audio folder on disk, ini_bytes()
 *   and format_bytes() from helpers.php, and PHP's own upload limits.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

/**
 * Versions: one audio file per version, never overwritten. Files live in the
 * private data folder under random names and are served only through audio.php,
 * which checks project membership first.
 */

// Map a file format to the 'Content-Type' the browser's audio player needs.
function audio_mime(string $format): string
{
    $map = ["wav" => "audio/wav", "mp3" => "audio/mpeg", "flac" => "audio/flac"];

    return $map[$format] ?? "application/octet-stream";
}

/**
 * Every format the app understands
 *
 * @return array<int, string>
 */
// The three formats the app understands. To support another one you'd add it here, in audio_mime() and in detect_audio_format().
function supported_formats(): array
{
    return ["wav", "mp3", "flac"];
}

/**
 * Turn a setting (a list, or a comma-separated string) into known formats, in the standard
 * order. Unknown names and non-text entries are ignored.
 *
 * @param mixed $value
 * @return array<int, string>
 */
// Turn a setting (an array like ['mp3','flac'] or a string 'mp3,flac') into a clean list of known formats, in standard order. Junk is dropped.
function parse_format_list($value): array
{
    if (is_string($value)) {
        $value = explode(",", $value);
    }

    if (!is_array($value)) {
        return [];
    }

    $given = array_map(static fn($x) => is_string($x) ? strtolower(trim($x)) : "", $value);

    return array_values(array_filter(supported_formats(), static fn(string $f): bool => in_array($f, $given, true)));
}

/**
 * The most the site will take (config "allowed_formats"). A host short on space can set
 * ["mp3", "flac"]. Unknown or empty settings fall back to every format. Audio already
 * uploaded is never affected.
 *
 * @return array<int, string>
 */
// SITE level: config 'allowed_formats' is the outer limit. If it is missing or empty, everything is allowed.
function site_allowed_formats(): array
{
    $allowed = parse_format_list(config("allowed_formats", supported_formats()));

    return $allowed === [] ? supported_formats() : $allowed;
}

/**
 * What a NEW project accepts until its creator changes it (config "default_project_formats"),
 * always within what the site allows
 *
 * @return array<int, string>
 */
// PROJECT default: what a brand-new project accepts, always inside the site's list.
function default_project_formats(): array
{
    $site = site_allowed_formats();
    $default = array_values(array_intersect(parse_format_list(config("default_project_formats", $site)), $site));

    return $default === [] ? $site : $default;
}

/**
 * What this project accepts for new uploads: the creator's choice (or the default if they
 * never made one), limited to what the site allows. If the two don't overlap (the host later
 * switched a format off), the site's list is used so uploads never become impossible.
 *
 * @param array<string, mixed> $project
 * @return array<int, string>
 */
// PROJECT level: the creator's own choice, or the default; never wider than the site's list. If the two don't overlap, the site list is used so uploads can't become impossible.
function project_allowed_formats(array $project): array
{
    $raw = $project["allowed_formats"] ?? null;

    if (!is_string($raw)) {
        return default_project_formats();
    }

    $site = site_allowed_formats();
    $chosen = array_values(array_intersect(parse_format_list($raw), $site));

    return $chosen === [] ? $site : $chosen;
}

/**
 * @param array<int, string> $formats
 */
// Save the creator's chosen formats for a project (stored as a comma-separated text like 'mp3,flac').
function set_project_formats(int $project_id, array $formats): void
{
    $stmt = db()->prepare("UPDATE projects SET allowed_formats = ? WHERE id = ?");
    $stmt->execute([implode(",", parse_format_list($formats)), $project_id]);
}

/**
 * "WAV, MP3 and FLAC"
 *
 * @param array<int, string> $formats
 */
// Make a friendly sentence fragment: 'WAV, MP3 and FLAC'.
function format_list(array $formats): string
{
    $names = array_map("strtoupper", $formats);

    if (count($names) <= 1) {
        return implode("", $names);
    }

    $last = array_pop($names);

    return implode(", ", $names) . " and " . $last;
}

/**
 * @return array<int, string>
 */
// The choices in the 'Stage' drop-down on the upload form.
function stage_options(): array
{
    return ["Idea", "Demo", "Tracking", "AI generation", "Stem prep", "Rough mix", "Mix", "Master", "Other"];
}

/**
 * Largest file we will accept: the smaller of our own setting and what PHP will let through
 */
// Largest single upload allowed = the smallest of: our config max_upload_mb, PHP's
// upload_max_filesize and PHP's post_max_size (minus 256 KB of room for the other form fields).
function max_upload_bytes(): int
{
    $limit = max(1, (int)config("max_upload_mb", 60)) * 1048576;
    $upload = ini_bytes("upload_max_filesize");
    $post = ini_bytes("post_max_size");

    if ($upload > 0) {
        $limit = min($limit, $upload);
    }

    if ($post > 0) {
        // The whole request carries the form fields as well as the file
        $limit = min($limit, max(0, $post - 262144));
    }

    return $limit;
}

// Whole-site storage cap in bytes (config storage_limit_mb, default 8000 MB).
function storage_limit_bytes(): int
{
    return max(1, (int)config("storage_limit_mb", 8000)) * 1048576;
}

// Percentage used, capped at 100, for the usage bar.
function storage_percent(int $used, int $limit): int
{
    return $limit > 0 ? (int)min(100, intdiv($used * 100, $limit)) : 100;
}

// Total bytes of audio still stored on the whole site (removed audio no longer counts).
function storage_used_bytes(): int
{
    return (int)db()->query("SELECT COALESCE(SUM(size_bytes), 0) FROM versions WHERE audio_removed_at IS NULL")
        ->fetchColumn();
}

/**
 * Audio currently stored for one project
 */
// Total bytes of audio still stored in one project.
function project_storage_bytes(int $project_id): int
{
    $stmt = db()->prepare(
        "SELECT COALESCE(SUM(size_bytes), 0) FROM versions WHERE project_id = ? AND audio_removed_at IS NULL"
    );
    $stmt->execute([$project_id]);

    return (int)$stmt->fetchColumn();
}

/**
 * A project's own limit in bytes, or 0 when it has none
 *
 * @param array<string, mixed> $project
 */
// One project's own cap in bytes, or 0 when it has none.
function project_limit_bytes(array $project): int
{
    $mb = $project["storage_limit_mb"] ?? null;

    return $mb === null ? 0 : max(0, (int)$mb) * 1048576;
}

/**
 * Parse the limit field: blank means no limit (null); otherwise whole megabytes.
 *
 * @return array{0: int|null, 1: string} [value, error message]
 */
// Check the 'storage limit' text box: blank = no limit; otherwise whole megabytes. Returns [value, error message].
function parse_limit_mb(string $raw): array
{
    $raw = trim($raw);

    if ($raw === "") {
        return [null, ""];
    }

    if (preg_match('/^\d{1,7}$/', $raw) !== 1 || (int)$raw < 1 || (int)$raw > 1000000) {
        return [null, "Enter the limit as whole megabytes between 1 and 1000000, or leave it blank for no limit."];
    }

    return [(int)$raw, ""];
}

// Save a project's cap (null removes it).
function set_project_limit(int $project_id, ?int $mb): void
{
    $stmt = db()->prepare("UPDATE projects SET storage_limit_mb = ? WHERE id = ?");
    $stmt->execute([$mb, $project_id]);
}

/**
 * Who has uploaded how much to one project (audio still stored), biggest first
 *
 * @return array<int, array<string, mixed>>
 */
// Usage report: who uploaded how much into one project.
function storage_by_person(int $project_id): array
{
    $stmt = db()->prepare(
        "SELECT u.display_name, COUNT(*) AS files, SUM(v.size_bytes) AS bytes
         FROM versions v JOIN users u ON u.id = v.uploaded_by
         WHERE v.project_id = ? AND v.audio_removed_at IS NULL
         GROUP BY v.uploaded_by
         ORDER BY bytes DESC, u.display_name COLLATE NOCASE"
    );
    $stmt->execute([$project_id]);

    return $stmt->fetchAll();
}

/**
 * The biggest files still stored in one project
 *
 * @return array<int, array<string, mixed>>
 */
// Usage report: a project's biggest files (candidates to delete when space is short).
function largest_versions(int $project_id, int $count): array
{
    $stmt = db()->prepare(
        "SELECT v.id, v.version_number, v.title, v.format, v.size_bytes, v.uploaded_at, v.uploaded_by,
                v.audio_removed_at, u.display_name AS uploader_name
         FROM versions v JOIN users u ON u.id = v.uploaded_by
         WHERE v.project_id = ? AND v.audio_removed_at IS NULL
         ORDER BY v.size_bytes DESC, v.id DESC
         LIMIT " . max(1, $count)
    );
    $stmt->execute([$project_id]);

    return $stmt->fetchAll();
}

/**
 * Site-wide, for the owner: usage per project
 *
 * @return array<int, array<string, mixed>>
 */
// Owner's Storage page: usage per project, whole site.
function site_storage_by_project(): array
{
    return db()->query(
        "SELECT p.id, p.title, p.storage_limit_mb, u.display_name AS creator_name,
                COUNT(v.id) AS files, COALESCE(SUM(v.size_bytes), 0) AS bytes
         FROM projects p
         JOIN users u ON u.id = p.created_by
         LEFT JOIN versions v ON v.project_id = p.id AND v.audio_removed_at IS NULL
         GROUP BY p.id
         ORDER BY bytes DESC, p.title COLLATE NOCASE"
    )->fetchAll();
}

/**
 * Site-wide, for the owner: usage per uploader
 *
 * @return array<int, array<string, mixed>>
 */
// Owner's Storage page: usage per uploader, whole site.
function site_storage_by_person(): array
{
    return db()->query(
        "SELECT u.display_name, COUNT(*) AS files, SUM(v.size_bytes) AS bytes
         FROM versions v JOIN users u ON u.id = v.uploaded_by
         WHERE v.audio_removed_at IS NULL
         GROUP BY v.uploaded_by
         ORDER BY bytes DESC, u.display_name COLLATE NOCASE"
    )->fetchAll();
}

/**
 * The folder for audio files, created on first use and closed to the web as a second line of defence
 */
// Return the audio folder, creating it if needed. It also drops a deny-all .htaccess
// inside, a second lock in case someone ever points the web server at the data folder.
function audio_dir(): string
{
    $dir = (string)config("data_dir") . "/audio";

    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException("Cannot create the audio folder.");
    }

    $guard = $dir . "/.htaccess";

    if (!is_file($guard)) {
        @file_put_contents(
            $guard,
            "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\n    Order deny,allow\n    Deny from all\n</IfModule>\n"
        );
    }

    return $dir;
}

/**
 * Full path of a stored file, or null if the name is malformed or the file is gone.
 * The strict pattern means a database value can never point outside the audio folder.
 */
// Turn a stored name into a real file path. The name must match exactly 32 hex characters plus
// .wav/.mp3/.flac, so a corrupted database value can never point outside the audio folder.
function version_file_path(?string $stored): ?string
{
    if ($stored === null || preg_match('/^[a-f0-9]{32}\.(wav|mp3|flac)$/', $stored) !== 1) {
        return null;
    }

    $path = audio_dir() . "/" . $stored;

    return is_file($path) ? $path : null;
}

/**
 * What the file really is, judged by its first bytes (not by its name)
 */
// Decide what a file REALLY is from its first bytes ('magic numbers'), not from its name:
// WAV starts RIFF....WAVE, FLAC starts fLaC, MP3 starts ID3 or an 0xFF 0xEx frame header.
// Stops someone uploading a renamed non-audio file.
function detect_audio_format(string $path): ?string
{
    $handle = @fopen($path, "rb");

    if ($handle === false) {
        return null;
    }

    $head = fread($handle, 12);
    fclose($handle);

    if (!is_string($head) || strlen($head) < 4) {
        return null;
    }

    if (strlen($head) >= 12 && substr($head, 0, 4) === "RIFF" && substr($head, 8, 4) === "WAVE") {
        return "wav";
    }

    if (substr($head, 0, 4) === "fLaC") {
        return "flac";
    }

    if (substr($head, 0, 3) === "ID3" || (ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0)) {
        return "mp3";
    }

    return null;
}

// Turn PHP's numeric upload error code into a message a person can act on.
function upload_error_message(int $code): string
{
    switch ($code) {
        case UPLOAD_ERR_NO_FILE:
            return "Choose an audio file to upload.";
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return "That file is larger than the server accepts (" . format_bytes(max_upload_bytes()) . " per file).";
        case UPLOAD_ERR_PARTIAL:
            return "The upload was interrupted. Try again.";
        default:
            error_log("Upload failed with PHP error code " . $code);

            return "The server could not store the upload. Try again, and tell the site owner if it keeps happening.";
    }
}

/**
 * Parse an HTTP Range header for a file of $size bytes.
 *
 * @return array{0: int, 1: int}|false|null [start, end] inclusive; false if unsatisfiable (416);
 *                                           null if absent or not understood (send the whole file)
 */
// Understand an HTTP Range request ('give me bytes 1000-2000'), which is how browsers play and
// seek inside audio without downloading everything. Returns [start, end], false when the range
// is impossible (answer 416), or null when absent/unusable (send the whole file).
function parse_byte_range(string $header, int $size)
{
    if ($header === "" || $size <= 0) {
        return null;
    }

    // One range only; multiple ranges ("0-1,5-6") do not match and get the whole file
    if (preg_match('/^bytes=(\d{0,15})-(\d{0,15})$/', trim($header), $m) !== 1) {
        return null;
    }

    if ($m[1] === "" && $m[2] === "") {
        return null;
    }

    if ($m[1] === "") {
        // Suffix range: the last N bytes
        $length = (int)$m[2];

        if ($length <= 0) {
            return false;
        }

        return [max(0, $size - $length), $size - 1];
    }

    $start = (int)$m[1];

    if ($start >= $size) {
        return false;
    }

    $end = $m[2] === "" ? $size - 1 : min((int)$m[2], $size - 1);

    return $end < $start ? null : [$start, $end];
}

/**
 * A safe download name such as My-Song_v3_rough-mix.wav (ASCII only)
 *
 * @param array<string, mixed> $version
 */
// Make a safe file name for downloads, e.g. My-Song_v3_rough-mix.wav (only letters, digits, - and _).
function download_name(array $version, string $project_title): string
{
    $slug = static function (string $text): string {
        return trim((string)preg_replace('/[^A-Za-z0-9]+/', "-", $text), "-");
    };

    $parts = [$slug($project_title) ?: "song", "v" . (int)$version["version_number"]];
    $title = $slug((string)$version["title"]);

    if ($title !== "") {
        $parts[] = $title;
    }

    return implode("_", $parts) . "." . (string)$version["format"];
}

/**
 * Newest first
 *
 * @return array<int, array<string, mixed>>
 */
// All versions of a project, newest first, with uploader and (if audio was removed) remover names.
function list_versions(int $project_id): array
{
    $stmt = db()->prepare(
        "SELECT v.*, u.display_name AS uploader_name, r.display_name AS removed_by_name
         FROM versions v
         JOIN users u ON u.id = v.uploaded_by
         LEFT JOIN users r ON r.id = v.audio_removed_by
         WHERE v.project_id = ?
         ORDER BY v.version_number DESC"
    );
    $stmt->execute([$project_id]);

    return $stmt->fetchAll();
}

/**
 * The version, only if this user is a member of its project
 *
 * @return array<string, mixed>|null
 */
// One version by id, only if the user is a member of its project (the JOIN on
// project_members is the access check, same idea as find_project_for_user).
function find_version_for_user(int $version_id, int $user_id): ?array
{
    $stmt = db()->prepare(
        "SELECT v.*, p.title AS project_title, p.created_by AS project_creator, u.display_name AS uploader_name
         FROM versions v
         JOIN projects p ON p.id = v.project_id
         JOIN project_members m ON m.project_id = p.id AND m.user_id = ?
         JOIN users u ON u.id = v.uploaded_by
         WHERE v.id = ?"
    );
    $stmt->execute([$user_id, $version_id]);
    $version = $stmt->fetch();

    return is_array($version) ? $version : null;
}

/**
 * The uploader can delete their own audio, and the project creator can delete anyone's
 *
 * @param array<string, mixed> $version
 */
// Who may delete the audio: the uploader, or the project creator. Already-removed audio can't be deleted again.
function can_delete_audio(array $version, int $user_id, int $project_creator_id): bool
{
    return $version["audio_removed_at"] === null
        && ((int)$version["uploaded_by"] === $user_id || $project_creator_id === $user_id);
}

/**
 * @param array<string, mixed> $f title, stage, note, tempo_key, ai_used, ai_note, original_name,
 *                                stored_name, format, size_bytes; optional: ai_tool, ai_prompt,
 *                                source_version_number, sha256
 */
// Insert the version record. The number is MAX+1 inside a locked transaction so two simultaneous
// uploads can't get the same number (also protected by the UNIQUE rule in the table). The project's
// last-activity is bumped in the same transaction.
function create_version(int $project_id, int $user_id, array $f): int
{
    $pdo = db();
    $now = time();

    // The lock makes the version number safe when two people upload at once
    $pdo->exec("BEGIN IMMEDIATE");

    try {
        // STEP 8 (locks): checked INSIDE the transaction so a lock pressed while a file was uploading
        // still wins. The catch below rolls back and passes the exception on; version_new.php deletes the
        // stored file and tells the person. (See src/approvals.php.)
        if (area_is_locked($project_id, "uploads")) {
            throw new ProjectLockedException("uploads");
        }

        $stmt = $pdo->prepare("SELECT COALESCE(MAX(version_number), 0) + 1 FROM versions WHERE project_id = ?");
        $stmt->execute([$project_id]);
        $number = (int)$stmt->fetchColumn();

        $stmt = $pdo->prepare(
            "INSERT INTO versions (project_id, version_number, title, stage, note, tempo_key, ai_used, ai_note,
                                   ai_tool, ai_prompt, source_version_number, sha256,
                                   uploaded_by, uploaded_at, original_name, stored_name, format, size_bytes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $project_id, $number, $f["title"], $f["stage"], $f["note"], $f["tempo_key"],
            $f["ai_used"] ? 1 : 0, $f["ai_note"],
            (string)($f["ai_tool"] ?? ""), (string)($f["ai_prompt"] ?? ""),
            $f["source_version_number"] ?? null, (string)($f["sha256"] ?? ""),
            $user_id, $now,
            $f["original_name"], $f["stored_name"], $f["format"], $f["size_bytes"],
        ]);
        $version_id = (int)$pdo->lastInsertId();

        $stmt = $pdo->prepare("UPDATE projects SET last_activity_at = ?, last_activity_by = ? WHERE id = ?");
        $stmt->execute([$now, $user_id, $project_id]);

        $pdo->exec("COMMIT");
    } catch (Throwable $e) {
        $pdo->exec("ROLLBACK");

        throw $e;
    }

    return $version_id;
}

// Delete only the audio file: first mark it removed in the database (and blank stored_name), then
// delete the file from disk. If the disk delete fails we only have a stray file, never a record pointing
// at a missing file. The version's record stays forever (that is the history).
/**
 * Delete the audio file but keep the record. The database is updated first, so a
 * failure can leave an unused file behind but never a version pointing at nothing.
 */
function remove_version_audio(int $version_id, int $actor_id): void
{
    $stmt = db()->prepare("SELECT stored_name, project_id FROM versions WHERE id = ? AND audio_removed_at IS NULL");
    $stmt->execute([$version_id]);
    $found = $stmt->fetch();

    if (!is_array($found) || !is_string($found["stored_name"])) {
        return;
    }

    $stored = $found["stored_name"];

    // STEP 8 (locks): while uploads are locked the audio files are frozen, so approved files can't
    // disappear. version_delete.php catches this and explains. (Not in a transaction: deleting is
    // rare and the worst case of a lock pressed in the same instant is one delete getting through.)
    if (area_is_locked((int)$found["project_id"], "uploads")) {
        throw new ProjectLockedException("uploads");
    }

    $stmt = db()->prepare(
        "UPDATE versions SET audio_removed_at = ?, audio_removed_by = ?, stored_name = NULL
         WHERE id = ? AND audio_removed_at IS NULL"
    );
    $stmt->execute([time(), $actor_id, $version_id]);

    if ($stmt->rowCount() === 1) {
        $path = version_file_path($stored);

        if ($path !== null && !@unlink($path)) {
            error_log("Could not delete audio file for version " . $version_id);
        }
    }
}

/**
 * Does this project have a version with that number? (used to check "made from")
 */
// Does version number N exist in this project? Used to validate the 'made from version...' field.
function version_number_exists(int $project_id, int $number): bool
{
    $stmt = db()->prepare("SELECT 1 FROM versions WHERE project_id = ? AND version_number = ?");
    $stmt->execute([$project_id, $number]);

    return $stmt->fetchColumn() !== false;
}

/**
 * Fingerprint of a stored file, or "" if it can't be read
 */
// SHA-256 fingerprint of a file (shown in history; proves a file hasn't changed). '' if unreadable.
function file_sha256(string $path): string
{
    $hash = @hash_file("sha256", $path);

    return is_string($hash) ? $hash : "";
}

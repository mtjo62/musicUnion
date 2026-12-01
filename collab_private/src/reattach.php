<?php declare(strict_types=1);
/**
 * FILE: src/reattach.php  --  FIND MISSING AUDIO FILES, AND PUT THE ORIGINAL BACK (step 13)
 *
 * PURPOSE
 *   Every version keeps a SHA-256 fingerprint of its audio, taken when it was uploaded. If an audio file goes missing from
 *   the server for a reason outside the app (a host clean-up, a folder deleted by mistake, a restore), the version's record
 *   is still there but there is nothing to play. This file:
 *     - finds versions whose file is missing (but whose audio was NOT deliberately removed in the app),
 *     - lets the uploader or the project creator upload the ORIGINAL file again. It is accepted only if its size and SHA-256
 *       match what was recorded, so a wrong or changed file is refused, and it is saved under the version's own stored name,
 *     - keeps a record of each repair (table audio_reattach) which the project history shows.
 *   It works even while uploads are locked: it restores an existing file, it does not add a new version.
 *   Audio that someone removed on purpose ("Delete audio") can't be re-attached: that was a decision, not an accident.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Loaded by app.php. Used by version_reattach.php (the upload page), files_check.php (owner's list), project.php (the
 *   "file is missing" line), index.php (owner's banner), history.php (the record).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

/**
 * Is this version's audio file expected to exist but is not on disk? ($v needs stored_name and audio_removed_at.)
 *
 * @param array<string, mixed> $v
 */
function audio_file_missing(array $v): bool
{
    return $v["audio_removed_at"] === null
        && is_string($v["stored_name"]) && $v["stored_name"] !== ""
        && version_file_path($v["stored_name"]) === null;
}

/**
 * Every version on the site whose audio file is missing, with its project and uploader. For the owner's Files page and banner.
 *
 * @return array<int, array<string, mixed>>
 */
function missing_audio_versions(): array
{
    $rows = db()->query(
        "SELECT v.*, p.title AS project_title, p.created_by AS project_creator, u.display_name AS uploader_name
         FROM versions v JOIN projects p ON p.id = v.project_id JOIN users u ON u.id = v.uploaded_by
         WHERE v.audio_removed_at IS NULL AND v.stored_name IS NOT NULL ORDER BY p.title COLLATE NOCASE, v.version_number"
    )->fetchAll();

    return array_values(array_filter($rows, static fn(array $v): bool => audio_file_missing($v)));
}

/** The uploader or the project creator may put a file back. ($version comes from find_version_for_user().) */
function can_reattach_audio(array $version, int $user_id): bool
{
    return (int)$version["uploaded_by"] === $user_id || (int)$version["project_creator"] === $user_id;
}

/**
 * Can this uploaded file stand in for that missing version? Returns "verified" (SHA-256 and size match what was recorded),
 * "unverified" (the version has no fingerprint on record, e.g. it was uploaded before fingerprints existed; size and
 * original file name match), or "" (no).
 *
 * @param array<string, mixed> $version
 */
function reattach_match(array $version, string $sha, int $size, string $name): string
{
    if ($size !== (int)$version["size_bytes"]) {
        return "";
    }

    $want = strtolower((string)$version["sha256"]);

    if (preg_match('/^[a-f0-9]{64}$/', $want) === 1) {
        return $want === $sha ? "verified" : "";
    }

    return mb_strtolower($name, "UTF-8") === mb_strtolower((string)$version["original_name"], "UTF-8") ? "unverified" : "";
}

/**
 * Put the original file back. Returns ["error" => "" or a message for the person, "restored" => [list of version ids]].
 * The first id is the version the person asked for; any others are other missing versions that this same file also
 * fits (same fingerprint, or, for versions with no fingerprint, same size and file name) and that this person is allowed
 * to repair (uploader or project creator). Nothing is changed unless the requested version's checks pass.
 *
 * @param array<string, mixed> $version from find_version_for_user()
 * @return array{error: string, restored: array<int, int>}
 */
function reattach_audio(array $version, string $tmp, int $actor_id, string $uploaded_name): array
{
    if (!audio_file_missing($version)) {
        return ["error" => "That version's audio file is not missing.", "restored" => []];
    }

    $size = (int)filesize($tmp);
    $sha = file_sha256($tmp);
    $first = reattach_match($version, $sha, $size, $uploaded_name);

    if ($first === "") {
        $has_print = preg_match('/^[a-f0-9]{64}$/', (string)$version["sha256"]) === 1;

        if ($size !== (int)$version["size_bytes"]) {
            $msg = "That is not the same file: it is " . format_bytes($size) . ", and the original was " . format_bytes((int)$version["size_bytes"]) . ".";
        } elseif ($has_print) {
            $msg = "That is not the same file. Its fingerprint (SHA-256) doesn't match the one recorded when this version was uploaded, so it was not saved.";
        } else {
            $msg = "No fingerprint was recorded for this older version, so the file is checked by size and name: the size matches, but the file name should be \""
                . (string)$version["original_name"] . "\".";
        }

        return ["error" => $msg, "restored" => []];
    }

    $dest = audio_dir() . "/" . (string)$version["stored_name"];

    if (!move_uploaded_file($tmp, $dest)) {
        error_log("reattach: move_uploaded_file failed for version " . (int)$version["id"]);

        return ["error" => "The server couldn't save the file.", "restored" => []];
    }

    @chmod($dest, 0640);
    $restored = [(int)$version["id"]];
    $ins = db()->prepare("INSERT INTO audio_reattach (project_id, version_id, created_by, sha256, size_bytes, created_at, verified) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $ins->execute([(int)$version["project_id"], (int)$version["id"], $actor_id, $sha, $size, time(), $first === "verified" ? 1 : 0]);

    // The same file also fits other missing versions (you uploaded it more than once): fill those in too, for whichever the person may repair.
    foreach (missing_audio_versions() as $other) {
        if ((int)$other["id"] === (int)$version["id"]
            || ((int)$other["uploaded_by"] !== $actor_id && (int)$other["project_creator"] !== $actor_id)) {
            continue;
        }

        // Only versions in projects this person belongs to (the same rule as find_version_for_user).
        if (find_version_for_user((int)$other["id"], $actor_id) === null) {
            continue;
        }

        $kind = reattach_match($other, $sha, $size, $uploaded_name);

        if ($kind === "") {
            continue;
        }

        $copy = audio_dir() . "/" . (string)$other["stored_name"];

        if (@copy($dest, $copy)) {
            @chmod($copy, 0640);
            $ins->execute([(int)$other["project_id"], (int)$other["id"], $actor_id, $sha, $size, time(), $kind === "verified" ? 1 : 0]);
            $restored[] = (int)$other["id"];
        }
    }

    return ["error" => "", "restored" => $restored];
}

/**
 * Every re-attach of a project, oldest first, with the person's name and the version number. For the History page.
 *
 * @return array<int, array<string, mixed>>
 */
function reattach_records(int $project_id): array
{
    $stmt = db()->prepare(
        "SELECT r.*, u.display_name AS by_name, v.version_number FROM audio_reattach r
         JOIN users u ON u.id = r.created_by JOIN versions v ON v.id = r.version_id WHERE r.project_id = ? ORDER BY r.id"
    );
    $stmt->execute([$project_id]);

    return $stmt->fetchAll();
}

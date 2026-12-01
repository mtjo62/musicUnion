<?php declare(strict_types=1);
/**
 * FILE: src/archive.php  --  THE PROJECT ARCHIVE (a .zip of everything, built on the fly)
 *
 * PURPOSE
 *   Lets the project's creator (or the site owner) save a complete copy of a project before
 *   deleting it. The zip holds: every audio file that still exists, a versions list (CSV),
 *   every lyric revision as a text file, the full project history as text (with approvals,
 *   locks and SHA-256 fingerprints) and a README that explains what is what.
 *
 *   The zip is written by a small zip builder in this file instead of PHP's ZipArchive, for
 *   two reasons that matter on shared hosting: the zip extension is not guaranteed to be
 *   installed, and ZipArchive needs a temporary file as big as the whole archive. This
 *   builder streams straight to the browser, so it needs no extra disk space and no library.
 *   Audio is already compressed, so files are STORED (copied as they are, not squeezed again).
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Loaded by app.php. project_archive.php (a POST button on the delete page) calls
 *   archive_entries() to list what goes in, then archive_send() to stream it.
 *
 * WHAT IT CONNECTS TO
 *   list_versions(), version_file_path() (versions.php), list_lyric_revisions() (lyrics.php),
 *   project_history() and event_summary() (history.php), approval_map() (approvals.php).
 *
 * THE ZIP FORMAT IN ONE PARAGRAPH (so the code below is easier to read)
 *   For every file: a small LOCAL HEADER (name, size, CRC-32 checksum), then the file's bytes.
 *   After all the files comes the CENTRAL DIRECTORY, a table of contents that repeats each
 *   name/size/checksum plus where its local header starts, and a short END RECORD saying where
 *   the table of contents is. All numbers are little-endian, which is what pack() letters
 *   "V" (32-bit) and "v" (16-bit) produce. The plain (non-"zip64") format used here allows
 *   archives up to 4 GB and 65,535 files; archive_entries() refuses anything bigger.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

// The biggest archive we will build (a little under the 4 GB limit of the plain zip format).
const ARCHIVE_MAX_BYTES = 4000000000;

/**
 * Text that starts with = + - @ (or a tab/return) can be run as a formula by a spreadsheet,
 * so it gets a leading apostrophe. Same rule as the CSV export (export.php keeps its own copy).
 *
 * @param string|int|float $value
 * @return string|int|float
 */
function archive_csv_cell($value)
{
    if (is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) === 1) {
        return "'" . $value;
    }

    return $value;
}

// Letters, digits and dashes only, for file and folder names inside the zip.
function archive_slug(string $text): string
{
    return trim((string)preg_replace('/[^A-Za-z0-9]+/', "-", $text), "-");
}

// A site-time-zone timestamp as text, or "?" when there is none.
function archive_when(?int $time): string
{
    return $time !== null && $time > 0 ? date("Y-m-d H:i", $time) : "?";
}

/**
 * The versions list as CSV text: the same columns as the CSV export on the project page
 * (oldest first), including the Approval column added in step 8.
 */
function archive_versions_csv(int $project_id): string
{
    $out = fopen("php://temp", "w+b");

    if ($out === false) {
        return "";
    }

    // The byte-order mark makes Excel read the file as UTF-8 (accents and symbols stay intact).
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [
        "Version", "Uploaded (YYYY-MM-DD HH:MM)", "Uploaded by", "Title", "Stage", "Tempo / key",
        "Format", "Size (MB)", "Made from (version)", "AI used", "AI tool / model", "What the AI did",
        "Prompt / settings", "Note", "Original file name", "SHA-256", "Audio", "Approval",
    ], ",", "\"", "", "\r\n");

    $approved = approval_map($project_id);

    foreach (array_reverse(list_versions($project_id)) as $v) {
        $key = "version:" . (int)$v["version_number"];
        fputcsv($out, [
            (int)$v["version_number"],
            date("Y-m-d H:i", (int)$v["uploaded_at"]),
            archive_csv_cell((string)$v["uploader_name"]),
            archive_csv_cell((string)$v["title"]),
            archive_csv_cell((string)$v["stage"]),
            archive_csv_cell((string)$v["tempo_key"]),
            strtoupper((string)$v["format"]),
            round((int)$v["size_bytes"] / 1048576, 2),
            $v["source_version_number"] !== null ? (int)$v["source_version_number"] : "",
            (int)$v["ai_used"] === 1 ? "Yes" : "No",
            archive_csv_cell((string)$v["ai_tool"]),
            archive_csv_cell((string)$v["ai_note"]),
            archive_csv_cell((string)$v["ai_prompt"]),
            archive_csv_cell((string)$v["note"]),
            archive_csv_cell((string)$v["original_name"]),
            (string)$v["sha256"],
            $v["audio_removed_at"] === null ? "Present" : "Removed " . date("Y-m-d", (int)$v["audio_removed_at"]),
            isset($approved[$key])
                ? archive_csv_cell("Approved by " . (string)$approved[$key]["by_name"] . " on " . date("Y-m-d", (int)$approved[$key]["created_at"]))
                : "",
        ], ",", "\"", "", "\r\n");
    }

    rewind($out);
    $text = (string)stream_get_contents($out);
    fclose($out);

    return $text;
}

/**
 * The project history as plain text: one line per event, oldest first, with the details that
 * the History page shows (AI details, notes, original file names, SHA-256 fingerprints).
 *
 * @param array<string, mixed> $project a row with the project's columns and creator_name
 */
function archive_history_text(array $project): string
{
    $text = "Project history: " . (string)$project["title"] . "\n"
        . "Built from the project's records, oldest first, in the site's time zone (" . date_default_timezone_get() . ").\n"
        . "What people entered when they uploaded or saved can't be checked by the app; anything left blank is not recorded.\n\n";

    foreach (project_history($project) as $e) {
        $d = $e["data"];
        $text .= archive_when((int)$e["time"]) . "  " . event_summary($e) . "\n";
        $detail = static function (string $label, string $value) use (&$text): void {
            if ($value !== "") {
                $text .= "    " . $label . ": " . str_replace(["\r\n", "\n"], "\n      ", $value) . "\n";
            }
        };

        if ($e["kind"] === "version") {
            $detail("Format and size", strtoupper((string)$d["format"]) . ", " . format_bytes((int)$d["size_bytes"]));
            $detail("Made from", $d["source_version_number"] !== null ? "v" . (int)$d["source_version_number"] : "");
            $detail("Tempo/key", (string)$d["tempo_key"]);

            if ((int)$d["ai_used"] === 1) {
                $detail("AI", trim(((string)$d["ai_tool"] !== "" ? (string)$d["ai_tool"] : "tool not recorded")
                    . ((string)$d["ai_note"] !== "" ? " - " . (string)$d["ai_note"] : "")));
                $detail("AI prompt/settings", (string)$d["ai_prompt"]);
            } else {
                $detail("AI", "none recorded for this version");
            }

            $detail("Note", (string)$d["note"]);
            $detail("Original file", (string)$d["original_name"]);
            $detail("SHA-256", (string)$d["sha256"]);
        } elseif ($e["kind"] === "lyrics") {
            if ((int)$d["ai_assisted"] === 1) {
                $detail("AI helped", (string)$d["ai_tool"] !== "" ? (string)$d["ai_tool"] : "tool not recorded");
            }
        } elseif ($e["kind"] === "edit") {
            if ($d["old_note"] !== $d["new_note"]) {
                $detail("Note was", (string)$d["old_note"] !== "" ? (string)$d["old_note"] : "(empty)");
                $detail("Note now", (string)$d["new_note"] !== "" ? (string)$d["new_note"] : "(empty)");
            }
        } elseif ($e["kind"] === "task") {
            $detail("Due", (string)$d["due_date"]);
            $detail("Note", (string)$d["note"]);
        } elseif ($e["kind"] === "approval") {
            $detail("SHA-256 of the item at that moment", (string)$d["fingerprint"]);
        }
    }

    return $text;
}

/**
 * Everything that goes into the zip, in order, with sizes and checksums worked out.
 * Returns ["entries" => [...], "total" => bytes of the finished zip, "missing" => [...], "error" => "..."].
 * Each entry: name (path inside the zip), time (unix), size, crc, and EITHER text (a string) OR path (a file on disk).
 * "error" is "" when all is well; otherwise nothing should be sent (too big, too many files).
 *
 * @param array<string, mixed> $project a row with the project's columns and creator_name
 * @return array{entries: array<int, array<string, mixed>>, total: int, missing: array<int, string>, error: string, root: string}
 */
function archive_entries(array $project, string $made_by): array
{
    $pid = (int)$project["id"];
    $now = time();
    $root = (archive_slug((string)$project["title"]) ?: "project") . "_archive";
    $entries = [];
    $missing = [];
    $audio_count = 0;

    // Audio files that still exist. A version whose file has gone (removed earlier, or missing from the disk) is listed in the README.
    foreach (array_reverse(list_versions($pid)) as $v) {
        $label = "v" . (int)$v["version_number"] . ((string)$v["title"] !== "" ? " " . (string)$v["title"] : "");
        $path = $v["audio_removed_at"] === null
            ? version_file_path(is_string($v["stored_name"]) ? $v["stored_name"] : null)
            : null;

        if ($path === null) {
            $missing[] = $label . ($v["audio_removed_at"] !== null ? " (audio was deleted on " . date("Y-m-d", (int)$v["audio_removed_at"]) . ")" : " (file not found on the server)");
            continue;
        }

        $slug = archive_slug((string)$v["title"]);
        $name = "audio/v" . (int)$v["version_number"] . ($slug !== "" ? "_" . $slug : "") . "." . (string)$v["format"];
        $crc = @hash_file("crc32b", $path);
        $size = filesize($path);

        if (!is_string($crc) || $size === false) {
            $missing[] = $label . " (file could not be read)";
            continue;
        }

        $audio_count++;
        $entries[] = ["name" => $root . "/" . $name, "time" => (int)$v["uploaded_at"], "size" => (int)$size, "crc" => (int)hexdec($crc), "path" => $path];
    }

    // Small text files, built in memory.
    $texts = [
        "versions.csv" => archive_versions_csv($pid),
        "history.txt" => archive_history_text($project),
    ];
    $latest = null;

    $rev_stmt = db()->prepare("SELECT revision_number, body, created_at FROM lyric_revisions WHERE project_id = ? ORDER BY revision_number");
    $rev_stmt->execute([$pid]);

    foreach ($rev_stmt as $r) {
        $texts["lyrics/revision-" . (int)$r["revision_number"] . ".txt"] = (string)$r["body"] . "\n";
        $latest = (string)$r["body"] . "\n";
    }

    if ($latest !== null) {
        $texts["lyrics.txt"] = $latest;
    }

    // STEP 10: the tasks, with their current state.
    $task_text = "";

    foreach (array_reverse(task_list($pid)) as $t) {
        $task_text .= ((int)$t["done"] === 1 ? "[done] " : "[open] ") . (string)$t["title"] . "\n"
            . "    for " . (string)$t["assignee_name"] . ", given by " . (string)$t["creator_name"] . " on " . archive_when((int)$t["created_at"])
            . ($t["due_date"] !== null ? ", due " . (string)$t["due_date"] : "")
            . ((int)$t["done"] === 1 ? ", done by " . (string)$t["done_by_name"] . " on " . archive_when((int)$t["done_at"]) : "") . "\n"
            . ((string)$t["note"] !== "" ? "    note: " . str_replace("\n", "\n      ", (string)$t["note"]) . "\n" : "");
    }

    if ($task_text !== "") {
        $texts["tasks.txt"] = $task_text;
    }

    $readme = "This is an archive of the project \"" . (string)$project["title"] . "\" from " . (string)config("app_name", "musicUnion") . ".\n"
        . "Made on " . archive_when($now) . " by " . $made_by . ".\n\n"
        . "WHAT IS IN HERE\n"
        . "  audio/          every audio file that still existed, named v<number>_<title>.<format>\n"
        . "  versions.csv    one row per version: who, when, stage, AI details, notes, SHA-256, approval (opens in Excel)\n"
        . "  lyrics.txt      the latest lyrics\n"
        . "  lyrics/         every lyric revision, revision-1.txt, revision-2.txt, ...\n"
        . "  history.txt     the full timeline of the project, including approvals, locks and tasks\n"
        . "  tasks.txt       the tasks (only when there were any), open and done\n\n"
        . "ABOUT THE SHA-256 FINGERPRINTS\n"
        . "  They were recorded when each file was uploaded. To check a file, compute its SHA-256 (for example\n"
        . "  'sha256sum <file>' on Linux or macOS, 'Get-FileHash <file>' in Windows PowerShell) and compare it with\n"
        . "  versions.csv or history.txt. If the two match, it is the same file.\n";

    if ($missing !== []) {
        $readme .= "\nNOT INCLUDED (the record is in versions.csv and history.txt, but there was no audio to put here)\n";

        foreach ($missing as $m) {
            $readme .= "  - " . $m . "\n";
        }
    }

    $texts["README.txt"] = $readme;

    foreach ($texts as $name => $content) {
        $entries[] = ["name" => $root . "/" . $name, "time" => $now, "size" => strlen($content), "crc" => crc32($content) & 0xFFFFFFFF, "text" => $content];
    }

    // The exact size of the finished zip: each file = 30 bytes of header + name + data; each table-of-contents row = 46 + name; end record = 22.
    $total = 22;

    foreach ($entries as $e) {
        $total += 30 + strlen($e["name"]) + $e["size"] + 46 + strlen($e["name"]);
    }

    $error = "";

    if ($total > ARCHIVE_MAX_BYTES) {
        $error = "This project is too big for a single archive (more than 4 GB). Download the versions one by one from the project page instead.";
    } elseif (count($entries) > 65000) {
        $error = "This project has too many files for a single archive.";
    }

    return ["entries" => $entries, "total" => $total, "missing" => $missing, "error" => $error, "root" => $root];
}

// A zip stores time and date as two 16-bit numbers ("DOS" format): seconds/2, minutes, hours; day, month, years since 1980.
// @return array{0: int, 1: int} [time, date]
function archive_dos_time(int $unix): array
{
    $d = getdate($unix);
    $year = max(1980, (int)$d["year"]);

    return [
        ((int)$d["hours"] << 11) | ((int)$d["minutes"] << 5) | intdiv((int)$d["seconds"], 2),
        (($year - 1980) << 9) | ((int)$d["mon"] << 5) | (int)$d["mday"],
    ];
}

/**
 * Send the zip to the browser. Call after archive_entries() came back with no error.
 * The exact length is announced first, so the browser can show a progress bar and notice a
 * broken download. Files are read in 1 MB pieces, so memory use stays small whatever the size.
 *
 * @param array{entries: array<int, array<string, mixed>>, total: int, root: string} $archive
 */
function archive_send(array $archive, string $download_name): void
{
    // Streaming setup (same idea as audio.php): free the session lock so the person's other tabs keep working,
    // remove the time limit, and switch off anything that would compress or buffer the output.
    session_write_close();
    @set_time_limit(0);
    ini_set("zlib.output_compression", "0");

    if (function_exists("apache_setenv")) {
        @apache_setenv("no-gzip", "1");
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header("Content-Type: application/zip");
    header("Content-Length: " . $archive["total"]);
    header("Cache-Control: private, no-store");
    header("Content-Disposition: attachment; filename=\"" . $download_name . "\"");

    $central = "";
    $offset = 0;

    foreach ($archive["entries"] as $e) {
        $name = (string)$e["name"];
        [$dos_time, $dos_date] = archive_dos_time((int)$e["time"]);
        $size = (int)$e["size"];
        $crc = (int)$e["crc"];

        // Flag 0x0800 = "the name is UTF-8". Method 0 = stored (not compressed). Sizes and checksum are known up front, so no extra trailer is needed.
        $header = pack("VvvvvvVVVvv", 0x04034b50, 20, 0x0800, 0, $dos_time, $dos_date, $crc, $size, $size, strlen($name), 0) . $name;
        echo $header;

        if (isset($e["text"])) {
            echo (string)$e["text"];
        } else {
            $handle = fopen((string)$e["path"], "rb");
            $sent = 0;

            if ($handle !== false) {
                while ($sent < $size && !feof($handle) && !connection_aborted()) {
                    $chunk = fread($handle, min(1048576, $size - $sent));

                    if ($chunk === false || $chunk === "") {
                        break;
                    }

                    echo $chunk;
                    $sent += strlen($chunk);
                    flush();
                }

                fclose($handle);
            }

            // A file that changed or vanished while streaming can't be repaired mid-download; stop so the browser reports a failed download instead of saving a damaged zip as if it were fine.
            if ($sent !== $size) {
                error_log("archive: a file changed while the archive was being sent (" . $name . ")");
                exit;
            }
        }

        // The matching row for the table of contents at the end ("made by" 20 and "needed" 20 = zip 2.0; the zeros are: no extra field, no comment, disk 0, no attributes).
        $central .= pack("VvvvvvvVVVvvvvvVV", 0x02014b50, 20, 20, 0x0800, 0, $dos_time, $dos_date, $crc, $size, $size, strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
        $offset += strlen($header) + $size;
    }

    // Table of contents, then the end record that says where it starts and how many files there are.
    echo $central;
    echo pack("VvvvvVVv", 0x06054b50, 0, 0, count($archive["entries"]), count($archive["entries"]), strlen($central), $offset, 0);
    flush();
}

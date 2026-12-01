<?php declare(strict_types=1);
/**
 * FILE: export.php  --  DOWNLOAD A PROJECT'S VERSION LIST AS A CSV SPREADSHEET
 *
 * PURPOSE
 *   Produces a .csv file (opens in Excel, LibreOffice, Numbers, Google Sheets) with one row
 *   per version: number, date, who, stage, format, size, AI details, notes, file name,
 *   SHA-256, and whether the audio still exists. It is read-only and members-only. It also
 *   neutralises 'formula injection': text beginning with = + - @ would be run as a formula by
 *   a spreadsheet, so it gets an apostrophe in front.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   'Export list (CSV)' on project.php?id=N, and links in the delete-confirmation page.
 *   This script prints a file, not a web page, so it does not use layout.php.
 *
 * WHAT IT CONNECTS TO
 *   list_versions() (src/versions.php), require_project() (src/projects.php).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

/**
 * A project's versions as a spreadsheet-friendly CSV (opens in Excel, LibreOffice, Numbers
 * and Google Sheets). Read-only, members only.
 */

// Logged in, and a member of the project.
$user = require_login();
$project = require_project($user);
$pid = (int)$project["id"];

// csv_cell(): protect a text value from being interpreted as a spreadsheet formula.
/**
 * Text that starts with = + - @ (or a tab/return) can be run as a formula by a spreadsheet,
 * so it gets a leading apostrophe. Numbers are passed through untouched.
 *
 * @param string|int|float $value
 * @return string|int|float
 */
function csv_cell($value)
{
    if (is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) === 1) {
        return "'" . $value;
    }

    return $value;
}

// File name like My-Song_versions_2026-11-12.csv (only safe characters).
$slug = trim((string)preg_replace('/[^A-Za-z0-9]+/', "-", (string)$project["title"]), "-");
$filename = ($slug !== "" ? $slug : "project") . "_versions_" . date("Y-m-d") . ".csv";

// Tell the browser this is a CSV that should be downloaded, not displayed.
header("Content-Type: text/csv; charset=utf-8");
header("Content-Disposition: attachment; filename=\"" . $filename . "\"");

// Write straight to the response stream.
$out = fopen("php://output", "wb");

if ($out === false) {
    http_response_code(500);
    exit("Could not start the export.");
}

// The byte-order mark makes Excel read the file as UTF-8 (accents and symbols stay intact)
fwrite($out, "\xEF\xBB\xBF");

// The first row: column headings.
fputcsv($out, [
    "Version", "Uploaded (YYYY-MM-DD HH:MM)", "Uploaded by", "Title", "Stage", "Tempo / key",
    "Format", "Size (MB)", "Made from (version)", "AI used", "AI tool / model", "What the AI did",
    "Prompt / settings", "Note", "Original file name", "SHA-256", "Audio", "Approval",
], ",", "\"", "", "\r\n");

// STEP 8: which versions are approved right now (the Approval column shows "Approved by NAME on DATE").
$approved = approval_map($pid);

// Oldest first reads naturally in a spreadsheet
// Then one row per version. list_versions() is newest-first, so reverse it.
foreach (array_reverse(list_versions($pid)) as $v) {
    $audio = $v["audio_removed_at"] === null
        ? "Present"
        : "Removed " . date("Y-m-d", (int)$v["audio_removed_at"]);

    // Each cell passes through csv_cell() when it holds text a person typed; numbers and our own words don't need it.
    fputcsv($out, [
        (int)$v["version_number"],
        date("Y-m-d H:i", (int)$v["uploaded_at"]),
        csv_cell((string)$v["uploader_name"]),
        csv_cell((string)$v["title"]),
        csv_cell((string)$v["stage"]),
        csv_cell((string)$v["tempo_key"]),
        strtoupper((string)$v["format"]),
        round((int)$v["size_bytes"] / 1048576, 2),
        $v["source_version_number"] !== null ? (int)$v["source_version_number"] : "",
        (int)$v["ai_used"] === 1 ? "Yes" : "No",
        csv_cell((string)$v["ai_tool"]),
        csv_cell((string)$v["ai_note"]),
        csv_cell((string)$v["ai_prompt"]),
        csv_cell((string)$v["note"]),
        csv_cell((string)$v["original_name"]),
        (string)$v["sha256"],
        $audio,
        isset($approved["version:" . (int)$v["version_number"]])
            ? csv_cell("Approved by " . (string)$approved["version:" . (int)$v["version_number"]]["by_name"] . " on "
                . date("Y-m-d", (int)$approved["version:" . (int)$v["version_number"]]["created_at"]))
            : "",
    ], ",", "\"", "", "\r\n");
}

fclose($out);

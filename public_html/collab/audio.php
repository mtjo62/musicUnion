<?php declare(strict_types=1);
/**
 * FILE: audio.php  --  STREAMS A VERSION'S AUDIO FILE TO THE BROWSER
 *
 * PURPOSE
 *   Audio files live OUTSIDE the web root under random names, so a URL can never point at
 *   one directly. This script is the only door: it checks that the visitor is logged in and a
 *   member of that version's project, then sends the file. It supports HTTP 'Range' requests
 *   (the browser asks for 'bytes 100000-200000') so the player can skip around without
 *   downloading the whole file. ?dl=1 makes the browser download instead of play.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   The <audio src="audio.php?id=N"> player and the 'Download' link on project.php.
 *
 * WHAT IT CONNECTS TO
 *   find_version_for_user() (membership check), version_file_path(), parse_byte_range(),
 *   audio_mime(), download_name() (versions.php).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

/**
 * Streams a version's audio to project members only, with HTTP Range support
 * so the browser player can scrub. ?dl=1 forces a download.
 */

require __DIR__ . "/_boot.php";

// Must be logged in.
$user = require_login();
// Find the version (members only) and the real file path. Either missing -> a plain 404, which does not reveal whether the file exists.
$raw = get_string("id");
$version = ctype_digit($raw) && strlen($raw) <= 12 ? find_version_for_user((int)$raw, (int)$user["id"]) : null;
$path = $version !== null ? version_file_path(is_string($version["stored_name"]) ? $version["stored_name"] : null) : null;

if ($version === null || $path === null) {
    http_response_code(404);
    exit("Not found.");
}

// Only GET (send the file) and HEAD (send just the headers) are allowed.
$method = $_SERVER["REQUEST_METHOD"] ?? "GET";

if ($method !== "GET" && $method !== "HEAD") {
    http_response_code(405);
    header("Allow: GET, HEAD");
    exit;
}

// How big is the file, and which part is the browser asking for (null = all of it, false = impossible range).
$size = (int)filesize($path);
$range = parse_byte_range((string)($_SERVER["HTTP_RANGE"] ?? ""), $size);

if ($size <= 0) {
    http_response_code(404);
    exit("Not found.");
}

// 416 = 'Range Not Satisfiable'.
if ($range === false) {
    http_response_code(416);
    header("Content-Range: bytes */" . $size);
    exit;
}

// Open the file for binary reading.
$handle = fopen($path, "rb");

if ($handle === false) {
    error_log("audio.php could not open the file for version " . (int)$version["id"]);
    http_response_code(500);
    exit("Something went wrong.");
}

// STREAMING SETUP: release the session lock (so other tabs aren't blocked while a long song plays), remove the time limit, and switch off compression/buffering that would break byte counts.
// Release the session lock so playback never blocks the user's other pages
session_write_close();
@set_time_limit(0);
ini_set("zlib.output_compression", "0");

if (function_exists("apache_setenv")) {
    @apache_setenv("no-gzip", "1");
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

// 200 = whole file; 206 = 'Partial Content' with a Content-Range header saying which bytes.
if ($range === null) {
    [$start, $end] = [0, $size - 1];
    http_response_code(200);
} else {
    [$start, $end] = $range;
    http_response_code(206);
    header("Content-Range: bytes " . $start . "-" . $end . "/" . $size);
}

// Headers: the right audio type, exact length, 'I accept ranges', no shared caching, and a safe file name; 'inline' plays in the page, 'attachment' downloads.
$disposition = get_string("dl") === "1" ? "attachment" : "inline";

header("Content-Type: " . audio_mime((string)$version["format"]));
header("Content-Length: " . ($end - $start + 1));
header("Accept-Ranges: bytes");
header("Cache-Control: private, max-age=0");
header("Content-Disposition: " . $disposition . '; filename="' . download_name($version, (string)$version["project_title"]) . '"');

// HEAD request: headers only, no body.
if ($method === "HEAD") {
    fclose($handle);
    exit;
}

// Jump to the start byte and send the requested bytes in 64 KB chunks until done or the browser disconnects.
fseek($handle, $start);
$remaining = $end - $start + 1;

while ($remaining > 0 && !feof($handle) && !connection_aborted()) {
    $chunk = fread($handle, min(65536, $remaining));

    if ($chunk === false || $chunk === "") {
        break;
    }

    echo $chunk;
    $remaining -= strlen($chunk);
    flush();
}

fclose($handle);

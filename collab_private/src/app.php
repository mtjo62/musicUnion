<?php declare(strict_types=1);
/**
 * FILE: src/app.php  --  THE BOOTSTRAP (the first thing that runs on every request)
 *
 * PURPOSE
 *   Gets everything ready before any page does its own work: loads the
 *   settings, makes sure the data folder exists, turns off visible errors,
 *   sets the security headers, starts the login session, and finally loads
 *   every other file in src/ so their functions are available.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   browser -> public_html/collab/<page>.php
 *           -> require "_boot.php"   (defines PRIVATE_DIR = the private folder)
 *           -> require src/app.php   (this file)
 *   The command-line cron script (notify_cron.php) loads this file too, which is
 *   why there is a PHP_SAPI check below: a cron run has no browser, so there are
 *   no headers or sessions to set up.
 *
 * WHAT IT CONNECTS TO
 *   config.php (read via config()), the data folder (error.log, sessions/,
 *   app.sqlite) and every other file in src/ (loaded at the bottom).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

/**
 * Bootstrap: config, error handling, security headers, session.
 * Loaded by public/_boot.php, which must define PRIVATE_DIR first.
 */

// Safety net: if someone runs this file directly, without _boot.php having
// defined PRIVATE_DIR first, stop with a bare 500 error instead of continuing.
if (!defined("PRIVATE_DIR")) {
    http_response_code(500);
    exit;
}

// config("key") returns one setting from config.php, or $default when the key is
// missing. The file is read only once per request: "static" keeps $config alive
// between calls to this function, so later calls reuse the first read.
/**
 * @return mixed
 */
function config(string $key, $default = null)
{
    static $config = null;

    if ($config === null) {
        $config = require PRIVATE_DIR . "/config.php";
    }

    return $config[$key] ?? $default;
}

// Make sure the data folder (database, uploads, logs, sessions) exists.
// 0700 = only the account that runs PHP can open it. This folder is outside
// the web root, so browsers can never fetch it directly.
$data_dir = (string)config("data_dir");

if (!is_dir($data_dir) && !mkdir($data_dir, 0700, true) && !is_dir($data_dir)) {
    http_response_code(500);
    exit("Cannot create the data folder.");
}

// ERROR HANDLING: never print PHP errors on the page (they can leak paths or
// secrets); write them to <data>/error.log instead, and report everything (E_ALL).
// Then set the clock to the owner's chosen time zone so dates display correctly.
// Never show errors to visitors; log them privately
ini_set("display_errors", "0");
ini_set("log_errors", "1");
ini_set("error_log", $data_dir . "/error.log");
error_reporting(E_ALL);
date_default_timezone_set((string)config("timezone", "UTC"));

// Last-resort handler: if any code throws an error nothing else caught, log the
// details privately and show the visitor only a short generic message (HTTP 500).
set_exception_handler(static function (Throwable $e): void {
    error_log((string)$e);

    if (!headers_sent()) {
        http_response_code(500);
    }

    echo "Something went wrong.";
});

// Everything in this block only makes sense for a browser request. The cron script
// runs on the command line (PHP_SAPI === "cli") and skips it.
if (PHP_SAPI !== "cli") {
    // Security headers (the CSP allows only this site's own files, and no inline scripts or styles)
    header("X-Content-Type-Options: nosniff");
    header("X-Frame-Options: DENY");
    header("Referrer-Policy: no-referrer");
    // STEP 13c: this is a private app, not a web page. Tell search engines and archivers to keep every response out of their results,
    // including audio and downloads (the <meta name="robots"> tag only covers HTML pages).
    header("X-Robots-Tag: noindex, nofollow, noarchive, nosnippet, noimageindex");
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; "
        . "media-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    header("Cache-Control: no-store");
    header("Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()");
    header("Cross-Origin-Opener-Policy: same-origin");
    header("Cross-Origin-Resource-Policy: same-origin");

    // HSTS: after one visit over HTTPS, tell the browser to refuse plain http for this
    // site for about 180 days (15552000 seconds).
    // Tell browsers to use HTTPS only, once this page itself was reached over HTTPS
    if (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") {
        header("Strict-Transport-Security: max-age=15552000");
    }

    // SESSIONS (how the site remembers who is logged in):
    //  - kept in our own private folder, not the server's shared temp folder
    //  - strict mode: the server refuses session ids it did not create
    //  - cookies only (never put the session id in the URL)
    //  - old session files are cleaned up automatically about 1 request in 100
    //  - cookie flags: lifetime 0 = vanishes when the browser closes; httponly = scripts
    //    cannot read it; secure = https only (config cookie_secure); samesite Lax =
    //    not sent with cross-site POSTs. session_start() finally opens/creates the session.
    // Sessions: private folder, strict mode, cookie flags
    $session_dir = $data_dir . "/sessions";

    if (!is_dir($session_dir) && !mkdir($session_dir, 0700, true) && !is_dir($session_dir)) {
        http_response_code(500);
        exit("Cannot create the session folder.");
    }

    session_save_path($session_dir);
    // The login cookie's name. Normally "collab_sid". Two copies of the app on the SAME web address (for example a
    // demo in a sub-folder) would otherwise overwrite each other's cookie and keep logging you out; giving the second
    // copy a different "session_name" in its config.php fixes that. Only letters, digits and underscores are accepted
    // (starting with a letter, up to 32 characters); anything else quietly falls back to the normal name.
    $cookie_name = (string)config("session_name", "collab_sid");
    if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,31}$/', $cookie_name)) {
        $cookie_name = "collab_sid";
    }
    session_name($cookie_name);
    ini_set("session.use_strict_mode", "1");
    ini_set("session.use_only_cookies", "1");
    ini_set("session.gc_maxlifetime", (string)(int)config("session_idle_seconds", 28800));
    ini_set("session.gc_probability", "1");
    ini_set("session.gc_divisor", "100");
    session_set_cookie_params([
        "lifetime" => 0,
        "path"     => "/",
        "secure"   => (bool)config("cookie_secure", true),
        "httponly" => true,
        "samesite" => "Lax",
    ]);
    session_start();
}

// Load every other source file. Order matters a little: helpers first (small
// tools used everywhere), then the database, then features that use them.
//   helpers  - h(), redirect(), formatting      db      - database + migrations
//   csrf     - form tokens                      users   - account queries
//   projects - projects and membership          versions- audio versions + uploads
//   lyrics   - lyric revisions                  history - the timeline + "what's new"
//   mail     - SMTP sending                     notify  - email digests
//   auth     - login, logout, who am I          layout  - page header/footer HTML
require __DIR__ . "/helpers.php";
require __DIR__ . "/passwords.php";
require __DIR__ . "/db.php";
require __DIR__ . "/csrf.php";
require __DIR__ . "/users.php";
require __DIR__ . "/projects.php";
require __DIR__ . "/versions.php";
require __DIR__ . "/lyrics.php";
require __DIR__ . "/approvals.php";
require __DIR__ . "/tasks.php";
require __DIR__ . "/storage_alerts.php";
require __DIR__ . "/winddown.php";
require __DIR__ . "/reattach.php";
require __DIR__ . "/history.php";
require __DIR__ . "/archive.php";
require __DIR__ . "/mail.php";
require __DIR__ . "/notify.php";
require __DIR__ . "/auth.php";
require __DIR__ . "/layout.php";

<?php declare(strict_types=1);
/**
 * FILE: src/helpers.php  --  SMALL TOOLS USED ALL OVER THE APP
 *
 * PURPOSE
 *   Tiny general-purpose functions with no database access: escaping text for
 *   HTML, redirecting, cleaning and validating user input, one-time "flash"
 *   messages, and formatting file sizes.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Loaded first by app.php (before db.php), because almost every other file uses it.
 *
 * WHAT IT CONNECTS TO
 *   Only PHP itself and the $_SESSION / $_POST / $_GET / $_SERVER arrays. It is
 *   used by every page and every other file in src/.
 *
 * THE GOLDEN RULE HERE
 *   Anything a visitor typed must go through h() before it is printed into a page.
 *   That one habit prevents the whole class of attacks called XSS.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

// h() = "HTML-escape". Turns < > & " ' into harmless codes (&lt; etc.) so that
// text typed by a user is shown as text and never run as HTML or script.
// ENT_QUOTES also escapes quotes; ENT_SUBSTITUTE swaps bad UTF-8 bytes for a placeholder.
/**
 * Escape text for HTML output
 */
function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

// Send the browser to another page and stop. The Location header is the redirect;
// exit makes sure no further code runs after it.
function redirect(string $url): void
{
    header("Location: " . $url);
    exit;
}

// Tidy an email address: lowercase it, trim spaces, and check it looks like an email.
// Returns "" if it does not (callers treat "" as invalid).
function normalize_email(string $email): string
{
    $email = mb_strtolower(trim($email), "UTF-8");

    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : "";
}

// Tidy a display name: delete invisible control characters and trim spaces;
// names longer than 60 characters are rejected by returning "".
function clean_name(string $name): string
{
    $name = trim((string)preg_replace('/[\x00-\x1F\x7F]/u', "", $name));

    return mb_strlen($name, "UTF-8") <= 60 ? $name : "";
}

/**
 * Returns an error message, or "" if the password is acceptable.
 * The 72-byte ceiling is bcrypt's limit; longer input would be silently cut off.
 */
// Rules for a new password: at least 10 bytes, at most 72. hash_equals compares the
// two typed copies in constant time. Returns a message to show, or "" when fine.
// STEP 14: after the length and "two copies match" checks, a built-in list of very common passwords is applied (see password_common() in
// src/passwords.php). $email and $name are optional: when given, a password built from them is refused too.
function password_problem(string $password, string $confirm, string $email = "", string $name = ""): string
{
    if (strlen($password) < 10) {
        return "Password must be at least 10 characters.";
    }

    if (strlen($password) > 72) {
        return "Password must be 72 bytes or fewer.";
    }

    if (!hash_equals($password, $confirm)) {
        return "The two passwords do not match.";
    }

    if (password_common($password, $email, $name)) {
        return "That password is too easy to guess. Choose something less common (three or four unrelated words works well).";
    }

    return "";
}

// True when this request arrived over HTTPS (used for the cookie secure flag and HSTS).
function is_https(): bool
{
    return !empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off";
}

// Guard for pages that only accept form submissions: if the request is not a POST
// answer 405 "Method not allowed" and stop (so a link click can't trigger an action).
function require_post(): void
{
    if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") {
        http_response_code(405);
        header("Allow: POST");
        exit("Method not allowed.");
    }
}

/**
 * Form and query values arrive as strings or arrays; these always return a string
 */
// Read a form field safely. $_POST values can be arrays if someone crafts a request
// (name[]=x); these helpers always hand back a plain string, "" if missing.
function post_string(string $key): string
{
    $value = $_POST[$key] ?? "";

    return is_string($value) ? $value : "";
}

// Same as post_string, but for values in the web address (?key=value).
function get_string(string $key): string
{
    $value = $_GET[$key] ?? "";

    return is_string($value) ? $value : "";
}

/**
 * Strip control characters and trim. Newlines survive only when $multiline is true.
 */
// Normalise line endings to \n, then remove control characters. With $multiline the
// newline character (\x0A) is allowed to stay; otherwise it is removed as well.
function clean_text(string $value, bool $multiline = false): string
{
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    $pattern = $multiline ? '/[\x00-\x09\x0B-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u';

    return trim((string)preg_replace($pattern, "", $value));
}

/**
 * A YYYY-MM-DD string that is a real calendar date
 */
// Check the text is exactly YYYY-MM-DD and is a real date (rejects 2026-02-31).
function is_valid_date(string $value): bool
{
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1) {
        return false;
    }

    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}

/**
 * One-time message shown after a redirect
 */
// FLASH MESSAGES: a note to show once on the next page, e.g. "Saved." after a redirect.
// flash_set stores it in the session; flash_take reads it and deletes it so it shows only once.
function flash_set(string $message): void
{
    $_SESSION["flash"] = $message;
}

function flash_take(): string
{
    $message = $_SESSION["flash"] ?? "";
    unset($_SESSION["flash"]);

    return is_string($message) ? $message : "";
}

// Turn a byte count into friendly text like 12.3 MB (1024 bytes per KB).
function format_bytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . " B";
    }

    $units = ["KB", "MB", "GB", "TB"];
    $value = $bytes / 1024;
    $i = 0;

    while ($value >= 1024 && $i < count($units) - 1) {
        $value /= 1024;
        $i++;
    }

    return number_format($value, $value >= 100 ? 0 : 1) . " " . $units[$i];
}

/**
 * A php.ini size such as "64M" in bytes. Returns 0 when unset, 0 or -1 (meaning "no limit").
 */
// Convert php.ini sizes such as 64M or 2G into plain bytes. The last letter is the
// unit. Used to compare our upload limit with what the web host allows.
function ini_bytes(string $key): int
{
    $raw = trim((string)ini_get($key));

    if ($raw === "" || (int)$raw <= 0) {
        return 0;
    }

    $number = (int)$raw;

    switch (strtolower(substr($raw, -1))) {
        case "g":
            return $number * 1073741824;
        case "m":
            return $number * 1048576;
        case "k":
            return $number * 1024;
        default:
            return $number;
    }
}

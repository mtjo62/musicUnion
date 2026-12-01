<?php declare(strict_types=1);
/**
 * FILE: src/csrf.php  --  PROTECTION AGAINST FORGED FORM SUBMISSIONS (CSRF)
 *
 * PURPOSE
 *   Stops another website from tricking a logged-in member's browser into
 *   submitting a form to this app. Every form carries a secret token that is also
 *   stored in that member's session; a POST without the matching token is refused.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Loaded by app.php. Pages print csrf_field() inside each <form>, and each page
 *   that handles a POST calls csrf_check() first.
 *
 * WHAT IT CONNECTS TO
 *   The session ($_SESSION, started in app.php) and h() from helpers.php.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

// Get this session's token, creating a random 64-character one the first time.
// random_bytes() is cryptographically secure; bin2hex() makes it printable.
function csrf_token(): string
{
    if (empty($_SESSION["csrf"]) || !is_string($_SESSION["csrf"])) {
        $_SESSION["csrf"] = bin2hex(random_bytes(32));
    }

    return $_SESSION["csrf"];
}

// Returns the hidden <input> to paste inside a form. h() escapes the value for HTML.
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

/**
 * Call at the top of every POST handler
 */
function csrf_check(): void
{
    // Compare the token the browser sent with the one in the session. hash_equals()
    // compares in constant time (so timing can't leak the token). On mismatch: HTTP 403 and stop.
    $sent = $_POST["csrf"] ?? "";

    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);
        exit("Invalid request. Go back, reload the page and try again.");
    }
}

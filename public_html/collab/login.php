<?php declare(strict_types=1);
/**
 * FILE: login.php  --  THE LOG IN PAGE
 *
 * PURPOSE
 *   Shows the email/password form and checks it. Access is by invitation only, so
 *   there is no sign-up link here.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   A GET (opening the page) shows the form; a POST (pressing Log in) checks it.
 *   require_login() sends anonymous visitors here.
 *
 * WHAT IT CONNECTS TO
 *   auth.php (login_blocked, verify_login, record_failure, clear_failures, login_user),
 *   users.php (find_user_by_email), csrf.php, helpers.php, layout.php.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

// Load the app.
require __DIR__ . "/_boot.php";

// Already logged in? No need to see this page; go to the project list.
if (current_user() !== null) {
    redirect("index.php");
}

// Variables the form re-displays if the login fails (the password is never echoed back).
$error = "";
$email = "";

// Only when the form was submitted.
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    // Reject forged submissions (must carry this session's token).
    csrf_check();

    // Clean the typed email; an invalid email becomes an empty string.
    $email = normalize_email(post_string("email"));
    $password = post_string("password");

    // Too many recent failures from this address or for this email: refuse without even checking the password.
    if (login_blocked($email)) {
        $error = "Too many failed attempts. Wait 15 minutes and try again.";
    } else {
        // Look up the account (null if the email isn't registered).
        $user = $email !== "" ? find_user_by_email($email) : null;

        // Correct password? (This also does work for unknown emails so timing doesn't leak who has an account.)
        if (verify_login($user, $password) && $user !== null) {
            // Success: forget past failures, start a fresh session for this user, go to the project list.
            clear_failures($email);
            login_user((int)$user["id"]);
            redirect("index.php");
        }

        // Failure: count it (feeds the throttle) and show one vague message, so it doesn't reveal whether the email exists.
        record_failure($email);
        $error = "Email or password is incorrect.";
    }
}

// Print the page top (no user is passed, so no navigation menu).
// STEP 14: a message left by reset.php ("Your password was changed...").
$msg = flash_take();

page_start("Log in");

if ($msg !== "") {
    echo "<p class=\"notice\">" . h($msg) . "</p>\n";
}

show_error($error);
?>
<?php /*
   The login form. csrf_field() adds the hidden security token.
*/ ?>
<form method="post" action="login.php">
    <?= csrf_field() ?>
    <label>Email
        <input type="email" name="email" value="<?= h($email) ?>" autocomplete="username" required autofocus>
    </label>
    <label>Password
        <input type="password" name="password" autocomplete="current-password" required>
    </label>
    <button type="submit">Log in</button>
</form>
<p><a href="forgot.php">Forgot your password?</a></p>
<p class="hint">Access is by invitation only.</p>
<?php
page_end();

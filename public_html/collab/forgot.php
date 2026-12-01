<?php declare(strict_types=1);
/**
 * FILE: forgot.php  --  "FORGOT YOUR PASSWORD?" (step 14)
 *
 * PURPOSE
 *   A person types their email and, if it belongs to an active account and email is set up on this site, a one-time reset link is emailed
 *   to them. The page ALWAYS gives the same answer, so it can't be used to find out who has an account. Asking is limited (3 per email and
 *   10 per network address per hour). Where email is not set up, the page says to ask the site owner, who can make a link on the People page.
 *
 * WHAT IT CONNECTS TO
 *   passwords.php (reset_create, reset_throttled, public_link), mail.php (send_email), reset.php (the page the link opens).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

if (current_user() !== null) {
    redirect("account.php");
}

$sent = false;
$todo = null;

if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && reset_email_ready()) {
    csrf_check();
    $email = normalize_email(post_string("email"));
    $sent = true;   // the same answer every time, whatever happens below

    if ($email !== "" && !reset_throttled($email)) {
        reset_note_request($email);
        $user = find_user_by_email($email);

        // Only an existing, switched-on account gets a link. The email is sent AFTER the page has been delivered (below), so the time the
        // page takes doesn't reveal whether the address has an account.
        if ($user !== null && (int)$user["disabled"] === 0) {
            $token = reset_create((int)$user["id"], null, max(5, (int)config("reset_email_minutes", 60)) * 60);
            $todo = [$user, $token];
        }
    }
}

page_start("Forgot your password");

if (!reset_email_ready()) {
    ?>
<p>Email isn't set up on this site (or its web address isn't set), so a reset link can't be sent. Ask the site owner for a reset link; they can make one for you.</p>
<p><a href="login.php">Back to log in</a></p>
    <?php
} elseif ($sent) {
    ?>
<p class="notice">If that email address belongs to an account, a link to choose a new password is on its way. It works once and expires in <?= (int)max(5, (int)config("reset_email_minutes", 60)) ?> minutes. Check your spam folder if it doesn't arrive.</p>
<p><a href="login.php">Back to log in</a></p>
    <?php
} else {
    ?>
<p>Type the email address of your account and we'll send you a link to choose a new password.</p>
<form method="post" action="forgot.php">
    <?= csrf_field() ?>
    <label>Email
        <input type="email" name="email" autocomplete="username" required autofocus>
    </label>
    <button type="submit">Send me a link</button>
</form>
<p><a href="login.php">Back to log in</a></p>
    <?php
}

page_end();

// Send the email now that the visitor has their page (hosts that support it let the browser finish first).
if ($todo !== null) {
    ignore_user_abort(true);

    if (function_exists("fastcgi_finish_request")) {
        fastcgi_finish_request();
    } elseif (function_exists("litespeed_finish_request")) {
        litespeed_finish_request();
    }

    [$user, $token] = $todo;
    $app = (string)config("app_name", "Collab");
    $minutes = max(5, (int)config("reset_email_minutes", 60));
    send_email(
        (string)$user["email"],
        "Reset your " . $app . " password",
        "Hi " . $user["display_name"] . ",\n\nSomeone (hopefully you) asked to reset the password for your " . $app . " account. "
        . "Open this link to choose a new password. It works once and expires in " . $minutes . " minutes:\n\n"
        . emailed_link("reset.php?token=" . $token) . "\n\n"
        . "If you didn't ask for this, ignore this email: your password stays the same.\n"
    );
}

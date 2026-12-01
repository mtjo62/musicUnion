<?php declare(strict_types=1);
/**
 * FILE: reset.php  --  CHOOSE A NEW PASSWORD WITH A RESET LINK (step 14)
 *
 * PURPOSE
 *   The page a reset link opens (reset.php?token=...). Shows a "new password" form if the link is good (not used, not replaced by a newer
 *   one, not expired, account switched on). Saving changes the password, spends the link, and ends every login of that person; they then
 *   log in with the new password (this page does not log anyone in). A short "your password was changed" email is sent when email is set up.
 *
 * WHAT IT CONNECTS TO
 *   passwords.php (reset_find, reset_complete), helpers.php (password_problem with the common-password check), mail.php (send_email).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

$is_post = ($_SERVER["REQUEST_METHOD"] ?? "") === "POST";
$token = $is_post ? post_string("token") : get_string("token");
$row = reset_find($token);
$error = "";

if ($is_post && $row !== null) {
    csrf_check();
    $new = post_string("password");
    $error = password_problem($new, post_string("confirm"), (string)$row["email"], (string)$row["display_name"]);

    if ($error === "") {
        if (reset_complete($token, $new)) {
            if (email_enabled()) {
                $app = (string)config("app_name", "Collab");
                send_email(
                    (string)$row["email"],
                    "Your " . $app . " password was changed",
                    "Hi " . $row["display_name"] . ",\n\nThe password for your " . $app . " account was just changed using a reset link, and every device was logged out. "
                    . "If this wasn't you, ask the site owner for help right away.\n"
                );
            }

            flash_set("Your password was changed. Log in with the new password.");
            redirect("login.php");
        }

        $row = null;   // someone used the link a moment ago
    }
}

page_start("Choose a new password");

if ($row === null) {
    echo "<p class=\"error\">This reset link is invalid, has expired, or has already been used.</p>\n";
    echo "<p><a href=\"forgot.php\">Ask for a new link</a></p>\n";
    page_end();
    exit;
}

show_error($error);
?>
<p>Choose a new password for <strong><?= h((string)$row["email"]) ?></strong>. Everywhere you are logged in will be logged out.</p>
<form method="post" action="reset.php">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= h($token) ?>">
    <label>New password (10 to 72 characters)
        <input type="password" name="password" autocomplete="new-password" minlength="10" required autofocus>
    </label>
    <label>Confirm new password
        <input type="password" name="confirm" autocomplete="new-password" minlength="10" required>
    </label>
    <button type="submit">Change password</button>
</form>
<?php
page_end();

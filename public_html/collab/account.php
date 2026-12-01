<?php declare(strict_types=1);
/**
 * FILE: account.php  --  YOUR ACCOUNT (email preference and password change)
 *
 * PURPOSE
 *   Two small forms: tick/untick 'Email me when others add things', and change your
 *   password. Changing the password logs out every OTHER device.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   'Account' link in the navigation. Two forms post back here; a hidden field named
 *   'action' says which one ('password' or 'email').
 *
 * WHAT IT CONNECTS TO
 *   auth.php (verify_login, login_blocked, record_failure), users.php (change_password),
 *   email_enabled() (mail.php), flash messages (helpers.php).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

// Must be logged in.
$user = require_login();
$uid = (int)$user["id"];

$error = "";

// A form was submitted.
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    csrf_check();

    // Which form? 'password' = change password.
    if (post_string("action") === "password") {
        $email = (string)$user["email"];
        $stmt = db()->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$uid]);
        $row = $stmt->fetch();
        $new = post_string("new_password");
        $problem = password_problem($new, post_string("confirm"), $email, (string)$user["display_name"]);

        // Same throttle as login: guessing the current password here counts as failures too.
        if (login_blocked($email)) {
            $error = "Too many failed attempts. Wait 15 minutes and try again.";
        // Check the current password.
        } elseif (!is_array($row) || !verify_login($row, post_string("current_password"))) {
            record_failure($email);
            $error = "Your current password is not correct.";
        } elseif ($problem !== "") {
            $error = $problem;
        // The new password must differ from the old one.
        } elseif (hash_equals(post_string("current_password"), $new)) {
            $error = "Choose a password different from the current one.";
        } else {
            // Save it. Then keep THIS browser logged in with a new session id and a fresh login time; other sessions are older than password_changed_at and are refused by current_user().
            change_password($uid, $new);
            clear_failures($email);
            // Keep this browser logged in with a fresh session id; every other login ends
            session_regenerate_id(true);
            $_SESSION["login_at"] = microtime(true);
            flash_set("Password changed. Any other devices or browsers have been logged out.");
            redirect("account.php");
        }
    // Otherwise it is the email preference form: save 1 if the box was ticked, else 0.
    } else {
        db()->prepare("UPDATE users SET email_notify = ? WHERE id = ?")->execute([post_string("email_notify") === "1" ? 1 : 0, $uid]);
        flash_set("Saved.");
        redirect("account.php");
    }
}

// Read the current preference to pre-tick the checkbox.
$stmt = db()->prepare("SELECT email_notify FROM users WHERE id = ?");
$stmt->execute([$uid]);
$wants = (int)$stmt->fetchColumn() === 1;
$msg = flash_take();

// Print the page top.
page_start("Account", $user);
?>
<?php if ($msg !== "") : ?><p class="notice"><?= h($msg) ?></p><?php endif; ?>
<p><?= h((string)$user["display_name"]) ?> &middot; <?= h((string)$user["email"]) ?></p>

<?php /*
   Email section. If the site has no SMTP set up we say so, but still remember the choice.
*/ ?>
<h2>Email</h2>
<?php if (!email_enabled()) : ?>
<p class="hint">Email isn't set up on this site, so nothing is sent. Your choice is kept for when it is.</p>
<?php endif; ?>
<form method="post" action="account.php">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="email">
    <label class="check"><input type="checkbox" name="email_notify" value="1"<?= $wants ? " checked" : "" ?>>
        Email me when other people add versions or lyrics, or join one of my projects</label>
    <p class="hint">One email at most per check, covering every project. Projects that are paused wait until they resume.</p>
    <button type="submit">Save</button>
</form>

<?php /*
   Password section.
*/ ?>
<h2>Password</h2>
<?php show_error($error); ?>
<form method="post" action="account.php">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="password">
    <label>Current password
        <input type="password" name="current_password" autocomplete="current-password" required>
    </label>
    <label>New password (10 to 72 characters)
        <input type="password" name="new_password" autocomplete="new-password" minlength="10" required>
    </label>
    <label>Confirm new password
        <input type="password" name="confirm" autocomplete="new-password" minlength="10" required>
    </label>
    <button type="submit">Change password</button>
    <p class="hint">Other devices and browsers where you are logged in will be logged out.</p>
</form>
<?php
page_end();

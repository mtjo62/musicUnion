<?php declare(strict_types=1);
/**
 * FILE: invite.php  --  ACCEPT AN INVITATION (the only way to get an account)
 *
 * PURPOSE
 *   A person opens the private link the owner sent (invite.php?token=...), chooses a
 *   display name and password, and their account is created with the email the owner
 *   typed when inviting them.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   GET with ?token= shows the form; POST creates the account. Links are made by
 *   invites.php. The token in the link is 64 hex characters; the database only keeps its
 *   SHA-256 hash, so even someone reading the database cannot rebuild a working link.
 *
 * WHAT IT CONNECTS TO
 *   Table invites, create_user()/find_user_by_email() (users.php), login_user() (auth.php).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

/**
 * Accept an invite: the invited person chooses a name and password.
 */

require __DIR__ . "/_boot.php";

/**
 * @return array<string, mixed>|null
 */
// Find an invite that is still usable: right shape, not used, not expired. We hash the
// token from the link and compare with the stored hash. Returns the invite row or null.
function find_open_invite(string $token): ?array
{
    if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
        return null;
    }

    $stmt = db()->prepare("SELECT * FROM invites WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?");
    $stmt->execute([hash("sha256", $token), time()]);
    $invite = $stmt->fetch();

    return is_array($invite) ? $invite : null;
}

// Take the token from the form (POST) or from the link (GET).
$is_post = ($_SERVER["REQUEST_METHOD"] ?? "") === "POST";
$token = $is_post ? post_string("token") : get_string("token");
$invite = find_open_invite($token);
$error = "";
$name = "";

// Form submitted for a valid invite.
if ($is_post && $invite !== null) {
    csrf_check();

    $name = clean_name(post_string("display_name"));
    $problem = password_problem(post_string("password"), post_string("confirm"), $invite !== null ? (string)$invite["email"] : "", $name);

    if ($name === "") {
        $error = "Enter a name (up to 60 characters).";
    } elseif ($problem !== "") {
        $error = $problem;
    } else {
        $new_id = null;

        // Create the account and mark the invite used inside one locked transaction, so one link can't be used twice.
        db()->exec("BEGIN IMMEDIATE");

        try {
            // Check again inside the lock so one link can't be used twice
            $locked = find_open_invite($token);

            if ($locked !== null && find_user_by_email((string)$locked["email"]) === null) {
                $new_id = create_user((string)$locked["email"], $name, post_string("password"), "member");

                $stmt = db()->prepare("UPDATE invites SET used_at = ?, used_by = ? WHERE id = ?");
                $stmt->execute([time(), $new_id, $locked["id"]]);
            }

            db()->exec("COMMIT");
        } catch (Throwable $e) {
            db()->exec("ROLLBACK");

            throw $e;
        }

        // Success: log in as the new person and go to the project list.
        if ($new_id !== null) {
            login_user($new_id);
            redirect("index.php");
        }

        // Someone else got there first: show the 'invalid link' message below.
        $invite = null;
    }
}

page_start("Accept invitation");

// No valid invite (bad, expired or used): show a message and stop.
if ($invite === null) {
    echo "<p class=\"error\">This invite link is invalid, has expired, or has already been used. Ask for a new one.</p>\n";
    page_end();
    exit;
}

show_error($error);
?>
<?php /*
   The form. The email comes from the invite and cannot be changed here.
*/ ?>
<p>You were invited as <strong><?= h((string)$invite["email"]) ?></strong>. Choose a name and password to finish.</p>
<form method="post" action="invite.php">
    <?= csrf_field() ?>
    <?php /*
       The token travels with the form as a hidden field.
    */ ?>
    <input type="hidden" name="token" value="<?= h($token) ?>">
    <label>Your name
        <input type="text" name="display_name" value="<?= h($name) ?>" maxlength="60" required autofocus>
    </label>
    <label>Password (10 to 72 characters)
        <input type="password" name="password" autocomplete="new-password" minlength="10" required>
    </label>
    <label>Confirm password
        <input type="password" name="confirm" autocomplete="new-password" minlength="10" required>
    </label>
    <button type="submit">Create account</button>
</form>
<?php
page_end();

<?php declare(strict_types=1);
/**
 * FILE: invites.php  --  OWNER ONLY: INVITE PEOPLE
 *
 * PURPOSE
 *   The only way new people get accounts. The owner types an email address; the app
 *   creates a one-time link (valid invite_days days, default 7) and shows it ONCE. The
 *   owner copies it, or presses a button that opens a ready-made message in their own
 *   email program. The page also lists recent invites with Pending/Accepted/Expired
 *   status and a Revoke button.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   'Invites' in the navigation (owner only). Two forms post back here: action=create
 *   and action=revoke. The invited person later opens invite.php?token=...
 *
 * WHAT IT CONNECTS TO
 *   Table invites; require_owner() (auth.php); find_user_by_email() (users.php);
 *   the invite.php page that consumes the link.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

// Owner only.
$owner = require_owner();
$error = "";

// Build the full link for a token, from the address the owner is currently using in the
// browser (host name + folder of this script). The host is checked against a safe pattern
// first, because it comes from the request and could be forged.
/**
 * Full URL to invite.php for a token (shown to the owner to copy)
 */
function invite_link(string $token): string
{
    $host = (string)($_SERVER["HTTP_HOST"] ?? "");

    if (preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host) !== 1) {
        $host = (string)($_SERVER["SERVER_NAME"] ?? "localhost");
    }

    $dir = rtrim(str_replace("\\", "/", dirname((string)($_SERVER["SCRIPT_NAME"] ?? ""))), "/");

    return (is_https() ? "https" : "http") . "://" . $host . $dir . "/invite.php?token=" . $token;
}

// A form was submitted.
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    csrf_check();

    $action = post_string("action");

    // 'create': validate the email and refuse if that person already has an account.
    if ($action === "create") {
        $email = normalize_email(post_string("email"));

        if ($email === "") {
            $error = "Enter a valid email address.";
        } elseif (find_user_by_email($email) !== null) {
            $error = "That person already has an account.";
        } else {
            // Make 32 random bytes (64 hex characters) as the secret token. Only its SHA-256 hash goes
            // into the database; the real token exists in the link alone, so a leaked database can't
            // reveal usable links.
            // Only a hash is stored, so the link can be shown once and never recovered from the database
            $token = bin2hex(random_bytes(32));
            $stmt = db()->prepare(
                "INSERT INTO invites (token_hash, email, invited_by, created_at, expires_at) VALUES (?, ?, ?, ?, ?)"
            );
            $stmt->execute([
                hash("sha256", $token),
                $email,
                $owner["id"],
                time(),
                time() + max(1, (int)config("invite_days", 7)) * 86400,
            ]);

            // Keep the link in the session for ONE page view (shown after the redirect), then it's gone.
            $_SESSION["new_invite_link"] = invite_link($token);
            $_SESSION["new_invite_email"] = $email;
            redirect("invites.php");
        }
    // 'revoke': delete a pending invite (accepted ones are kept as a record).
    } elseif ($action === "revoke") {
        $stmt = db()->prepare("DELETE FROM invites WHERE id = ? AND used_at IS NULL");
        $stmt->execute([(int)post_string("id")]);
        redirect("invites.php");
    }
}

// Pick up the just-created link (if any) and immediately forget it.
// Show a freshly created link once, then forget it
$new_link = $_SESSION["new_invite_link"] ?? null;
$new_email = $_SESSION["new_invite_email"] ?? "";
unset($_SESSION["new_invite_link"], $_SESSION["new_invite_email"]);

// The 50 most recent invites for the table below.
$invites = db()->query(
    "SELECT id, email, created_at, expires_at, used_at FROM invites ORDER BY id DESC LIMIT 50"
)->fetchAll();

page_start("Invites", $owner);
show_error($error);

// Show the new-link box.
if (is_string($new_link)) {
    ?>
    <div class="notice">
        <p>Invite created. Copy this link and send it to the person. It is shown only once.</p>
        <p><input type="text" readonly value="<?= h($new_link) ?>" class="wide"></p>
        <?php if (is_string($new_email) && $new_email !== "") : ?>
        <?php
        // Build a mailto: link: a ready-to-send message in the owner's own mail program. Nothing is sent by the server.
        // STEP 13e: the message names who is inviting, so a stranger's email doesn't look like spam.
        $mail_body = "Hi,\r\n\r\nYou're invited to " . (string)config("app_name", "Collab") . " by " . (string)$owner["display_name"] . ". Open this link to choose your name and password. "
            . "It works once and expires in " . (int)config("invite_days", 7) . " days:\r\n\r\n" . $new_link . "\r\n";
        $mailto = "mailto:" . rawurlencode($new_email) . "?subject=" . rawurlencode("Your invitation to " . (string)config("app_name", "Collab"))
            . "&body=" . rawurlencode($mail_body);
        ?>
        <p><a class="button" href="<?= h($mailto) ?>">Email this invite from my mail program</a>
            <span class="hint">Opens a ready-made message in your own mail program; nothing is sent until you press Send there.</span></p>
        <?php endif; ?>
    </div>
    <?php
}
?>
<?php /*
   Form to create an invite.
*/ ?>
<form method="post" action="invites.php">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create">
    <label>Email of the person to invite
        <input type="email" name="email" required>
    </label>
    <button type="submit">Create invite link</button>
</form>
<p class="hint">Links work once and expire after <?= (int)config("invite_days", 7) ?> days. Times are shown in <?= h((string)config("timezone", "UTC")) ?>.</p>

<?php /*
   Invites table.
*/ ?>
<?php if ($invites !== []) : ?>
<?php table_start("Invites", true) ?>
    <thead><tr><th>Email</th><th>Created</th><th>Expires</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($invites as $row) : ?>
        <?php /*
           Work out the Status label for this row.
        */ ?>
        <?php
        if ($row["used_at"] !== null) {
            $status = "Accepted";
        } elseif ((int)$row["expires_at"] < time()) {
            $status = "Expired";
        } else {
            $status = "Pending";
        }
        ?>
        <tr>
            <td><?= h((string)$row["email"]) ?></td>
            <td><?= h(date("Y-m-d H:i", (int)$row["created_at"])) ?></td>
            <td><?= h(date("Y-m-d H:i", (int)$row["expires_at"])) ?></td>
            <td><?= h($status) ?></td>
            <td>
                <?php /*
                   Only pending invites can be revoked.
                */ ?>
                <?php if ($row["used_at"] === null) : ?>
                <form method="post" action="invites.php" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="revoke">
                    <input type="hidden" name="id" value="<?= (int)$row["id"] ?>">
                    <button type="submit">Revoke</button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
<?php table_end() ?>
<?php endif; ?>
<?php
page_end();

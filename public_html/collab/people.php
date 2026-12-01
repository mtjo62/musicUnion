<?php declare(strict_types=1);
/**
 * FILE: people.php  --  OWNER ONLY: EVERYONE WITH AN ACCOUNT
 *
 * PURPOSE
 *   Lists all accounts with their role, project count, audio stored and last login,
 *   and lets an owner switch someone off or back on. Switching off blocks login and
 *   ends open sessions at the next click; nothing the person made is deleted.
 *   STEP 10b: an owner can also make another person an owner ("Make owner") or take owner
 *   rights away ("Remove owner rights"). There is always at least one active owner left.
 *   This is how a group takes over running the site from whoever set it up.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   'People' link in the navigation (shown only to the owner).
 *
 * WHAT IT CONNECTS TO
 *   require_owner() (auth.php), all_users(), set_user_disabled(), set_user_role() and
 *   recent_role_changes() (users.php).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

/**
 * Owner only: everyone with an account, and a way to switch an account off or back on.
 * Switching off stops logins and ends open ones at the next click. Nothing they made is removed.
 */

// Owner only (anyone else gets '403 Owners only').
$owner = require_owner();
$oid = (int)$owner["id"];

// A Switch on/off button was pressed.
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    csrf_check();
    $raw = post_string("user_id");
    $action = post_string("action");

    $target = ctype_digit($raw) && strlen($raw) <= 12 ? (int)$raw : 0;

    if ($action === "make_owner" || $action === "remove_owner") {
        // STEP 10b: owner changes. set_user_role() enforces the rules (always one active owner left; no off accounts).
        $result = set_user_role($target, $action === "make_owner", $oid);
        $messages = [
            "granted" => "Done. That person is now an owner and can use People, Invites, Storage and Email. It takes effect at their next click.",
            "revoked" => "Done. That person is no longer an owner. They keep their account and projects.",
            "nochange" => "Nothing changed: they already have that role.",
            "missing" => "That account can't be changed.",
            "disabled" => "A switched-off account can't be made an owner. Switch it on first.",
            "last_owner" => "There must always be at least one active owner, so the last owner's rights can't be removed. Make someone else an owner first.",
        ];
        flash_set($messages[$result]);

        // If you removed your OWN owner rights you can no longer see this page, so go to the start page.
        redirect($result === "revoked" && $target === $oid ? "index.php" : "people.php");
    }

    // STEP 14: make a one-time password reset link for someone (for when email isn't set up, or they can't get it). Not for owners
    // (an owner who is locked out uses "Forgot your password?"), not for switched-off accounts, not for yourself (use Account).
    if ($action === "reset_link") {
        $stmt = db()->prepare("SELECT id, display_name, role, disabled FROM users WHERE id = ?");
        $stmt->execute([$target]);
        $who = $stmt->fetch();

        if (!is_array($who) || $target === $oid || $who["role"] === "owner" || (int)$who["disabled"] === 1) {
            flash_set("A reset link can't be made for that account.");
        } else {
            $token = reset_create($target, $oid, max(1, (int)config("reset_owner_hours", 24)) * 3600);
            // Kept in the session for ONE page view, like a new invite link; only a hash is stored in the database.
            $_SESSION["new_reset_link"] = public_link("reset.php?token=" . $token);
            $_SESSION["new_reset_person"] = (string)$who["display_name"];
        }

        redirect("people.php");
    }

    // Safety checks: the id is digits, it is not the owner's own account, and the action is one of the two allowed words.
    if ($target > 0 && $target !== $oid && in_array($action, ["disable", "enable"], true)) {
        // Do it, and set a message saying what happened (set_user_disabled itself also refuses to touch an owner).
        flash_set(set_user_disabled($target, $action === "disable")
            ? ($action === "disable" ? "Account switched off. They can't log in; everything they made is kept." : "Account switched back on.")
            : "That account can't be changed. (To switch off an owner, remove their owner rights first.)");
    } else {
        flash_set("That account can't be changed.");
    }

    // Redirect after POST so refreshing the page doesn't resubmit the form.
    redirect("people.php");
}

$msg = flash_take();

// STEP 14: pick up a just-made reset link (shown once) and forget it.
$reset_link = $_SESSION["new_reset_link"] ?? null;
$reset_person = (string)($_SESSION["new_reset_person"] ?? "");
unset($_SESSION["new_reset_link"], $_SESSION["new_reset_person"]);

// Print the page top.
page_start("People", $owner);
?>
<?php if ($msg !== "") : ?><p class="notice"><?= h($msg) ?></p><?php endif; ?>
<?php if (is_string($reset_link)) : ?>
<div class="notice">
    <p>Reset link for <?= h($reset_person) ?>. Copy it and send it to them yourself. It is shown only once, works once, and expires in <?= (int)max(1, (int)config("reset_owner_hours", 24)) ?> hours.</p>
    <p><input type="text" readonly value="<?= h($reset_link) ?>" class="wide"></p>
</div>
<?php endif; ?>
<p class="hint">Switching an account off stops it logging in, and an open login stops working at the next click.
    Their versions, lyrics and history stay exactly as they are, and they stay in their projects' records.
    You can switch it back on any time. Invite someone from the Invites page.</p>
<?php /*
   The table of accounts. Dim rows (class off) are switched-off accounts.
*/ ?>
<?php table_start("People", true) ?>
    <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Projects</th><th>Audio stored</th><th>Last login</th><th></th></tr></thead>
    <tbody>
    <?php foreach (all_users() as $u) : ?>
        <tr<?= (int)$u["disabled"] === 1 ? ' class="off"' : "" ?>>
            <td><?= h((string)$u["display_name"]) ?><?= (int)$u["disabled"] === 1 ? ' <span class="badge muted">Off</span>' : "" ?></td>
            <td><?= h((string)$u["email"]) ?></td>
            <td><?= h((string)$u["role"]) ?></td>
            <td><?= (int)$u["project_count"] ?></td>
            <td><?= h(format_bytes((int)$u["bytes"])) ?></td>
            <td><?= $u["last_login_at"] !== null ? h(date("Y-m-d H:i", (int)$u["last_login_at"])) : "never" ?></td>
            <td>
                <?php /*
                   Switch off / on: only for non-owners (to switch off an owner, remove their owner rights first).
                */ ?>
                <?php if ((int)$u["id"] !== $oid && $u["role"] !== "owner") : ?>
                <form method="post" action="people.php" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="user_id" value="<?= (int)$u["id"] ?>">
                    <input type="hidden" name="action" value="<?= (int)$u["disabled"] === 1 ? "enable" : "disable" ?>">
                    <button type="submit"><?= (int)$u["disabled"] === 1 ? "Switch on" : "Switch off" ?></button>
                </form>
                <?php endif; ?>
                <?php /*
                   STEP 14: "Reset password link" (not for owners, switched-off accounts or yourself). Opens a small explanation first.
                */ ?>
                <?php if ((int)$u["id"] !== $oid && $u["role"] !== "owner" && (int)$u["disabled"] === 0) : ?>
                <details class="assign">
                    <summary>Reset password link</summary>
                    <form method="post" action="people.php" class="taskform">
                        <?= csrf_field() ?>
                        <input type="hidden" name="user_id" value="<?= (int)$u["id"] ?>">
                        <input type="hidden" name="action" value="reset_link">
                        <p class="hint">Makes a one-time link that lets <?= h((string)$u["display_name"]) ?> choose a new password. You send it to them yourself.
                            Their current password keeps working until they use it. Any earlier link for them stops working.</p>
                        <button type="submit">Make a link for <?= h((string)$u["display_name"]) ?></button>
                    </form>
                </details>
                <?php endif; ?>
                <?php /*
                   STEP 10b. "Make owner" opens a small explanation first (a <details> box, no JavaScript) so it can't be done by accident.
                   "Remove owner rights" is one click; the server refuses it if it would leave no active owner.
                */ ?>
                <?php if ($u["role"] !== "owner" && (int)$u["disabled"] === 0) : ?>
                <details class="assign">
                    <summary>Make owner</summary>
                    <form method="post" action="people.php" class="taskform">
                        <?= csrf_field() ?>
                        <input type="hidden" name="user_id" value="<?= (int)$u["id"] ?>">
                        <input type="hidden" name="action" value="make_owner">
                        <p class="hint">An owner can switch accounts off, send invites, see all storage, change email settings
                            and delete any project. Only do this for someone you trust to run the site.</p>
                        <button type="submit">Yes, make <?= h((string)$u["display_name"]) ?> an owner</button>
                    </form>
                </details>
                <?php elseif ($u["role"] === "owner") : ?>
                <form method="post" action="people.php" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="user_id" value="<?= (int)$u["id"] ?>">
                    <input type="hidden" name="action" value="remove_owner">
                    <button type="submit"><?= (int)$u["id"] === $oid ? "Remove my owner rights" : "Remove owner rights" ?></button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
<?php table_end() ?>
<?php /*
   STEP 10b: who was made an owner or lost owner rights, and by whom (newest first).
*/ ?>
<?php $changes = recent_role_changes(); ?>
<?php if ($changes !== []) : ?>
<h2>Owner changes</h2>
<ul class="projects">
    <?php foreach ($changes as $c) : ?>
    <li><?= h((string)$c["by_name"]) ?> <?= $c["action"] === "grant" ? "made" : "removed owner rights from" ?> <?= h((string)$c["person"]) ?><?= $c["action"] === "grant" ? " an owner" : "" ?>
        <span class="hint"><?= h(date("Y-m-d H:i", (int)$c["created_at"])) ?></span></li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>
<?php /*
   STEP 14: who asked for or made password reset links, and whether they were used (newest first).
*/ ?>
<?php $resets = recent_resets(); ?>
<?php if ($resets !== []) : ?>
<h2>Password reset links</h2>
<ul class="projects">
    <?php foreach ($resets as $r) : ?>
    <li><?= h((string)$r["person"]) ?>: <?= $r["by_name"] !== null ? "link made by " . h((string)$r["by_name"]) : "asked for by email" ?>
        <span class="hint"><?= h(date("Y-m-d H:i", (int)$r["created_at"])) ?> &middot;
        <?= $r["used_at"] !== null ? "used " . h(date("Y-m-d H:i", (int)$r["used_at"])) : ($r["replaced_at"] !== null ? "replaced by a newer link" : ((int)$r["expires_at"] > time() ? "not used yet" : "expired unused")) ?></span></li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>
<?php
page_end();

<?php declare(strict_types=1);
/**
 * FILE: email.php  --  OWNER ONLY: EMAIL STATUS AND TESTS
 *
 * PURPOSE
 *   Shows whether email is set up (never shows the password), a table of common
 *   provider settings, and a test: 'Send a test email' to an address the owner types (the box starts with
 *   the owner's own account email, so the installer gets it without touching mail_from). The settings
 *   themselves live in collab_private/config.php, not here. (Step 13c: the site-wide 'email people now'
 *   button was removed; each project page has its own 'Tell them now' button, and cron still works.)
 *
 * HOW A REQUEST REACHES THIS FILE
 *   'Email' in the owner's navigation. The test button posts back here (action=test) and then
 *   redirects so a refresh doesn't send again.
 *
 * WHAT IT CONNECTS TO
 *   send_email(), email_enabled(), mail_address_ok() (mail.php); config() values smtp_*, mail_*, base_url.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

/**
 * Owner only: is email set up, and send a test email to an address of your choice.
 * The settings themselves live in collab_private/config.php; the password is never shown.
 */

// Owner only.
$owner = require_owner();

// A button was pressed.
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    csrf_check();
    $action = post_string("action");

    // 'test': send a short message to the address typed in the box (it starts as the owner's own address) and report success or the exact error.
    if ($action === "test") {
        $to = trim(post_string("to"));

        if ($to === "" || !mail_address_ok($to)) {
            flash_set("That doesn't look like an email address, so no test was sent.");
        } else {
            $r = send_email($to, (string)config("app_name", "Collab") . ": test email",
                "This is a test from " . (string)config("app_name", "Collab") . ".\nIf you can read this, email sending works.\n");
            flash_set($r["ok"] ? "Test email sent to " . $to . ". Check your inbox and spam folder."
                              : "The test failed. " . $r["error"]);
        }
    }

    // Redirect after POST.
    redirect("email.php");
}

// Message to show, whether email is configured, and a tiny helper that turns true/false into yes/no.
$msg = flash_take();
$on = email_enabled();
$yn = static fn(bool $v): string => $v ? "yes" : "no";

page_start("Email", $owner);
?>
<?php /*
   Result message; nl2br keeps line breaks.
*/ ?>
<?php if ($msg !== "") : ?><p class="notice"><?= nl2br(h($msg), false) ?></p><?php endif; ?>
<p><?= $on ? "Email is <strong>set up</strong>." : "Email is <strong>off</strong>: add smtp_host and mail_from to config.php (see UPGRADING-step6b.md)." ?></p>
<?php /*
   Current settings (read from config.php). Password is shown only as 'set: yes/no'.
*/ ?>
<?php table_start("Current email settings") ?>
    <tbody>
        <tr><th>Server</th><td class="wrap"><?= h((string)config("smtp_host", "")) ?: "(not set)" ?>:<?= (int)config("smtp_port", config("smtp_encryption", "starttls") === "ssl" ? 465 : 587) ?></td></tr>
        <tr><th>Encryption</th><td class="wrap"><?= h((string)config("smtp_encryption", "starttls")) ?></td></tr>
        <tr><th>Login</th><td class="wrap"><?= h((string)config("smtp_user", "")) ?: "(none)" ?>, password set: <?= $yn((string)config("smtp_password", "") !== "") ?></td></tr>
        <tr><th>Sent from</th><td class="wrap"><?= h((string)config("mail_from", "")) ?: "(not set)" ?></td></tr>
        <tr><th>Replies go to</th><td class="wrap"><?= h(trim((string)config("mail_reply_to", "")) !== "" && mail_address_ok(trim((string)config("mail_reply_to", ""))) ? trim((string)config("mail_reply_to", "")) : (string)config("mail_from", "")) ?: "(not set)" ?></td></tr>
        <tr><th>Links in emails</th><td class="wrap"><?= h((string)config("base_url", "")) ?: "(base_url not set, so no links, and password-reset emails are off)" ?></td></tr>
        <tr><th>Certificate check</th><td class="wrap"><?= $yn((bool)config("smtp_verify_cert", true)) ?></td></tr>
        <tr><th>Wait before sending</th><td class="wrap"><?= max(0, (int)config("notify_delay_minutes", 10)) ?> minutes after the newest item</td></tr>
    </tbody>
<?php table_end() ?>

<?php /*
   Reference table of typical provider settings; confirm with the provider's own pages.
*/ ?>
<h2>Common settings</h2>
<p class="hint">Starting points only: confirm the details on your provider's own page, and verify your domain with them first.
    Put your own username and password in config.php. Email is optional: the badges and the "Since your last visit" list work without it.</p>
<?php table_start("Common email provider settings", true) ?>
    <thead><tr><th>Where mail comes from</th><th>smtp_host</th><th>smtp_port</th><th>smtp_encryption</th><th class="wrap">Notes</th></tr></thead>
    <tbody>
        <tr><td>Your hosting account's mailbox</td><td>mail.yourdomain</td><td>587 (or 465)</td><td>starttls (ssl on 465)</td><td class="wrap">Needs SPF and DKIM set up for the domain, or mail may land in spam</td></tr>
        <tr><td>SMTP2GO</td><td>mail.smtp2go.com</td><td>587 (or 2525)</td><td>starttls</td><td class="wrap">Free plan; verify your domain; make a separate SMTP user</td></tr>
        <tr><td>Brevo</td><td>smtp-relay.brevo.com</td><td>587</td><td>starttls</td><td class="wrap">Free plan; adds Brevo branding to emails</td></tr>
        <tr><td>Mailgun</td><td>smtp.mailgun.org</td><td>587</td><td>starttls</td><td class="wrap">Free plan; verify your domain</td></tr>
    </tbody>
<?php table_end() ?>

<?php /*
   Troubleshooting note (plain text, no PHP). Added in step 7c; the owner plans to move it into a FAQ later.
*/ ?>
<h2>If an email is slow to arrive</h2>
<p class="hint">Mail to Outlook, Hotmail and other Microsoft addresses is often delayed when your sending domain is new. Your relay
    (for example SMTP2GO) may show the message as &ldquo;Processed&rdquo; while Microsoft answers with a temporary
    &ldquo;451 4.7.0 Temporary server error&rdquo;. That means &ldquo;try again later&rdquo;, not &ldquo;refused&rdquo;. The relay keeps retrying
    for several days, and delivery usually succeeds within hours to a day or two. It tends to clear as the domain sends a little mail steadily.</p>
<p class="hint">What helps: don&rsquo;t send repeated test messages to the same Microsoft address; make sure SPF, DKIM and DMARC are set up for
    your sending domain; and check your relay&rsquo;s activity log, because the app only knows the relay accepted the message, not whether the
    recipient&rsquo;s server has taken it yet. If a message is still stuck after a couple of days, contact your relay&rsquo;s support and quote the 451 line.
    A permanent rejection (a code starting 5) is different: the message will not be delivered and the log will say why.</p>

<?php /*
   Test buttons are only shown once email is configured.
*/ ?>
<?php if ($on) : ?>
<h2>Try it</h2>
<form method="post" action="email.php">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="test">
    <label>Send a test email to
        <input type="email" name="to" value="<?= h((string)$owner["email"]) ?>" maxlength="254" required>
    </label>
    <button type="submit">Send test email</button>
</form>
<p class="hint">The box starts with your own account address; change it to test any inbox. &ldquo;Sent from&rdquo; above (<code>mail_from</code> in <code>config.php</code>) is the address mail
    appears to come from. It is not where the test goes, and it must be a sender your email provider allows (for SES, a verified address or domain).
    Each project page has its own &ldquo;Tell them now&rdquo; button for sending an update to members.</p>
<?php endif; ?>
<?php
page_end();

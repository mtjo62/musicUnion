# Upgrading from step 6a to step 6b (email notifications)

Back up collab_private/data/app.sqlite first. Then upload these, replacing the old copies.
One database change (migration 8) runs automatically the first time any page loads.
Existing members start as "already emailed up to now", so installing this never mails old news.

collab_private/: notify_cron.php (new)
collab_private/src/: app.php, db.php, layout.php, mail.php (new), notify.php (new)
public_html/collab/: account.php (new), email.php (new)

## 1. Add the email settings to collab_private/config.php
Add these lines inside the list, before the closing `];`. Put your own mailbox password in.

    "smtp_host"       => "mail.musicunion.live",
    "smtp_port"       => 587,
    "smtp_encryption" => "starttls",        // "starttls" (port 587), "ssl" (port 465) or "none"
    "smtp_user"       => "admin@your-domain.example",
    "smtp_password"   => "YOUR-MAILBOX-PASSWORD",
    "mail_from"       => "admin@your-domain.example",
    "mail_from_name"  => "musicUnion",
    "base_url"        => "https://musicunion.live/collab",   // no trailing slash; used for links in emails
    "notify_delay_minutes" => 10,           // wait until the newest item is this old, so a burst becomes one email

Optional: "smtp_verify_cert" => false (only if the host's certificate name doesn't match smtp_host
and you can't use the name on the certificate), "smtp_timeout" => 15.
Leave smtp_host out and email is simply off; nothing else changes.

## 2. Set up the scheduled job (cron)
In your host's cron page, add a job every 15 minutes with this command (adjust the path to where
collab_private really is; your host's cron page or file manager shows the full path):

    php /home/YOURUSER/collab_private/notify_cron.php

It runs from the command line only and can't be reached from the web. If your host asks for a
PHP version, pick the same one the site uses. Each run prints one line you can have the host email
you, or ignore.

## What's new
- Email digests: when other people add versions, save lyrics, remove audio or join a project, each
  person gets ONE email per check listing it, grouped by project, with links. Not for your own
  actions, and not for projects you already opened since.
- Account page (new, for everyone): a checkbox to turn these emails off.
- Email page (new, owner only): shows how email is set up (never the password), a "send a test
  email to me" button that reports the mail server's exact answer, and a "check for news and email
  people now" button that does what cron does without waiting.
- Paused projects send nothing. Their news is sent after the project resumes.
- A failed send changes nothing: the next run tries again, and the reason goes to
  collab_private/data/error.log (never the password).

## Check these
1. Email page (owner): shows "Email is set up", your server, user, "password set: yes", and no password.
2. Press "Send a test email". You get it (check spam too). If it fails, the message names the reason:
   cannot connect (host blocks outgoing mail, or wrong host/port), login refused, certificate, etc.
3. Account page: the checkbox is on by default; untick it, save, and it stays unticked.
4. With a second account: person A uploads a version and saves lyrics. Press "Check for news and email
   people now" (or wait for cron). Person B gets ONE email listing both, with a link. Person A gets none.
5. Press the button again: "Nothing to send".
6. Person B opens the project before the check: no email for it.
7. Person B unticks email on the Account page: no email.
8. Pause a project, add something: no email. Resume it: the email comes.
9. Wrong password test (optional): change smtp_password, press test, see "refused the login", change it back.
10. The in-app badges and "Since your last visit" list from 6a still work.
11. If cron is set up: after the next 15-minute mark, the job ran (host's cron log or the emailed line).

## Please check these decisions
- The email lists who did what, version titles and lyric change notes in plain text. Email is not
  private the way the site is. If that is a concern, tell me and I'll make emails say only "3 new
  things in Old Song, open the link".
- The mailbox is admin@your-domain.example. A dedicated address such as noreply@ keeps replies out of
  your inbox. Replies to the app's emails go to the mailbox.
- Change the mailbox password in your host panel once everything works (it was shared in chat),
  and update config.php.
- The sender is hand-written (about 150 lines) and covers the common cases: STARTTLS or SSL,
  PLAIN or LOGIN login, one recipient per message. If your host turns out to need something
  unusual, PHPMailer can replace mail.php without changes elsewhere.

## Known limitations
- Needs cron. Without it, only the owner's "check now" button sends.
- If the host blocks outgoing SMTP from scripts, nothing here can send; the test button will say so.
- Invites are still copied and sent by hand (no invite emails yet); no password reset yet.
- Removed members and setting changes still aren't recorded, so they are never emailed.

Tested: a real PHP 8.3 server and a local fake mail server (plain login, STARTTLS, SSL, refusals,
spoofed header attempts, dot-stuffing, accents), 48 checks for email, 203 app, 54 formats, 7 for the
6a to 6b upgrade, plus the earlier upgrade paths. Not tested: your host's mail server.

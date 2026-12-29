# musicUnion: private audio collaboration

A small, private, invite-only web app for sharing song versions and lyrics in a small group, and for
keeping a clear record of how a song was made: who did what, when, and with which tools (including AI).
Plain PHP and SQLite, no libraries, runs on ordinary shared hosting.

> **New here?** Start with [INSTALL.md](INSTALL.md) (step-by-step setup), [FAQ.md](FAQ.md) (common questions) and [DESIGN-DECISIONS.md](DESIGN-DECISIONS.md) (why it is built this way). Members of a running site find a plain-language guide at `howto.php` ("How to use musicUnion", linked from the start page).

What each step added (the UPGRADING-stepN.md files have the details):
1. Config, database, login, one-time owner setup, invite links.
2. Projects, members, start page, pause.
3. Audio versions, player, downloads, delete audio.
4. Lyrics with revisions and compare, CSV export, per-project accepted formats and storage limits, storage pages.
5. Provenance (AI tool, prompt, made-from, file fingerprints) and a printable project history.
6. Notifications: "N new" badges and a "Since your last visit" list; optional email digests (6b).
7. Security pass; People page (switch accounts off/on); delete a project; change your password;
   "email this invite" button; email provider presets.
7b. Email polish: Reply-To, List-Unsubscribe and Auto-Submitted headers, mailto links.
7c. Email page troubleshooting note (slow delivery to Microsoft addresses).
7d. "Email an update now" button (any project member; works without cron).
7e. "Others haven't been told yet" banner on project pages and the start page.
7f. "Print these lyrics" button (adds print.js, a tiny JavaScript file).
7g. Optional cron.php: start the email digest from a web address with a secret key.
8. Approvals and locks: the project's creator can approve a version or a lyric revision (with a note,
   withdrawable) and lock the lyrics and/or uploads. All of it is recorded in the History.
9. Project archive: the delete page has a "Download project archive (zip)" button (audio, versions list,
   lyrics, history, README) so a copy can be kept before deleting. Needs no zip extension and no temporary file.
10. Tasks: any member can assign a task (title, optional note and due date) to any member, themselves included.
    Open tasks show on the project page and the start page; done/reopen is recorded; tasks count as news.
10b. More than one owner: an owner can make another person an owner (and remove owner rights) on the People page.
    There is always at least one active owner; every change is listed under the People table.
11. Project page: created date; the creator can edit the title and note (the old wording stays in the History);
    storage details for the manager only, with 75% / 95% / "very big" warning banners (owners see the serious ones with an
    "Email the manager" button); the start page shows a small "Not emailed yet" badge instead of a full banner, and only new
    versions, lyric revisions and tasks raise it.

> **Status:** built through step 20; steps 1 to 15 run on the owner's live host. Back up
> `collab_private/data/` before every upgrade. Every file carries explanatory comments
> (see ARCHITECTURE.md for the map); the owner has asked to keep them for now.
> DESIGN-DECISIONS.md explains why the app is built the way it is.

## Requirements

- PHP 8.1 or newer, with the `pdo_sqlite` and `mbstring` extensions. Developed and tested on PHP 8.3, and run without errors on PHP 8.5.12; 8.1 itself has not been run
  (email also uses `openssl`, which almost every host has)
- HTTPS on the live site (cookies are marked secure)

## Folder layout

```
/home/you/
├── collab_private/          <- OUTSIDE the public web folder
│   ├── config.php           <- edit this (config.example.php lists every setting)
│   ├── notify_cron.php      <- optional: run from the host's cron for automatic digests
│   ├── .htaccess            (blocks access if this folder is ever exposed)
│   ├── src/                 (application code)
│   └── data/                (created automatically: app.sqlite, audio/, sessions/, error.log)
└── public_html/
    └── collab/              <- the only folder visitors can reach
        ├── _boot.php        <- points at collab_private (edit if your layout differs)
        ├── index.php  login.php  logout.php  invite.php  invites.php  setup.php  account.php
        ├── people.php  email.php  storage.php  project.php  project_new.php  project_delete.php
        ├── version_new.php  version_delete.php  audio.php  lyrics.php  lyrics_edit.php
        ├── lyrics_compare.php  export.php  history.php
        ├── approve.php      <- step 8: approve / withdraw / lock / unlock (project creator)
        ├── storage_notify.php <- step 11: owner emails a project manager about storage
        ├── task.php         <- step 10: assign / done / reopen a task
        ├── project_archive.php  <- step 9: streams the archive zip (POST from the delete page)
        ├── cron.php         <- optional: digest by web address (needs "cron_key" in config.php)
        ├── print.js  style.css
        (recover.php: NOT shipped; you copy it from recover-owner.php.example only in an emergency, see "If the only owner is locked out")
        └── .htaccess        (contains RewriteEngine Off on hosts that rewrite .php to .html)
```

If your host does not let you create a folder next to `public_html`, put `collab_private` inside it and
rely on its `.htaccess`. That is a weaker setup, and it does not work on nginx (which ignores `.htaccess`):
there the database and audio files can be downloaded. Check that
`https://yoursite/collab_private/data/app.sqlite` returns an error and never offers a download. See
`INSTALL.md`, "If your host runs nginx".

## Setup

1. Upload both folders as laid out above. Copy `config.example.php` to `collab_private/config.php` and edit it.
2. Set `setup_code` to a long random string.
3. Open `https://yoursite/collab/setup.php` and create the owner account using that code.
4. **Delete `setup.php`.** It refuses to run once a user exists, but it has no reason to stay.
5. **Check the upload limit (see "The upload limit" below).** The default is 12 MB per file. Leave it unless you have tested more.
   Each new project also starts with a storage limit (`default_project_limit_mb`, default 500 MB). Only the site owners can
   change a project's limit (Storage page); a project's manager sees the limit and can press "Ask the owners for more space".
6. Log in, open **Invites**, enter a collaborator's email. Copy the link to them, or press
   "Email this invite from my mail program".

## The upload limit (read this before inviting anyone)

`max_upload_mb` in `collab_private/config.php` is the biggest single audio file the app accepts. **12 is the default and the safe
starting point.** Many shared hosts run a web firewall (ModSecurity) that refuses any upload over about 12.5 MB with a plain
"500 Internal Server Error" page before the app can say anything. The setup page and your first start page remind you of the
current limit, and the upload page tells people the limit and warns about an over-size file before it starts.

- To go higher, set `max_upload_mb`, then upload a test file of that size right away. If you get a 500 page, set it back and
  ask your host to raise its limit (see Troubleshooting). Prefer asking for a raised limit over asking for the firewall to be
  switched off: switching it off for the whole domain is a security risk (explained in Troubleshooting).
- MP3 (demos) and FLAC (production) fit comfortably: a FLAC is about half the size of the same WAV. Free tools such as
  Audacity convert WAV to FLAC.

## Updating, archiving and backups: leave `collab_private/data/` alone

Everything the app keeps lives in `collab_private/data/`: the database (`app.sqlite`), the sessions and the `audio` folder. When you install an update, copy the new code over the old code and **never delete, replace or move the `data` folder or your `config.php`**. If you archive or tidy old copies of the app, archive only the code folders. If the `audio` folder is deleted, the app quietly makes a new empty one and your versions show "audio file missing" (see below). For a backup, copy the whole `data` folder as it is, database and audio together, and keep your original exports until a project is finished.

## Wide tables on a phone

Tables (People, Invites, Storage, Email settings, lyrics History, Files) scroll sideways inside their own box on a narrow screen, with the first column pinned, instead of squeezing their text. The code is `table_start()` and `table_end()` in `src/layout.php`; the look is the `.table-wrapper` rules in `style.css`. Columns that hold long notes are marked `class="wrap"` and may wrap.

## Keeping the app out of search engines

musicUnion is a private app, not a web page. Every page and download (audio included) sends a "noindex, nofollow, noarchive, nosnippet" instruction, and every page carries the same meta tag, so well-behaved search engines and archivers leave it alone. `robots.txt.example` is an optional extra: copy it to the top of your website's public folder as `robots.txt` (see the notes inside it; if the same domain has a public website, use the folder line instead of blocking everything).

Honest limits: this is a request, and nothing can make a login page invisible to someone who already knows the web address. The protection is the invite-only login, the strict session cookie, and that nothing but the login page is readable without signing in. Don't paste the app's address into public places.

## If an audio file goes missing

Audio files sit in `collab_private/data/audio/` under random names. If one disappears for a reason outside the app (a host clean-up or malware scan, a folder deleted or restored by mistake), the version's record is still there but there is nothing to play. The site owner sees a banner on the start page, and **Admin settings > Files** lists every version whose file is missing. (Audio that someone removed on purpose with "Delete audio" is not listed; the history shows those.)

If the uploader or the project creator still has the original file, the version shows "put it back here". The file is accepted only if its size and SHA-256 fingerprint match what was recorded when it was first uploaded; anything else is refused and nothing is saved. Versions uploaded before fingerprints were recorded (the earliest ones) are checked by size and file name instead, and the history says so. One uploaded file fills in every other missing version it fits that you are allowed to repair. The repair is recorded in the project history. It works even while uploads are locked, because it restores an existing file and doesn't add a new version. **Keep your original exports** until you are sure a project is finished: the app can verify a file against its record, but it can't recreate one.

## Inactive projects (nothing happens by itself)

musicUnion is for documenting how songs were made, not for storing abandoned projects. When a project has had no activity for a long time, the site owner gets a banner on the start page with a button for the next step. Each step is a button press; there is no scheduled job and **nothing is ever deleted automatically**.

1. After 60 days with no activity: **send an inactivity notice** (emails the members; they also see a note on the project page).
2. 30 days later: **lock the project** (uploads and lyrics) and email the members. From now on every member can download the whole project as a zip from its page.
3. 30 days later: **send a final notice** that the project may be deleted.
4. 30 days later: the owner may delete it from the usual delete page (it asks them to type the title).

"Activity" means new versions, lyrics revisions, approvals, tasks and members added, plus locking or unlocking by a person. Logging in and looking do not count. Any activity ends the wind-down and the project is simply active again. Paused projects are never flagged. The four numbers are in `config.php` (`inactive_notice_days`, `inactive_lock_days`, `inactive_final_days`, `inactive_delete_days`); set `inactive_notice_days` to 0 to switch the feature off. If email isn't set up, the buttons still work and tell you nobody was emailed.

## Choosing how to send email (all optional)

The app is fully usable with no email at all. The start page shows "N new" per project and each project
shows what changed since your last visit. Three levels, simplest first:

1. **None.** Nothing to set up.
2. **"Email this invite" button.** Opens your own mail program with the invitation filled in. Nothing to set up.
3. **Update emails.** Each person gets one summary of what others did. This needs an SMTP login in
   `config.php`. By default the emails go out when a project member presses **Email an update now**; the
   "Others haven't been told yet" banner reminds people to press it. No scheduler is needed.
   *Optional, fully automatic:* run `php /path/to/collab_private/notify_cron.php` from your host's cron every
   ~15 minutes, or (if your host's cron won't cooperate) set `"cron_key"` in `config.php` and have a free
   pinger service such as cron-job.org request `https://yoursite/collab/cron.php?key=YOUR-KEY` every 15 minutes.
   Sources: a mailbox on your own domain, or a free email service (SMTP2GO, Brevo, Mailgun and others).
   Whichever you choose, the sending domain needs SPF and DKIM records, which the provider shows you; without
   them mail may land in spam. The owner's **Email** page lists common settings, sends a test message and
   reports the mail server's exact answer if something is wrong.

Before choosing a provider, make sure you have a mailbox on your own domain: services check it when you sign up.

## Local testing (Wampserver)

- In `config.php` set `"cookie_secure" => false`, or the login cookie won't be stored over plain http.
- If your folders aren't laid out as above, edit the `define("PRIVATE_DIR", ...)` line in `_boot.php`.
- Make sure `pdo_sqlite` and `mbstring` are ticked in the PHP extensions menu.

## Moving to a new domain or host
See [MOVING.md](MOVING.md): what to copy, what changes for people, and a test list.

## Handing the site over to someone else

The first account (made by `setup.php`) is an **owner**. Owners can make other people owners on the **People** page,
so a group can take over running the app from whoever set it up:

1. The new person gets an account (an invite from the Invites page) and the current owner presses **Make owner** next to their name.
2. The new owner checks they can see People, Invites, Storage and Email.
3. The old owner presses **Remove owner rights** next to their own name, or the new owner removes them. The app always keeps one active owner. To switch an old owner's account off completely, remove their owner rights first, then use **Switch off**.

Being an owner inside the app does **not** remove the access of whoever runs the hosting. They still hold the hosting login,
`collab_private/config.php` (email password, setup code) and the database in `collab_private/data/`. For a complete handover:
move the hosting account (or copy both folders to hosting the group controls), then change the email password and any other secrets in `config.php`,
and tell people if the web address changes.

## What is protected

- Prepared statements for every query; output escaped everywhere
- Passwords hashed with `password_hash()` (10 to 72 characters); changing one logs out every other device
- CSRF token on every form; log out is a POST
- New session ID on login; idle timeout; sessions kept in the private data folder
- Login throttling (per email and per address, also on the password-change form) and equal timing for known and unknown emails
- Invite tokens stored only as hashes; single use; checked again inside a database lock
- Switched-off accounts stop working at their next click
- Audio and lyrics are served only to members of the project; files sit outside the web folder under random
  names, and their real type is checked, not just the file name
- Lyric revisions are append-only; a stale save is refused instead of overwriting
- Deleting a project needs its creator (or the owner) and the project's title typed in; nothing else is deleted
- The archive download is a POST (not a link), limited to the same people who may delete, and built from the records at that moment
- CSV export neutralises spreadsheet formulas
- Emails are built from fixed text and the recipient's own address; line breaks can't be injected into headers
- Every upload gets a SHA-256 fingerprint; the project history is built from the real records
- Only owners change a project's storage limit (checked on the server); a manager's request is one short, recorded message, one a day
- Storage warnings are shown to the manager and owners only; the email button is owner-only, POST + CSRF, and respects the manager's alert setting
- Owner changes are owner-only, checked on the server, recorded, and can never remove the last active owner
- Approvals and locks are creator-only (checked on the server), append-only, and the lock checks sit inside the save routines
- Strict Content-Security-Policy, HSTS over HTTPS, and other security headers
- Errors are logged to `data/error.log`, never shown

## Troubleshooting

**Uploads over about 12 MB show a plain "500 Internal Server Error" page (smaller files work).**
This is not a fault in the app or in PHP. Many hosts run a web firewall (ModSecurity) that refuses any request over a
fixed size, often 12.5 MB (13107200 bytes), before the app ever sees it. The host's error or firewall log shows
`Request body (Content-Length) is larger than the configured limit (13107200)`. Switching the firewall off or excluding
rules in the control panel usually does not change it, because the limit is a server-wide setting.
What to do, best option first:
1. **Keep the limit.** Leave `max_upload_mb` at 12. MP3 and FLAC fit easily, and nothing needs changing on the host.
2. **Ask your host to raise the firewall's request limit** (`SecRequestBodyLimit`, to at least 134217728 = 128 MB) or to exempt
   `version_new.php` from it. This keeps the firewall on and lets bigger files through. It is the better request.
3. **Ask your host to turn the firewall off for your domain.** This works (one install tested it: a 50 MB upload went through),
   but read the warning below first.

**Warning: switching the firewall (ModSecurity) off for the whole domain is a security risk.** It removes a layer of automatic
filtering for every page on the site, not just uploads. This app has its own protections (login checks, security tokens,
a strict content policy, no outside code), which makes the risk smaller for a small private site, but it is not zero, and it is
your decision. Also, a host's change may not last: in the install that tested this, turning the firewall back on in the
control panel brought the 12.5 MB limit back, and turning it off again in the panel did not undo that. If you do get it
switched off, do not switch it on again unless you are ready to ask the host again.

## Known limitations

- Password reset by email needs email set up and `base_url` in config.php; without email the owner makes a reset link on the People page
  (see "Forgotten passwords", including "If the only owner is locked out").
- Throttling is simple: someone can lock out a known email for 15 minutes.
- If the host puts all visitors behind one proxy address, the per-address limit is shared.
- `data/error.log` is never trimmed; delete it now and then.
- Removed project members and changes to pause/format/storage settings aren't recorded, so they never appear in the history.
- Back up by copying `collab_private/data/` (the database and the audio folder).

## Footer, Terms of Service and About pages
Every page ends with a centered footer: one line about the app and two links. **About musicUnion** is always there (`about.php`): it describes the software and carries the acknowledgements, and its text lives in the code on purpose, so a site owner cannot edit it. **Terms of Service** appears only if you publish it: copy `collab_private/terms.example.html` to `collab_private/terms.html` and edit the copy with your host's File Manager or FTP (the page is `terms.php`). Delete the file to remove the page and its link. The template is plain-language boilerplate, not legal advice; adapt it to how you run your site. Both pages use the normal layout and `style.css`, and anyone may read them without logging in. `howto.php` ("How to use musicUnion", linked from the start page) is a third fixed-text page of the same kind, written for new members.

## Forgotten passwords
Login has a "Forgot your password?" link. With email set up, the person gets a one-time link (default 60 minutes) and chooses a new password; the page always shows the same answer so it can't reveal who has an account, and requests are limited per email and per address. Without email, an owner makes a one-time link for a member on the **People** page ("Reset password link", default 24 hours) and sends it to them. Owners reset their own password through "Forgot your password?", so **keep email working on your site** (the Email page can send a test). A password is also refused if it is on the built-in list of very common ones or is built from the person's own email or name. Settings: `reset_email_minutes` and `reset_owner_hours` in config.php. Emailed links are only sent when `base_url` is set in config.php.

### If the only owner is locked out
If every owner has lost their password and email can't deliver a reset link, use the emergency page that ships NEXT TO the app, not in it:
1. Make sure `setup_code` in config.php is a long random value (20+ characters). If it is shorter the recovery page refuses to work.
2. Copy `recover-owner.php.example` to `public_html/collab/recover.php` (new name, no `.example`).
3. Open `https://your-site/collab/recover.php`, type the owner's email and the `setup_code` from config.php.
4. Open the one-time link it shows (valid 1 hour), choose a new password, log in.
5. The page locks itself once it has made a link (it won't make another). **Delete `recover.php` yourself immediately.** Never leave it on the server. To use a fresh copy later, also delete `collab_private/data/recover.used`.
It only works for an active owner account and only with the code from config.php, and wrong tries are slowed down like login attempts.


## A comment-free copy (optional)
Every source file is full of explanatory comments, on purpose. If you want a smaller copy without them for a server, run `php tools/strip-comments.php /path/to/new-empty-folder --check`. It never changes your source files: it writes a new folder with every comment removed from the PHP and JavaScript files (each keeps one line with the copyright and licence notice), and with `--check` it proves that only comments and spacing differ. Settings documentation in `config.example.php`, `.htaccess` files, `style.css` and the documents are left as they are. For a full check, run the test suite against the copy: `REPO=/path/to/new-folder bash tests/run_all.sh`.

## Licence
musicUnion is free software under the **GNU Affero General Public License, version 3 or (at your option) any later version** (AGPLv3+), Copyright (C) 2026 Mike Jordan. You may use, study, change and share it. If you run a modified version for other people over a network, the AGPL asks you to offer them your modified source. The full terms are in the `LICENSE` file at the top of the project; the program comes with no warranty. Each source file carries a short notice in its header.

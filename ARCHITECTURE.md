# musicUnion: how the app is put together

A map for reading the code from top to bottom. Every source file also starts with a
`FILE:` comment block that says what it is for, how a request reaches it and what it
connects to. This document is the big picture those blocks fit into.

---

## 1. The one-paragraph version

A visitor's browser asks for a page such as `project.php?id=3`. The web server runs that
PHP file. Every page begins by loading a shared "bootstrap" that sets up settings,
security headers and the login session, and makes every function in the app available.
The page then asks "who is this?", asks "are they allowed to see this?", reads or writes
the SQLite database through small helper functions, and prints HTML. There is
almost no JavaScript (one tiny file, `print.js`, powers the Print button on the lyrics page), no framework and no third-party code: PHP, one SQLite file, one stylesheet.

---

## 2. Folder layout (two folders, on purpose)

```
/home/you/
├── public_html/collab/        <- PUBLIC. The web server serves these. Only "pages" live here.
│   ├── _boot.php              the doorway into the private code
│   ├── index.php, login.php, project.php, ...   (one file per page)
│   ├── style.css              all styling
│   ├── print.js               tiny JavaScript #1: makes the Print button open the print dialog
│   ├── upload_check.js        tiny JavaScript #2: warns about an over-size file before the upload starts
│   ├── cron.php               OPTIONAL: runs the email digest when requested with the secret cron_key
│   └── .htaccess              web-server rules (no folder listing, hide _files)
│
└── collab_private/            <- PRIVATE. NOT reachable by URL. Holds all the real logic.
    ├── config.php             YOUR settings (passwords!). Never shared, never in the zips.
    ├── notify_cron.php        command-line script for the email digest (run by cron)
    ├── .htaccess              second lock, in case this folder is ever exposed
    ├── src/                   the shared code, split by subject (section 5)
    └── data/                  created automatically at first run
        ├── app.sqlite         THE DATABASE (one file)
        ├── audio/             uploaded audio, random file names, closed to the web
        ├── sessions/          login sessions
        ├── error.log          PHP errors (never shown to visitors)
        └── notify.lock        stops two digest runs overlapping
```

**Why two folders?** Anything inside `public_html` can be requested by anyone. Putting the
code, the database and the audio *outside* it means a mistake in a web-server rule can
never expose them. The public pages are thin: they call functions in `src/`.

---

## 3. What happens on every request

```
browser
  │  GET /collab/project.php?id=3
  ▼
public_html/collab/project.php
  │  require "_boot.php"
  ▼
_boot.php            defines PRIVATE_DIR (where the private folder is)
  │  require src/app.php
  ▼
src/app.php          the BOOTSTRAP, in this order:
  1. config()               read config.php (once per request)
  2. make sure data/ exists
  3. error handling         errors go to data/error.log, never on screen
  4. time zone
  5. security headers       CSP, no-framing, no-sniffing, HSTS
  6. session_start()        PHP's login memory, stored in data/sessions
  7. require every file in src/   -> all functions now exist
  ▼
back in project.php
  │  $user    = require_login();          not logged in? -> redirect to login.php
  │  $project = require_project($user);   not a member?   -> 404
  │  (POST only) csrf_check();            forged form?    -> 403
  │  read/write the database via src/ functions
  ▼
page_start() ... HTML ... page_end()      the page is printed
```

Three "gates" protect almost every page, always in this order:

| Gate | Function | Refuses with | Defined in |
|------|----------|--------------|-----------|
| Are you logged in? | `require_login()` / `require_owner()` | redirect to login / 403 | `src/auth.php` |
| Are you a member of *this* project? | `require_project()` → `find_project_for_user()` | 404 | `src/projects.php` |
| Did this form really come from our page? | `csrf_check()` | 403 | `src/csrf.php` |

The membership check is a database JOIN against `project_members`, so it cannot be
forgotten on one page and remembered on another: every project page goes through the same
function. A non-member gets the same "404 Not found" as for a project that does not
exist, so nobody can probe which project ids are real.

The command-line cron script `notify_cron.php` also loads `src/app.php`; because there is
no browser, the headers/session part is skipped (`PHP_SAPI === "cli"`).

Email updates normally go out when a member presses "Email an update now" (project.php,
action=notify -> `notify_run()`). `public_html/collab/cron.php` is the optional web-address
version of the cron script: it answers 404 unless the request carries the `cron_key` from
`config.php` (20+ characters, compared with `hash_equals`), then calls the same `notify_run()`.
The owner has chosen NOT to run any scheduler; both cron entry points are optional extras.

---

## 4. The database (SQLite, `data/app.sqlite`)

One file, opened by `db()` in `src/db.php`. The structure is created and upgraded by
numbered **migrations** in that file; the version number is stored inside the database
itself (`PRAGMA user_version`, currently **10**). To change the structure you add the next
number; you never edit an old one.

### Tables and how they relate

```
users ──────────────┬─< project_members >──┬── projects
  id                │     project_id       │     id
  email (unique)    │     user_id          │     title, note
  display_name      │     added_at         │     created_by ──> users
  password_hash     │     last_viewed_at   │     status (active/paused), paused_*
  role (owner/member)│    last_notified_at │     last_activity_at/by
  disabled          │                      │     storage_limit_mb, allowed_formats
  email_notify      │                      │
  password_changed_at│                     ├──< versions            (audio versions)
  created_at, last_login_at                │     version_number (1,2,3… per project)
                                           │     title, stage, note, tempo_key
invites                                    │     ai_used, ai_note, ai_tool, ai_prompt
  token_hash (SHA-256 of the link token)   │     source_version_number ("made from")
  email, invited_by, created_at            │     sha256, size_bytes, format
  expires_at, used_at, used_by             │     stored_name (random file name) / original_name
                                           │     uploaded_by/at, audio_removed_at/by
login_attempts                             │
  bucket ("ip:…" or "email:<hash>")        └──< lyric_revisions     (append-only)
  attempted_at                                   revision_number, body, summary
                                                 created_by/at, ai_assisted, ai_tool
                                           │
                                           ├──< approvals           (append-only, step 8)
                                           │     item_type (version/lyrics), item_number
                                           │     action (approve/withdraw), note, fingerprint
                                           │     created_by/at
                                           │
                                           ├──< tasks               (written once, step 10)
                                           │     title, note, due_date, assigned_to, created_by/at
                                           │      └──< task_events    (append-only: done / reopen)
                                           │
                                           └──< project_locks       (append-only, step 8)
                                                 area (lyrics/uploads), action (lock/unlock)
                                                 note, created_by/at
```

Key ideas to hold on to:

* **Membership is a row in `project_members`.** Everything a user can see hangs off it.
* **Nothing is overwritten.** A new audio upload is a new `versions` row; saving lyrics is a
  new `lyric_revisions` row. "Delete audio" removes the *file* and stamps
  `audio_removed_at`, but the row stays, so the history is always complete.
* **Approvals and locks are records too (step 8).** Approving, withdrawing, locking and unlocking
  each add a row to `approvals` / `project_locks`; nothing is edited. The CURRENT state of an item or
  an area is simply its newest row (highest `id`). The row's `fingerprint` is the SHA-256 of the
  approved file (versions) or lyric text (lyrics) at that moment.
* **History is not stored separately.** The History page and the email digest are *built
  from* these tables each time (`project_history()` in `src/history.php`), so they can
  never disagree with the real data.
* **Only hashes are stored** for passwords (`password_hash`) and for invite links
  (`token_hash`).
* **`last_viewed_at`** (per person, per project) drives the "New" / "3 new" badges.
  **`last_notified_at`** remembers when each person was last emailed.

---

## 5. File-by-file guide

### `collab_private/src/` (the shared code, loaded by `app.php`)

| File | Job | Main functions |
|------|-----|----------------|
| `app.php` | Bootstrap: settings, errors, headers, session, loads the rest | `config()` |
| `helpers.php` | Small tools used everywhere | `h()` (escape HTML), `redirect()`, `post_string()`, `clean_text()`, `normalize_email()`, `password_problem()`, `flash_set()/flash_take()`, `format_bytes()`, `ini_bytes()` |
| `db.php` | Database connection and migrations | `db()`, `migrate()` |
| `csrf.php` | Form-forgery protection | `csrf_field()`, `csrf_check()` |
| `users.php` | Account records | `find_user_by_email()`, `create_user()`, `all_users()`, `set_user_disabled()`, `set_user_role()` (step 10b), `change_password()` |
| `auth.php` | Login, logout, "who is this?", throttling | `current_user()`, `require_login()`, `require_owner()`, `login_user()`, `verify_login()`, `login_blocked()`, `record_failure()` |
| `projects.php` | Projects and membership | `create_project()`, `find_project_for_user()`, `require_project()`, `user_projects()`, `add_member()`, `pause_project()`, `delete_project()` |
| `versions.php` | Audio versions, upload checks, storage limits, streaming helpers | `create_version()`, `detect_audio_format()`, `max_upload_bytes()`, `version_file_path()`, `parse_byte_range()`, `remove_version_audio()` |
| `lyrics.php` | Lyrics with revisions | `add_lyric_revision()` (conflict-safe), `diff_lines()`, `normalize_lyrics()` |
| `approvals.php` | Approvals and locks (step 8) | `approve_item()`, `withdraw_approval()`, `set_project_lock()`, `area_is_locked()`, `approval_map()`, `lock_state()` |
| `storage_alerts.php` | Storage warnings (step 11): levels, wording, who sees what | `storage_alert()`, `storage_alert_text()`, `manager_storage_alerts()`, `owner_storage_alerts()` |
| `tasks.php` | Tasks (step 10) | `create_task()`, `task_list()`, `set_task_state()`, `my_open_tasks()`, `task_problem()` |
| `archive.php` | Project archive zip (step 9): streaming store-only zip writer + content builders | `archive_entries()`, `archive_send()` |
| `history.php` | The timeline and "what's new" logic | `project_history()`, `history_summary()`, `events_since()`, `event_summary()` |
| `mail.php` | Hand-written SMTP email sender | `send_email()`, `email_enabled()` |
| `notify.php` | Email digests | `notify_run()`, `pending_notifications()` |
| `layout.php` | Page frame HTML | `page_start()`, `page_end()`, `show_error()`, `notify_box()`, `notify_overview()`, `approval_form()`, `lock_controls()` |

Read order that makes sense: `app.php` → `helpers.php` → `db.php` → `auth.php` →
`projects.php` → `versions.php` → `lyrics.php` → `approvals.php` → `history.php` → `mail.php` → `notify.php`.

### `public_html/collab/` (the pages)

| Page | Who | What it does |
|------|-----|-------------|
| `_boot.php` | (never opened directly) | Points at the private folder, loads `app.php` |
| `setup.php` | first visitor, once | Creates the owner account (needs `setup_code`); 404 afterwards |
| `login.php` / `logout.php` | everyone | Log in (throttled) / log out (POST only) |
| `invite.php` | invited person | Accept an invite link, choose name + password |
| `index.php` | members | Your project list with New/“N new”/Paused badges |
| `project_new.php` | members | Create a project |
| `project.php` | members (admin forms: creator) | The hub: since-last-visit, versions, lyrics, members, formats, limit, pause |
| `version_new.php` | members | Upload a version (all the checks) |
| `audio.php` | members | Streams audio with Range support; the only way to reach a file |
| `version_delete.php` | uploader / creator | Delete one version's audio, keep the record |
| `lyrics.php` / `lyrics_edit.php` / `lyrics_compare.php` | members | View / save a new revision / diff two revisions |
| `history.php` | members | Printable provenance timeline (now includes approvals and locks) |
| `approve.php` | project creator | Step 8: handles Approve / Withdraw / Lock / Unlock, then returns to project.php or lyrics.php |
| `export.php` | members | CSV of versions |
| `storage.php` | members (per project) / owner (site-wide) | Where the space is going |
| `project_delete.php` | creator / owner | Delete a whole project after typing its title; also the archive button, size notice and "last requested" note |
| `storage_notify.php` | owners | Step 11: emails a project's manager a storage warning (POST) |
| `task.php` | members | Step 10: handles Assign / Done / Reopen, then returns to the project or start page |
| `project_archive.php` | creator / owner | Step 9: POST only; streams the project archive zip |
| `account.php` | you | Email preference, change password |
| `people.php` | owner | List accounts, switch on/off, make owner / remove owner rights (step 10b) |
| `invites.php` | owner | Create / revoke invite links |
| `email.php` | owner | Email status, test email to a typed address (starts as the owner's own) |
| `style.css` | | All styling (including how pages look when printed) |
| `print.js` | | Tiny JavaScript #1: the Print button on the lyrics page |
| `upload_check.js` | | Tiny JavaScript #2: size warning before an upload starts (limit passed in data-max-bytes) |
| `cron.php` | | OPTIONAL: web-triggered digest (needs `cron_key`); same job as `notify_cron.php` |

### Outside `src/`

* `collab_private/notify_cron.php`: run by the server's cron; calls `notify_run()`. Optional.
* `public_html/collab/cron.php`: same job started by a web request with the secret key. Optional.
* `collab_private/config.php`: **your** settings. `config.example.php` is the template
  with every setting explained.

---

## 6. Following one feature all the way through

### A. Logging in
1. `login.php` (POST) → `csrf_check()` → `normalize_email()`.
2. `login_blocked()` counts recent rows in `login_attempts`; too many → refuse.
3. `find_user_by_email()` → `verify_login()` (`password_verify` against the stored hash).
4. Success: `clear_failures()`, `login_user()` (new session id, store `user_id`, `login_at`).
   Failure: `record_failure()` and a deliberately vague message.
5. Every later request: `current_user()` reads `user_id` from the session, reloads the
   account from the database, enforces the idle timeout, the disabled flag and the
   "password changed since you logged in" rule.

### B. Uploading a version
1. `version_new.php` → `require_project()` (membership) → on POST `csrf_check()`.
2. Text fields are cleaned and length-checked.
3. The file: PHP error code, genuine upload, not empty, under the per-file limit, extension
   allowed (app, site, project), **real format sniffed from the first bytes**, project cap,
   site cap.
4. `move_uploaded_file()` into `data/audio/` under a random name; `file_sha256()`.
5. `create_version()` inserts the row (number = MAX+1 inside a locked transaction) and
   bumps the project's last activity. If the insert fails the file is deleted again.

### C. Playing audio
`audio.php?id=N` → `find_version_for_user()` (membership JOIN) → `version_file_path()` (strict
name pattern) → `parse_byte_range()` → send headers and the requested bytes in chunks.

### D. Two people editing lyrics
The editor form carries a hidden `base` (the revision it started from).
`add_lyric_revision()` takes the database write lock, compares `base` with the current
latest; a mismatch returns `conflict` and **nothing is written**. A match inserts
revision N+1.

### E. The email digest (two ways to start it)
Besides cron, any member can press **"Email an update now"**. The reminder box ("Others haven't been
told yet. Bob (14 changes) ...") appears at the top of every project page and, for all your projects at
once, on the start page, whenever someone has changes they haven't seen and haven't been emailed about.
It stays until they have been emailed. The button posts to `project.php` (action `notify`) and runs the
same `notify_run()` for that one project, skipping the person who pressed it; one press covers every
change, however many. `pending_notifications()` (`src/notify.php`) works out who is waiting;
`notify_box()` and `notify_overview()` (`src/layout.php`) print the boxes. No cron job is needed, and
nothing extra is stored: it is worked out from the same records as the history.

### F. Approving a version and locking uploads (step 8)

1. On `project.php` the creator sees a small form under each version: a note box and buttons. Pressing
   **Approve** (or **Approve and lock uploads**, which also sends `also_lock=1`) posts `type=version`,
   `number=3` and the note to `approve.php`.
2. `approve.php` checks: logged in, POST, CSRF token, member of the project, and `is_creator()`
   (anyone else gets 403 even with a forged request).
3. `approve_item()` (`src/approvals.php`) opens a locked transaction, finds the version, refuses if
   its audio was deleted or it is already approved, then inserts an `approvals` row holding the file's
   SHA-256. If `also_lock` was sent, `set_project_lock()` adds a `project_locks` row.
4. The page redirects back with a message. `approval_map()` / `lock_state()` read the newest row per
   item / area to draw the green **Approved** badge and the lock banner.
5. Locks are enforced where the data is written: `create_version()` and `remove_version_audio()` refuse
   while uploads are locked; `add_lyric_revision()` refuses while the lyrics are locked. The pages also
   hide the buttons and explain, but the check inside the save is what cannot be dodged.
   **Withdraw approval** has a twin button, **Withdraw and unlock uploads** (`also_unlock=1`), that also
   releases the matching lock in the same click.
6. The same rows feed `project_history()`, so the approval or lock appears on the History page, in
   "Since your last visit", in the start-page "new" count, in the "Others haven't been told yet" banner
   and in the update email (sent only when someone presses **Email an update now**). People whose email
   alerts are off are never counted as "waiting", so with only opted-out members left there is no banner
   and the Email page says so by name (`notify_run()` returns `no_recipients`).

---

### G. Downloading the project archive (step 9)
1. On `project_delete.php` the person sees the size notice (file count and size of the audio that still exists) and presses **Download project archive (zip)**: a POST form with a CSRF token to `project_archive.php`.
2. `project_archive.php` checks login, POST, CSRF and `find_project_for_deletion()` (creator or site owner, else 404).
3. `archive_entries()` (src/archive.php) lists every audio file that still exists, builds `versions.csv`, `history.txt`, the lyric revisions and `README.txt` in memory, and works out each file's CRC-32 and the exact size of the finished zip. If it would pass 4 GB, the person is sent back with a message.
4. The page stores `archive_at` / `archive_by` on the project (migration 11) for the "last requested" note, then `archive_send()` releases the session lock and streams: local header, bytes, local header, bytes ... then the table of contents and end record. Memory use stays small because files are read 1 MB at a time; no temporary file and no zip extension are needed.
5. Nothing is changed or deleted by the archive; it can be pressed again.

### H. Giving someone a task (step 10)
1. On `project.php`, under a member's name, **Assign task** opens a `<details>` box (no JavaScript) with title, note and due date; it POSTs to `task.php` with the member's id and a CSRF token.
2. `task.php` checks login, POST, CSRF and project membership, cleans the text, and `task_problem()` checks the lengths, the date and that the assignee really is in the project.
3. `create_task()` writes one row to `tasks` and bumps the project's last activity. Nothing is ever edited afterwards.
4. `project_history()` turns each task into a "task" event (and each done/reopen row in `task_events` into a "task_event"), so tasks appear in "Since your last visit", the start-page "N new" count (the `user_projects()` SQL), the "haven't been told" banner and the email update, exactly like uploads and approvals. Your own actions never count as news for you.
5. `my_open_tasks()` feeds the "Your open tasks" boxes on the project page and the start page; Done posts to `task.php` again, and `set_task_state()` allows only the assignee, the giver or the project creator, inside a database lock, recording a new `task_events` row (the newest row is the current state).

### I. A storage warning (step 11)
1. `project.php` (manager only) and `index.php` call `storage_alert()`: with a project limit, `warn` at `storage_warn_percent` (75) and `urgent` at `storage_urgent_percent` (95); with no limit, `size` once the audio passes `project_warn_mb` (2000, 0 = off). All three are optional settings in `config.php`.
2. The manager sees the banner for every level on the project page and the start page. Owners see only `urgent` and `size` for other people's projects, on the start page.
3. An owner's **Email Bob** button posts to `storage_notify.php`: owner-only, POST, CSRF; it re-checks that the warning still applies, respects the manager's email-alert setting, sends one message through `send_email()`, and stores `storage_alert_at` / `storage_alert_by` (migration 14) so the banner can say "Manager emailed ...".
4. Nothing is deleted or locked by any of this; at 100% the existing rule applies (new uploads are blocked).

## 7. Security habits you will see repeated

| Habit | Where | Protects against |
|-------|-------|------------------|
| `h()` around everything printed | every page | XSS (script injection) |
| `?` placeholders, never string-gluing values into SQL | all of `src/` | SQL injection |
| `csrf_check()` on every POST | every form | forged requests from other sites |
| Membership checked inside the lookup function | `projects.php`, `versions.php` | seeing others' projects (IDOR) |
| Files outside the web root, random names, strict name pattern | `versions.php`, `audio.php` | direct downloads, path tricks |
| Format sniffed from file contents | `detect_audio_format()` | renamed non-audio uploads |
| Password hashes; invite tokens stored as hashes | `users.php`, `invites.php` | database leaks becoming account leaks |
| Login throttling | `auth.php` | password guessing |
| Same hashing work for unknown emails | `verify_login()` | learning which emails have accounts |
| Strict CSP, no inline script/style | `app.php` | injected scripts |
| Transactions + `BEGIN IMMEDIATE` | creating things | two simultaneous requests colliding |
| Lock checks inside the save routines, not only on the pages | `create_version()`, `add_lyric_revision()`, `remove_version_audio()` | a forged request or a lock pressed mid-upload getting around a lock |
| Creator-only check on the server (`is_creator()`) | `approve.php` | non-creators approving or locking by forging a request |

---

## 8. Glossary

* **Bootstrap**: the setup code that runs before every page (`src/app.php`).
* **CSRF**: an attack where another website makes your browser submit a form to this app;
  the hidden token stops it.
* **XSS**: injecting script into a page through unescaped text; `h()` stops it.
* **Migration**: a numbered, run-once database change.
* **Approval**: a record that the project's creator accepted one version or lyric revision, kept with the
  SHA-256 of what was approved. Withdrawing it adds another record; the first stays.
* **Lock**: a reversible switch the creator sets to stop new lyric revisions or new uploads (and audio
  deletion). Locking and unlocking are records too.
* **Transaction**: a group of database changes that either all happen or none do.
* **Prepared statement**: SQL with `?` slots filled in separately, so data is never
  mistaken for SQL.
* **Flash message**: a note stored in the session to show once after a redirect.
* **Range request**: the browser asking for part of a file, which is how audio seeking works.
* **SMTP**: the protocol for sending email; `mail.php` speaks it directly.
* **Cron**: the server's scheduler; here it runs `notify_cron.php` every few minutes.

---

## 9. Reading the comments

* A block starting `FILE:` at the top of each file: purpose, how requests reach it, what it
  connects to.
* `//` lines above a statement explain that statement or the group of statements below it.
* In page templates (HTML mixed with PHP) comments appear as `<?php /* ... */ ?>`; they are
  never sent to the browser, so visitors cannot see them.
* The comments are explanation only. A comparison of the code with all comments removed
  shows it is identical to the version before commenting, and all 375 automated checks pass.

## J. Storage limits and requests for more space (step 11d)

- Each new project starts with `default_project_limit_mb` (500 in the example config; existing projects keep what they have).
- Only owners change a limit: `project_limit.php` (POST, owner-only, CSRF). Forms live on the Storage page (one per project, so an
  owner who is not a member can still act) and on the project page when the owner is a member. The old `set_limit` action in
  `project.php` now returns 403.
- A manager (project creator) can ask for more space with `space_request.php` (POST, creator-only, CSRF, 200 characters,
  one per project per day). Stored in `storage_requests` (migration 15, append-only); owners with email alerts on are emailed.
- A request is OPEN while the project's limit is still what it was when asked (`limit_mb_at_request`) and it is under 30 days
  old, so changing the limit closes it. Open requests show on the owners' Storage page and as a start-page notice
  (`open_storage_requests()` in `src/storage_alerts.php`). There is no queue or approval history.
- The new-project page tells the manager about the limit, the per-file upload limit, and MP3-for-demos / FLAC-for-production.

## M. Inactive-project stages (step 12)
- Table `winddown_events` (migration 16): project_id, stage (notice | locked | final), created_by, emailed, created_at. Append-only. A row counts only while `created_at >= projects.last_activity_at`, so any real activity silently cancels the wind-down; the rows stay for History.
- `src/winddown.php`: `winddown_status()` works out state (off/active/inactive/notice/locked/final), the next button and when it is due; `winddown_run()` does one stage and emails the members; `winddown_lock()` inserts lock rows WITHOUT calling `touch_activity()` (otherwise locking would restart the clock). `owner_winddown_items()` feeds the start-page banners.
- `winddown.php` (page): owner-only POST; re-checks that the posted stage is the next one and is due, so stale pages and forged posts do nothing.
- `project_archive.php`: besides creator/owner, any MEMBER may download once the state is locked or final (`winddown_member_download_ok()`).
- Delete stays on the existing delete page; nothing here deletes.
- Paused projects and `inactive_notice_days = 0` are exempt.

## N. Missing audio and re-attaching (step 13)
- `src/reattach.php`: `audio_file_missing()` (stored_name set, audio not deliberately removed, file not on disk), `missing_audio_versions()`, `can_reattach_audio()` (uploader or project creator), `reattach_audio()` (size and SHA-256 must match the fingerprint recorded at upload; saved under the version's own stored name; chmod 0640), `reattach_records()`.
- Table `audio_reattach` (migration 17): append-only record of each repair. History event kind `reattach`, rank 5.
- Pages: `version_reattach.php` (upload form, members who are uploader/creator only), `files_check.php` (site owner, read-only list; in the Admin menu). `project.php` replaces the player with a "missing" line; `index.php` shows an owner banner.
- Step 13b (migration 18, `audio_reattach.verified`): versions with no stored fingerprint are matched by size + original file name (verified = 0, History says so); `reattach_audio()` returns the requested version plus every other missing version the same file fits (same SHA-256, or blank fingerprint with same size and name) that the person may repair.
- Works while uploads are locked (it restores, it doesn't add). Deliberately removed audio (`audio_removed_at` set) is never re-attachable.

## O. Sideways-scrolling tables and the header subnav (step 13d)
- `table_start($label, $wide, $class)` / `table_end()` (layout.php) print `<div class="table-wrapper" role="region" aria-label tabindex="0"><table>`; `$wide` adds the "Swipe sideways" hint (CSS shows it only below 48rem). Notes columns carry `class="wrap"`.
- `subnav_html()` is printed by `page_start()` on every page (the step 11i side-column copy was dropped, because on a phone the side column stacks under the content). No burger icon.

## K. Desktop layout (step 11f)

- `main` is up to 70 rem wide; paragraphs, forms and notices are capped at 46 rem; tables use the full width.
- `project.php` wraps its body in `.cols` (`.col-main`: news, versions, lyrics; `.col-side`: tasks, members, manager controls).
  From 62 rem wide `.cols` is a two-column grid; below that it is a single column.
- The versions list sits in `.versions-scroll` (role=region, labelled, tabindex 0). It only scrolls on its own from 62 rem wide;
  nested scrolling is avoided on touch screens. The newest `VERSIONS_SHOWN` (3) versions are shown; older ones are inside
  `<details class="older" id="older-versions">`. A "made from" link to an older version targets `#older-versions`.

## L. Header and Admin menu (steps 11e, 11g)

- `page_start()` in `src/layout.php` prints `.top-right`: `<nav aria-label="Main">` (Projects, Account, Log out) and `.subnav`
  ("Logged in as NAME" plus, for owners only, `<details class="menu">` "Admin" with People, Invites, Storage, Email).
- The menu is a native `<details>`: no JavaScript, opens in place, no animation. The owner-only pages still check the owner role on the server.

## P. Step 13e: footer, Terms, form-actions
- `page_end()` (src/layout.php) prints the footer: inline SVG mark (presentation attributes only; CSP blocks style=), fixed "musicUnion" text, and a Terms link when `terms_available()` (`collab_private/terms.html` exists).
- `terms.php` renders that file raw (owner-authored, trusted; CSP still blocks scripts) inside the normal layout; 404 when absent. No auth needed.
- `.form-actions` wraps a destructive/primary button and its Cancel link on project_delete, version_delete, version_reattach.
- Invite mailto body names the creating owner (`$owner["display_name"]`).

## Q. Step 13f: page grid, About page
- `page_start()` opens `<div class="module-3-row-layout">` after `<body>`; `page_end()` closes it after the footer. CSS: 3 rows (`auto 1fr auto`) and ONE column `minmax(0,1fr)` (without minmax a wide nowrap table stretches the column past the screen).
- Footer: one line + links (About always, Terms of Service if `terms_available()`); no logo. `about.php` is fixed text in code (acknowledgements incl. AI assistance), public, same layout.
- Sideways-scrolling tables: first column `overflow:hidden; overflow-wrap:anywhere` so long emails wrap inside the pinned column and never spill into the scrolling columns.

## R. Step 14: password reset and common-password check
- Migration 19: `password_resets` (user_id, token_hash UNIQUE, created_by NULL = asked by email / owner id, created_at, expires_at, used_at, replaced_at). Rows are never deleted (the record). Only SHA-256 of the 64-hex secret is stored.
- src/passwords.php: `password_common()` (built-in word list; digits/symbols stripped, leet swaps, number runs, keyboard rows, repeated chunk, own email/name), `public_link()` (base_url or request host), `reset_create/find/complete`, `reset_throttled/note_request` (buckets "reset-ip:" and "reset-email:" in login_attempts, 1-hour window: 3/email, 10/IP), `recent_resets()`.
- `password_problem($pw,$confirm,$email="",$name="")` now ends with the common check; callers: invite.php, account.php, reset.php.
- forgot.php answers identically for every address and sends mail after the page is delivered (fastcgi_finish_request / litespeed_finish_request when present). reset.php never logs anyone in; change_password() ends every login.
- Session timing: `login_at` and `password_changed_at` are now microtime floats (compared as floats), so a login in the same second as a password change is also ended.
- people.php: `reset_link` action (non-owner, active, not self); link shown once from the session like invites.


## S. Step 19: how-to page
- `howto.php`: fixed text in code like `about.php` (not owner-editable), public, normal layout, no CSS change. It names only screens and labels that exist today (stage names are checked against `versions.php` by `tests/test_step19.py`), so update it whenever a button or section is renamed. Linked by a quiet `.hint` line at the bottom of the start page (`index.php`); the frozen footer is unchanged.

## T. Step 20: comment-stripping tool
- `tools/strip-comments.php OUT [--check]`: copies the project (not .git, tests, tools, data/, config.php, zips) and removes comments from every PHP/JS file under `public_html/` and `collab_private/` using `token_get_all()`; a PHP block that holds only comments is dropped with the newline PHP swallows after its closing tag. The first block comment of each file becomes a one-line licence notice. `--check` compares the code-token lists of original and copy (HTML runs merged) and runs `php -l`. `config.example.php`, `.htaccess`, `style.css` and documents are copied unchanged.

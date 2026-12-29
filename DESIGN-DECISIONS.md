# musicUnion: design decisions

Why musicUnion is built the way it is. This is the public companion to `ARCHITECTURE.md` (how the code is organised) and the `UPGRADING-stepN.md` files (what each step changed). A new contributor, or a new Claude session picking the project up from the repository alone, should read this after `CLAUDE.md`.

## What it is for
A private, invite-only place for a small group (two or three people is the target) to share versions of a song and its lyrics, and to keep a clear record of how the song was made: who did what, when, and with which tools, including AI tools. It is for documenting songs in progress, not for storing everything forever and not for public sharing. It aims at working musicians and writers, not at general file sharing.

The author is a home musician, not a professional programmer, and the app had to stay understandable to him. That is why every source file carries explanatory comments and why the code avoids cleverness.

## Principles
- **Plain PHP and SQLite, no third-party dependencies.** No Composer packages, no JavaScript libraries, no CDN files. It runs on ordinary shared hosting with nothing to build. Fewer moving parts means less to break and less to keep patched.
- **Warnings, not automatic deletion.** The app warns about storage, inactive projects and missing files, and gives people buttons. Nothing is deleted or locked by itself.
- **Manual notifications.** Email goes out when a person presses a button; a banner reminds people to press it. No scheduler is required, because hosts differ and "no babysitting" matters more than automation. Fully automatic digests exist as an optional extra.
- **Records, not proof.** The history is built from real records (uploads, lyrics, approvals, locks, tasks) with SHA-256 file fingerprints. The wording says "records" and "history". It does not claim to be legal evidence or tamper-proof: someone with hosting access can change a database.
- **One thing at a time.** Features were added in numbered steps, each with tests and a "Check these" list so the owner could install and verify it live. A feature freeze came before release preparation.

## Design rules for the interface
- Calm and static. No carousels or auto-rotation, no sticky or floating elements that follow scrolling, no scroll-triggered effects or parallax, no pop-ups.
- At most tiny hover and focus feedback; any transition is switched off under `prefers-reduced-motion`.
- System font and native controls. Fast, accessible, little to maintain.
- Reading width: text and forms stay narrower than the page; the app itself fills the screen.
- Layouts are checked at 320px and 375px wide. The page must never scroll sideways; wide tables scroll inside their own box with a pinned first column.
- The owner edits `style.css` by hand, so updates never replace it: CSS changes arrive as snippets to paste.
- Colour is never the only signal. Badges carry words, errors have text, approved and overdue items have marks.

## Security decisions
- Prepared statements for every query; output escaped everywhere.
- CSRF token on every state-changing form; logging out is a POST.
- Strict Content-Security-Policy (no inline scripts or styles) plus the usual security headers; only two tiny same-origin JavaScript files exist.
- Passwords: length over character rules (10 to 72 bytes), a built-in common-password check, hashed with `password_hash()`. A password change ends every other login (compared to the fraction of a second, because a same-second login once survived a change).
- Login throttling per email and per address, with equal work for known and unknown emails.
- Invite and password-reset tokens are random and stored only as SHA-256 hashes; single use; checked again inside a database lock.
- Password-reset emails are built only from the configured `base_url`, never from the request's Host header (found in the security review, step 15). The forgot-password page gives the same answer for every address and sends mail after the page is delivered.
- Audio and lyrics are served only to members of the project; files sit outside the web folder under random names, and their real type is checked by content.
- Roles: an owner runs the site; a project's creator is its manager. Approvals, locks and owner changes are append-only records, checked on the server.
- The private folder lives outside the web root; `.htaccess` files are a second lock on Apache-style hosts. nginx ignores them: a test with the folder inside the web root on nginx let the database and audio be downloaded, so the layout is the real protection and the docs say so.
- An emergency recovery page for a locked-out sole owner ships as a template outside the running app. It needs the `setup_code` from `config.php`, makes one reset link, locks itself, and must be deleted by hand.

## Feature decisions, by area
- **Versions and provenance.** One numbered line of versions per project. Everything about provenance is optional; AI details appear only when "AI was used" is ticked. Notes are never required (forced fields produce junk), but the documentation says plainly that the history is only as useful as the notes written.
- **Lyrics.** Revisions are append-only; any member can edit; a stale save is refused rather than overwriting; revisions can be compared.
- **Approvals and locks.** Only the project's creator approves a version or a lyric revision (withdrawable, with a note). Two separate, reversible locks: lyrics and uploads. An upload lock also stops audio being deleted, so approved files cannot vanish. Each approval stores the fingerprint of the item.
- **Archive.** A streaming, store-only zip writer (no zip extension, no temporary file) so a finished project can be downloaded before deletion.
- **Tasks.** Any member can give any member a task; done and reopen are recorded events. Tasks count as news.
- **Owners.** More than one owner is supported so a group can hand the site over; at least one active owner always remains. Being an in-app owner does not remove the hosting operator's access to the files.
- **Storage.** A site ceiling, a default limit per project, warnings at 75% and 95%, and a hard stop at 100%. Only owners change a project's limit; managers can ask for more space.
- **Inactive projects.** Staged, owner-pressed steps (notice, lock, final notice, delete-ready) after long inactivity; paused projects are exempt; nothing happens by itself.
- **Missing audio.** If an audio folder disappears (for example during a tidy-up), versions show "audio file missing" and an owner page can put the original file back, checked against its fingerprint. The documentation warns never to delete or replace the data folder when updating.
- **Password reset.** Emailed links work for 60 minutes; owner-made links for 24 hours; a reset does not log anyone in; a "password changed" email is sent.
- **How-to page.** New members get a plain-language guide in the app itself (fixed text, public like About, linked quietly from the start page so the frozen footer stays as it is). Its first message is that the history is only as useful as the notes people write.
- **Comments.** The source keeps its explanatory comments; a script (`tools/strip-comments.php`) can write a comment-free copy using PHP's tokenizer and proves the code tokens are identical. The whole test suite also passes against the stripped copy.
- **Footer, About and Terms.** About text is fixed in code (software description and acknowledgements). Terms of Service is an optional file the site owner edits; its link appears only if the file exists.

## Things deliberately not built
- A tamper-evident hash chain or signed exports: the need is a practical paper trail, not evidence-grade records.
- Chat. For two or three people, tasks and notes were judged enough.
- Automatic digests as the default (see manual notifications).
- Chunked or resumable uploads. The default upload limit is 12 MB because many shared hosts run a firewall that refuses bigger requests before the app can answer; MP3 for demos and FLAC for production fit comfortably. Revisit only if the app ever becomes a hosted service.
- Blocking a second browser tab: tabs sharing a login is normal browser behaviour, and lyric editing is already protected by revision checks.
- A "who is online" presence feature, parked to keep the interface static.

## Testing
Black-box suites in `tests/` build a fresh copy of the app, run PHP's built-in server, and drive it over HTTP with a fake mail server for email. Every step added suites and kept the older ones passing; `bash tests/run_all.sh` runs everything. The database changes through numbered migrations (`PRAGMA user_version`, currently 19). The code was developed on PHP 8.3 and uses nothing newer than 8.1. It has also been run on a live site under PHP 8.5.12 without logging any errors.

## Step history
1 setup, login, invites; 2 projects, members; 3 audio versions and player; 4 lyrics, export, formats, storage; 5 provenance and history; 6 notifications and email digests; 7 security pass, People page, project delete, email polish, print lyrics, optional cron page; 8 approvals and locks; 9 project archive; 10 tasks and second owner; 11 project page details, storage warnings, upload-size check, layout and visual passes; 12 inactive-project stages; 13 missing-audio re-attach, search-engine headers, table layout, footer, About and Terms pages; 14 password reset and common-password check; 15 security review fixes and emergency owner recovery; 16 install guide and FAQ; 17 tests folder, licence and repository files; 18 public-safe documentation; 19 in-app how-to page; 20 optional comment-free copy; 21 moving guide; 22 optional login-cookie name for a second copy on the same address.

## Licence
GNU Affero General Public License, version 3 or (at your option) any later version. Copyright (C) 2026 Mike Jordan.

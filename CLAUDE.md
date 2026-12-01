# musicUnion: instructions for Claude

Read this first, then DESIGN-DECISIONS.md (why it is built this way), README.md (install/use) and ARCHITECTURE.md (code map). The owner's detailed private working log is NOT in the repository; it lives in his Claude Project (`claude/musicunion-handoff.md`).

## What this is
A private, invite-only PHP 8.1+ and SQLite web app for 2-3 person groups to share audio versions and lyrics and to keep a documented history of how a song was made, including AI tools. Plain PHP, shared hosting, no build step. Owner and author: Mike Jordan (shadeTreeCoder). He is a home musician (bass) and retired field service rep; explain things plainly, no jargon walls.

## Standing rules (from the owner)
- **No third-party dependencies**: no Composer packages, no JS libraries, no CDN files.
- **Warnings, not auto-deletion**; nothing is removed by itself. No babysitting: do not nag the owner or ask permission for obvious next steps.
- **Wording**: "records" and "history". Never "proof", "legal" or "tamper-proof". No claims about commercial DAW brands. Naming helpful free tools or services as examples (Audacity, SMTP2GO, Brevo, Mailgun) is fine.
- **Keep all explanatory comments** in source files (a FILE: header plus a comment on each block) until the owner says otherwise. A comment-stripping script for the release copy comes later.
- **Never store or reuse a password the owner pastes** (and tell him to change it).
- **Alerts are manual** (buttons); there is no automatic cron sending. Do not make cron required.
- **Every revision ships with a "Check these" list**, in the chat AND in UPGRADING-stepN.md.
- **Build every overlay zip by diffing against the previous full zip**, never from memory (a past zip missed files this way).
- **Keep the private working log** (PROJECT_LOG.md, kept out of the repository) and the Claude Project copy (`claude/musicunion-handoff.md`) in sync, and update DESIGN-DECISIONS.md when a decision of lasting interest changes. Never put personal details, domains, mailboxes or support-ticket details in the repository.
- **Stay on point.** Anything the owner says is "not for v1" goes in his own v2 list, not here. **v1 layout is FROZEN; the v2 wish list is frozen** (add nothing unless asked).
- ForgeKit (his local server app) is a test bed for FUTURE apps, not for musicUnion.

## Design rules
Calm and static: no carousels or auto-rotation, no sticky/floating elements that follow scrolling, no scroll effects or parallax, no pop-ups. At most tiny hover/focus feedback, with transitions disabled under `prefers-reduced-motion`. System font and native controls. Test layouts at 320px and 375px: the page never scrolls sideways; wide tables scroll inside their own box (`.table-wrapper`).
**The owner edits `style.css` by hand.** Never ship a full `style.css`. Give CSS as a snippet he pastes at the end of his own file; zips exclude `style.css`.

## Security habits (keep them)
Prepared statements everywhere; CSRF check on every state-changing POST; strict CSP (no inline scripts or styles); uploads checked by file contents and stored outside the web folder under random names; membership check on every file, project and version access; tokens stored only as SHA-256 hashes; emailed links built from `base_url` only (never the Host header); append-only records for history, approvals, locks and role changes.

## How to work
- Plan, build, then run the whole test suite (tests/ folder; see tests/README.md). New behaviour gets new tests; all suites must pass before delivery.
- Database changes are numbered migrations (PRAGMA user_version, now 19). Never edit an old migration.
- Never touch `collab_private/data/` or `config.php` when updating; the README warns the owner too.
- Deliver overlay zips (changed files only) with an UPGRADING file, plus a full project zip, and update the private log and DESIGN-DECISIONS.md.
- Licence: AGPLv3 or later, copyright holder Mike Jordan. Every PHP/JS file header carries the notice (LICENCE: line); keep it in new files. The LICENSE text itself comes from GitHub's licence picker (exact official text).
- Tests live in tests/ (run `bash tests/run_all.sh`; see tests/README.md).
- `tools/strip-comments.php` writes a comment-free copy (tests/test_strip.py covers it). When adding a PHP file, put the LICENCE line inside its FILE header so the stripper keeps a notice. Never rely on text that only appears in comments (a test once did).

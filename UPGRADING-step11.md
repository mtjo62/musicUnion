# Step 11: created date, project details editing, storage warnings, start-page badge

## What changed
1. **Project page:** "Created 2026-11-13 by Alice". The creator gets a **Project details** form to fix the title and note. The earlier wording stays in the project History ("Alice renamed the project from X to Y", "Note was / Note now") and in the archive.
2. **Start page:** the full "Others haven't been told yet" banner is gone. A small **Not emailed yet** badge sits beside a project's title instead (hover for the explanation); the full banner and the **Email an update now** button stay on the project page. Only **new versions, new lyric revisions and newly given tasks** raise it. Approvals, locks, task-done and title edits still appear in "Since your last visit" and in the update email, but don't raise the banner/badge.
3. **Storage:**
   - The storage line under Versions is now for the **project's manager only**.
   - **Manager:** a banner on the project page and the start page at **75%** of the project's own limit, a stronger one at **95%**, or when a project **without a limit** passes **2000 MB**.
   - **Owners:** see the 95% and "very big" cases for other people's projects on the start page, with an **Email <name>** button (it sends one email to the manager; it says "Manager emailed DATE" afterwards).
   - Every warning suggests downloading and deleting old audio versions. At 100% the existing rule applies: new uploads are blocked. Nothing is ever deleted or locked automatically.
4. **Optional settings** in `config.php` (the defaults are used if you add nothing): `"storage_warn_percent" => 75`, `"storage_urgent_percent" => 95`, `"project_warn_mb" => 2000` (0 turns off the no-limit warning). `config.example.php` shows them.

**Database change:** migration 14 adds a table and two columns (runs by itself on first page load). **Back up `collab_private/data/` first.**

## Install (overlay on step 10b)
- `collab_private/src/`: `storage_alerts.php` (new), `app.php`, `archive.php`, `db.php`, `history.php`, `layout.php`, `notify.php`, `projects.php`
- `public_html/collab/`: `storage_notify.php` (new), `history.php`, `index.php`, `project.php`, `style.css`
- `config.example.php` (reference only; your own `config.php` is not touched)
- Also in the zip: `README.md`, `ARCHITECTURE.md`, `PROJECT_LOG.md`, this file.
Upload all of the code files together.

## Check these
1. [ ] Open a project: it says "Created DATE by NAME".
2. [ ] As the creator, change the title and note under **Project details** and save. The page shows the new text. Project history shows "renamed the project from ... to ..." and the old note.
3. [ ] As another member, you see no **Project details** form, and no storage line under Versions.
4. [ ] Try an empty title: refused, nothing changed.
5. [ ] Make a project with a 1 MB limit (Storage limit section) and upload about 800 KB: the manager sees a "using 7x% of its storage" banner on the project page and on the start page. A member sees nothing.
6. [ ] Upload more until it passes 95%: the stronger banner ("new uploads will be blocked"). As an owner who isn't that project's manager, the start page shows a banner with **Email <manager>**. Press it: the manager gets one email that suggests downloading and deleting old audio, and the banner now says "Manager emailed ...".
7. [ ] A project with no limit and over 2000 MB (or set `"project_warn_mb" => 1` temporarily in `config.php`): manager and owners are warned.
8. [ ] Start page: no full-width "Others haven't been told yet" banner. Upload a version and look at the start page: a small "Not emailed yet" badge appears by that project. Approve something or lock a lock: no badge for that alone.
9. [ ] Project page still shows the full banner and **Email an update now** after a new version, lyrics revision or task.

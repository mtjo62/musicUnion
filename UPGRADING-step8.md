# Step 8: approvals and locks

The project's creator (the "project manager") can now:
- **Approve** one audio version or one lyric revision, with an optional note. Several items can be approved at once. An approval can be **withdrawn**.
- **Lock the lyrics** (no new revisions) and/or **lock uploads** (no new versions, and no deleting audio). Both are reversible at any time.

Everything is a permanent record in the History: who, when, the note, and for an approval the SHA-256 fingerprint of the approved file (or lyric text). Nothing is ever edited or deleted. Approvals and locks count as news for the other members (badges, "Since your last visit", the "Others haven't been told yet" banner) and go out in the update email when someone presses **Email an update now**. Nothing is sent automatically. Comments are not locked (there is no comments feature yet).

## Install (18 files, overlay on step 7g)
Upload the files from the zip, keeping the folder layout. **Back up `collab_private/data/` first.**
- `collab_private/src/`: `app.php`, `approvals.php` (NEW), `db.php`, `history.php`, `layout.php`, `lyrics.php`, `projects.php`, `versions.php`
- `public_html/collab/`: `approve.php` (NEW), `export.php`, `history.php`, `lyrics.php`, `lyrics_edit.php`, `project.php`, `storage.php`, `style.css`, `version_delete.php`, `version_new.php`
- Also in the zip: `README.md`, `ARCHITECTURE.md`, this file.

No settings to change. The first page you open afterwards upgrades the database to version 10 (two new empty tables). Your existing data is untouched.

## Check these
Use a throwaway project (or your real one: everything can be withdrawn and unlocked).
1. [ ] Open a project as the **creator**: each version has a note box and **Approve** and **Approve and lock uploads** buttons (the second was a tick-box before step 8c); there is a **Locks** section near the bottom.
2. [ ] Approve a version with a note. A green **Approved** badge and "Approved by NAME on DATE: note" appear. The other version has no badge.
3. [ ] Approve a second version. Both show Approved (several allowed).
4. [ ] **Withdraw approval** on the first. Its badge goes; the second stays.
5. [ ] Log in as a **member who is not the creator**: they see the badges and notes, but no Approve / Withdraw buttons and no Locks section.
6. [ ] Open the lyrics page, approve a revision. The page and the History table show Approved; the project page says "Approved: revision N. Newer revisions have not been approved." if a newer one exists. Print the page: the approval line prints too.
7. [ ] Lock the lyrics (with a note). As a member, Edit and Restore disappear, the editor says the lyrics are locked, and nothing can be saved (the creator too). Unlock: editing works again.
8. [ ] Lock uploads. "Add a version" and "Delete audio" disappear; the upload page explains. Unlock: works again.
9. [ ] Press **Approve and lock uploads** (step 8c; originally a tick-box) on a version. Uploads are locked in the same click.
10. [ ] Open **Project history**: approvals (with fingerprints), withdrawals, locks and unlocks are listed, and the summary says how many items are approved and what is locked now.
11. [ ] As the member, the start page shows "N new" for these actions, and (with email set up) the creator sees "Others haven't been told yet" until **Email an update now** is pressed. The email lists lines like "Alice approved v2: good to master".
12. [ ] **Export list (CSV)** has a last column **Approval** ("Approved by Alice on 2026-11-13").
13. [ ] An older project that never used approvals or locks looks the same as before (no extra lines in its History summary).

## Good to know
- Only the project's creator can approve or lock. If the creator's account is ever switched off, the site owner can switch it back on.
- A version whose audio was deleted can't be newly approved (an existing approval can still be withdrawn).
- A lock applies to everyone, including the creator, until they unlock it.
- Locked uploads also block "Delete audio", so an approved file can't disappear while locked. Deleting the whole project is still possible (it needs the creator and the typed title).
- "Approved" is a record of the creator's decision, in the same spirit as the rest of the History. It is not a legal document.
- A phone-width note: the owner's top navigation bar is wider than a narrow phone screen. That was already the case before this step.

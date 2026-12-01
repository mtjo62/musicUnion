# Step 9: project archive (zip) on the delete page

## What changed
The page that asks you to confirm deleting a project now has a **Download project archive (zip)** button above the delete form.
- The zip holds: every audio file that still exists, `versions.csv`, `lyrics.txt` (latest) and `lyrics/revision-N.txt`, `history.txt` (full timeline with AI details, notes, SHA-256 fingerprints, approvals and locks) and a `README.txt` (including which versions had no audio to include).
- A **size notice** says how many audio files and how many MB are in it, and that a big archive can take a minute or two before the browser starts saving.
- The button is **repeatable**. The page shows "Last requested on DATE by NAME" (it can only know the request was made, not that your browser finished).
- Only people who may delete the project (its creator, or the site owner) can use it. It never changes or deletes anything.
- Needs no PHP zip extension and no temporary file. Archives over about 4 GB are refused with a message (download those versions one by one).

**Database change:** migration 11 adds two columns to `projects` (runs by itself on first page load). **Back up `collab_private/data/` first.**

## Install (overlay on step 8c)
- `collab_private/src/archive.php` (new)
- `collab_private/src/app.php`, `collab_private/src/db.php`
- `public_html/collab/project_archive.php` (new), `public_html/collab/project_delete.php`
- Also in the zip: `README.md`, `ARCHITECTURE.md`, this file.

## Check these
1. [ ] Open a project you created, then Delete project: you see "Save a copy first", the file count and size, and the "minute or two" notice. Don't type the title.
2. [ ] Press **Download project archive (zip)**. A zip downloads (it may take a moment on a big project). It opens in Windows/macOS without any error.
3. [ ] Inside: an `audio` folder with your files, `versions.csv` (opens in Excel), `lyrics.txt`, a `lyrics` folder, `history.txt`, `README.txt`. Play one audio file.
4. [ ] Reload the delete page: it now says "Last requested on ... by <your name>". Press the button again: it downloads again.
5. [ ] On a project where you deleted some audio earlier, `README.txt` lists those versions under "NOT INCLUDED".
6. [ ] As a member who did NOT create the project, there's no way to the archive (the delete page says Not found).
7. [ ] If you want a real-world test of a big one: a project with a few hundred MB. Check the browser shows a progress bar and the file opens.
8. [ ] The delete form itself still works as before (a throwaway project).

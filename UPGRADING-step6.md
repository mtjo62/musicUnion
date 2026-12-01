# Upgrading from step 5 to step 6a (in-app notifications)

Back up collab_private/data/app.sqlite first (good habit, even though this step changes
no database tables). Then upload these, replacing the old copies. No config changes.

collab_private/src/: history.php, lyrics.php, projects.php
public_html/collab/: index.php, project.php, style.css

What's new
- Start page: each project shows how many things other people did since you last opened it,
  for example "3 new". A project you have never opened shows "New".
- Project page: a "Since your last visit" box lists those things, oldest first (new versions,
  lyric revisions, removed audio, people joining). Your own actions and the project's creation
  are left out. The list is shown once: opening the project counts as seeing it.
- New versions and a new lyrics revision from someone else carry a "New" badge on that visit.
- First visit to a project you were just added to: a short note pointing to Project history,
  instead of a list.
- Nothing is stored for this. It is worked out from the same records the history page uses,
  so the counts and the history can't disagree.

Check these
1. Start page, second person's view: after Alice uploads a version and saves lyrics, Bob's start
   page shows "2 new" next to the project. Alice's own start page shows no badge.
2. Open the project as Bob: the "Since your last visit" box lists both items, the new
   version and the lyrics line show "New", and the start page badge is gone afterwards.
3. Reload the project page: the box and the "New" badges are gone.
4. Bob uploads a version: Alice sees "1 new", and Bob sees none for his own upload.
5. Add someone to a project: on their first open they see the first-visit note, not a list.
   Before they open it, their start page shows "New".
6. Removing audio from a version (by the other person) counts as one new item.
7. Existing pages still work: history, lyrics, CSV export, storage pages.
8. A version titled with HTML (for example <b>x</b>) shows as plain text in the box.

Known limitations
- Only what other people did while you were away is shown. Changes to pause, format and storage
  settings, and people removed from a project, are not recorded, so they can't appear.
- "Since your last visit" shows the 20 most recent items; the rest are in Project history.
- This step is in-app only. Email notifications are step 6b.

Tested: a real PHP 8.3 server, 297 automated checks (203 app, 54 formats, 33 for the older upgrade paths, plus 6 for step 5 to 6); the app suite gained 15 for notifications
(counts match the list, own actions not counted, first visit, clearing, escaping).
Not tested: your Apache host.

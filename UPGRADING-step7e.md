# Step 7e: a reminder you can't miss ("Others haven't been told yet")

Builds on step 7d (install 7d first). The "Email an update now" prompt is now a prominent banner:

* On **every project page** (project, lyrics, lyrics editor, compare, history, add version, project storage).
* On the **start page**, covering all your projects, one line per project with its own button.
* It shows who is waiting and how many changes they've missed, e.g. **"Bob (14 changes)"**.
* It stays until they've been emailed. There is no dismiss button, on purpose.
* One press sends each waiting person a single email covering all their missed changes, however many.
* People who already looked at the changes aren't listed (opening a project marks it seen), so with three
  people online and one away, only the one who is away is named.
* Needs no cron job and stores nothing new; it is worked out from the same records as the history.

## Files changed (overlay)
`collab_private/src/layout.php`, `public_html/collab/{index,history,version_new,lyrics_edit,lyrics_compare,storage}.php`,
`public_html/collab/style.css`, `ARCHITECTURE.md`. No database or settings changes.

## Check these
1. Unzip over the site (7d already installed; email set up in config.php).
2. Person A adds two versions to a project that persons B and C belong to. Open A's start page:
   a bordered box says "Others haven't been told yet" and lists B and C with change counts.
3. Open a project page, the History page and "Add a version": the same box shows at the top of each.
4. Have B open the project (so B has seen everything). Reload as A: only C is named now.
5. Press **Email an update now**: C gets ONE email listing all the changes; the box disappears from every page.
6. Make a new change: the box returns. With email turned off in config.php, no box shows anywhere.

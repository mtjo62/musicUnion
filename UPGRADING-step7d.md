# Step 7d: "Email an update now" button (works without cron)

After someone adds a version or saves lyrics, the project page and the lyrics page show a box:
**"Let the others know? Bob hasn't seen the latest changes and hasn't been emailed about them. [Email an update now]"**
Pressing it sends the usual digest email right away, for that project only. No cron job needed.

## Files changed (overlay; commented like the rest)
* `collab_private/src/notify.php`: `notify_run()` can be limited to one project and can skip one person; new `pending_notifications()`
* `collab_private/src/layout.php`: new `notify_box()`
* `public_html/collab/project.php`: handles the button (any member may press it); shows the box
* `public_html/collab/lyrics.php`: shows the box after a lyrics save
* `ARCHITECTURE.md`: notes on the new flow

No database or settings changes.

## Behaviour to know
* The box shows only if email is set up AND someone else has news they haven't seen and haven't been emailed about. It disappears once they've been emailed.
* People who turned off email notifications on their Account page are skipped, and don't count toward showing the box.
* The person who presses it is never emailed. Pressing twice sends nothing the second time.
* Pressing it on purpose ignores the pause and the "wait a few minutes" delay. Cron still respects both.
* Members see only a short result ("Update emailed to 1 person."); if sending fails they see a generic message and the details stay on the owner's Email page and in the error log.
* News counts only if it is at least one second newer than the last visit or last email.

## Check these
1. Unzip over the site (email must be set up in config.php).
2. Log in as person A, add a version to a project that person B is in. On the project page you should see the "Let the others know?" box naming B.
3. Press **Email an update now**: the page says "Update emailed to 1 person." and B receives one email (check spam/Outlook delays as before). The box is gone.
4. Press nothing and reload as B: B sees the "Since your last visit" list as usual.
5. As B, add a version: the box now names A. Save new lyrics: the box also shows on the lyrics page.
6. On a project where you are the only member, no box appears.
7. Turn off email on B's Account page, have A add a version: A sees no box.

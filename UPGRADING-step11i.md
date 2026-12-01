# Upgrading to step 11i (your project-page layout: subnav in the side column)

Install AFTER step 12 (this includes `project.php`, which step 12 also changed). No database change. To undo it, put back the previous `style.css`, `layout.php` and `project.php`.

## What changed
- Project page, every screen width: "Logged in as NAME" and the owner's "Admin settings" menu are always at the top of the right column, above Tasks, and never in the header. The header is one slim row (Projects, Account, Log out), so it no longer grows when the Admin menu opens. On a phone the column stacks under the main content, so these two items are near the bottom of the page there.
- Other pages (Projects, Storage, People, ...) have no side column, so they keep "Logged in as" and Admin in the header as before.
- The Admin arrow is now the browser's own arrow, the same size and spacing as the "Assign task" arrows.
- Your CSS was merged at the end of `style.css`, scoped to the side copy; the `<br>` spacers became padding and the menu is labelled "Admin settings".

## Check these
1. Desktop: project page shows the slim header and, in the right column, "Logged in as ..." and "Admin settings" (owner only). Click it: People, Invites, Storage, Email appear under it, the arrow turns instantly.
2. Phone: the header is just Projects, Account, Log out; "Logged in as" and Admin settings are in the side column further down; nothing runs off the edge.
3. Other pages (Projects, Storage, People): header looks as before.
4. As a member who is not the owner: only "Logged in as NAME" shows, no menu.
5. Dark mode: same layout, readable.

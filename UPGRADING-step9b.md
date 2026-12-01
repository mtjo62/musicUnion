# Step 9b: fix for "Something went wrong" on the project page

## What happened
The step 8c zip was missing two files it needed (`project.php` and `lyrics.php`). The new `layout.php` from 8c expects the lock state as its last argument; the older `project.php` still sent a yes/no value, so the page failed right after the last audio version. My packaging mistake, not your install.

## Install
Upload these two files over the ones on the server:
- `public_html/collab/project.php`
- `public_html/collab/lyrics.php`
No database change.

## Check these
1. [ ] The project page opens and shows every version (with the Approve buttons if you are the creator).
2. [ ] The Lyrics page opens and shows the approval form for the creator.
3. [ ] `collab_private/data/error.log` gets no new lines when you reload both pages.

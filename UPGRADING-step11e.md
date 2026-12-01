# Upgrading to step 11e ("Logged in as" line)

No database change. Install 11d first (or at the same time); this only replaces two files.

## What changed
- `collab_private/src/layout.php`: a small "Logged in as NAME" line under the Log out button (right-aligned). Not shown on the login page.
- `public_html/collab/style.css`: styles for that line, and the header now wraps on narrow screens so the owner's navigation no longer runs off the edge of a phone.

## Check these
1. Log in: under the Log out button it says "Logged in as" followed by your name. The login page shows no such line.
2. Log in as a different account (private window): the line shows that person's name.
3. Narrow the browser window to phone width (or use your phone): the navigation wraps onto two lines, nothing runs off the edge, and the name line is still visible.
4. Light and dark mode: the line is readable in both.

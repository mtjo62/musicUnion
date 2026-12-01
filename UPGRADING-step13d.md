# Upgrading to step 13d (subnav back in the header, tables that scroll sideways)

Install after step 13c. No database change. Copy the files in the zip over the old ones, keeping the same folders. Do not overwrite `config.php`. **This zip does not contain `style.css`**, so your own CSS edits are safe. Instead, open `style-snippet-13d.css` (in the zip), copy everything in it, and paste it at the very END of your `style.css`. (Skip it, and the tables still work but look unstyled: no scroll box.)

## What changed
- **Subnav:** "Logged in as NAME" and the owner's "Admin settings" menu are back in the header on every page, including the project page, so on a phone they are at the top and not in the middle of the page. The burger icon is gone; the plain arrow remains. (The old side-column rules in your `style.css` for `.subnav-side` are now unused and harmless; you can delete them.)
- **Tables:** every table (People, Invites, Storage, Email, lyrics History, Files) sits in a box that scrolls sideways, with the first column pinned and no wrapping, so buttons and links stop stacking. Notes columns may wrap. A small "Swipe sideways to see more" line appears above the wide tables on narrow screens only. The box can be focused, so the arrow keys scroll it.

## Check these
1. Phone, project page: "Logged in as ..." and "Admin settings" are in the header at the top; no icon.
2. Phone, People page: the table scrolls sideways, Name stays in place, the buttons in the last column stay on one line, and the page itself doesn't wiggle sideways.
3. Phone, Storage "By project": same; the limit box is reachable by scrolling.
4. Desktop (wide): the tables look like before, nothing scrolls, no "swipe" line.
5. Keyboard: Tab to a table box; it shows an outline; the left and right arrow keys scroll it.
6. Dark mode: tables, pinned column and header look right.
7. Anything that looks off after pasting the CSS: send me your style.css and I will merge it by hand.

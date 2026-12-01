# Commented edition (no behaviour change)

This package adds explanatory comments to every file and an ARCHITECTURE.md map.
**Nothing about how the app works has changed.** It is an overlay: unzip it over your
current install (it never contains config.php or your data). Comments are safe to leave in
for as long as you like and can be removed later for a "final" copy.

## What is in it
* `ARCHITECTURE.md`: the map (folders, request flow, database, file-by-file guide).
* Every `.php`, `.css` and `.htaccess` file: a `FILE:` header (purpose, how requests reach it,
  what it connects to) plus comments through the code.
* `config.example.php`: each setting explained.

## How we know nothing else changed
1. Before commenting, a snapshot of the code was taken.
2. Afterwards every file was compared with comments and spacing removed: all 40 files
   identical (a deliberate one-character change was confirmed to be caught by the same test).
3. The full test suites were re-run on the commented code: 203 + 54 + 56 + 62 = 375 checks passed.

## Check these (about 5 minutes)
1. Unzip over the site and reload. Log in: you stay logged in, project list looks the same.
2. Open a project, play a version, open the lyrics and History page: all as before.
3. Owner: open People, Invites, Storage and Email pages: all load.
4. View the page source of any page in your browser (right-click, View source): you should NOT
   see any of the comments (they are PHP comments and never reach the browser).
5. Open `ARCHITECTURE.md` and one source file (try `src/auth.php`) to see if the level of
   detail is what you wanted.

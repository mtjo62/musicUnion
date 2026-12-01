# Upgrading to step 11f (desktop layout: wider page, side column, older versions tucked away)

No database change. Install 11d (and 11e) first: this package's `project.php` includes the 11d changes and needs the files that 11d added.
Files in this package: `public_html/collab/project.php`, `public_html/collab/style.css`, plus notes.

## What changed
- The page is wider on big screens (about 70 rem instead of 44). Text and forms keep a comfortable reading width; tables use the room.
- Project page, wide screens (about 62 rem and up): two columns. Left: news, versions, lyrics. Right: tasks, members and the manager's controls.
  On tablets and phones it is one column, as before.
- Versions: the newest 3 are shown in full; older ones sit under "Older versions (N)", which opens when clicked or tapped (no JavaScript).
  A "made from vN" link to an older version points at that control.
- On wide screens the versions list scrolls inside its own box (it can be focused and scrolled with the keyboard, and has a label for screen readers).
  On tablets and phones there is no inner scrolling box; the page itself scrolls.

## Check these
1. Open a project on a desktop browser at full width: two columns; the right column has Tasks, Members, Project details, formats, storage limit, locks, pause, delete.
2. With more than 3 versions: the newest 3 show, then "Older versions (N)". Click it: the older ones appear. With 3 or fewer versions there is no such control.
3. On a desktop browser, the versions area scrolls inside its box when it is taller than the window; click in it and press Page Down, or Tab to it and use the arrow keys.
4. Narrow the browser window (or use a tablet or phone): one column, no box with its own scrollbar, nothing runs off the edge, "Older versions" still collapsed.
5. A version made from an older one: its "made from vN" link jumps to the "Older versions" control.
6. Other pages (Projects, Storage, People, History, Lyrics) look right at full width; tables fill the page, paragraphs and forms don't stretch across the screen.
7. A member who is not the manager sees the right column without the control sections.

# Step 7f: Print button on the lyrics page

A **Print these lyrics** button on the Lyrics page. It opens your browser's Print dialog (choose a printer
or "Save as PDF"). The printed page contains only the song title, the revision line (who, when, note, AI) and the lyrics,
in a larger font and without the box. The navigation, buttons, notices and the revision-history table are hidden on paper.
It prints whichever revision is on screen (older revisions too).

## The one new thing: a tiny JavaScript file
A button cannot open the print dialog without JavaScript, so this adds `print.js` (about 20 lines; it only calls
`window.print()`; it sends and reads nothing). It is the app's first and only script. The site's security policy
still forbids inline scripts and anything from other sites; this file is allowed because it is served from your own site.
If JavaScript is off, a note under the buttons says to use the browser's Print (Ctrl+P / Cmd+P), which prints the same way.

## Files (overlay; install over 7d or 7e)
`public_html/collab/lyrics.php`, `public_html/collab/print.js` (new), `public_html/collab/style.css`, `ARCHITECTURE.md`.
No database or settings changes. style.css here is the complete current file (it includes the 7e banner styling).

## Check these
1. Unzip over the site and open a project's Lyrics page. A **Print these lyrics** button sits in the row of buttons.
2. Click it: the print preview shows only the song title, "Revision N", who saved it, and the lyrics. No menu, buttons or history table.
3. Choose "Save as PDF" and open the file: one clean page for normal-length lyrics.
4. Open an older revision (View in the history table) and print it: that older wording prints.
5. Optional: with the browser's JavaScript turned off, the button does nothing and the note about Ctrl+P appears.
6. The History page still prints as before (Ctrl+P).

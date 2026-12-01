# Upgrading to step 11h (visual polish: cards)

CSS only: one file, `public_html/collab/style.css`. No database change, no PHP change. Install after 11f and 11g (it contains their CSS too).
To undo it, put back the previous `style.css`.

## What changed
- Light mode: the page is a soft grey-blue and blocks sit on white rounded cards with a faint, static shadow (no animation, nothing sticky). Dark mode gets the same idea with slightly lighter cards on a darker page.
- Cards: the side column of the project page, the versions list, forms on their own page, the project list, and tables. The header is a card-coloured bar.
- Bigger page title, slightly stronger section headings, softer rounded corners.
- Accessibility: the borders of buttons, text boxes and drop-downs are now dark enough to see (at least 3:1 against their background), which the old thin grey lines were not. All text colours were re-checked for at least 4.5:1 in light and dark mode.
- Storage page: the per-project limit box is small and sits beside its Save button.
- Printing is unchanged: no card backgrounds or shadows on paper.

## Check these
1. Light mode (your device set to light): grey page, white cards on the project page, Projects, Storage, People and Invites. Text is easy to read everywhere.
2. Dark mode: same layout, dark cards, readable.
3. Click into a text box with Tab: a clear blue outline shows.
4. Phone width: nothing runs off the edge; cards stack neatly.
5. Print preview of a lyrics page or History: white, no shadows or boxes around sections.
6. Anything that looks cramped, too grey or too plain: tell me which page and which mode.

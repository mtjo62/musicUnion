# UI playground: what to change to experiment with the look and layout

Everything here is safe to try on a spare copy of the app (a second install, or musicunion.live before real users arrive). **Back up first** (download `public_html/collab/` and `collab_private/` but leave `collab_private/data/` alone while the app is running; copy it only after you've stopped using the app, or download it as a file copy).

## Ground rules (they keep the app working)
- **No inline styles and no inline scripts.** The security policy (CSP) blocks both. All styling lives in `style.css`; markup only gets a `class`. A `style="..."` attribute in a page file will silently do nothing.
- **Blank white page after an edit?** A typo in a PHP file. Look at the last lines of `collab_private/data/error.log` (File Manager). Put the original file back.
- **If you edit a page file** (project.php, etc.), keep your own copy. A future update zip will overwrite the file; send me your copy first and I'll merge (same rule as style.css).
- **Keep our design rules:** calm and static (no carousels, nothing sticky or floating that follows the scroll, no scroll effects), tiny hover feedback only, native controls and the system font, nothing that scrolls sideways at 320px (except inside table boxes).
- **Check each change at 320px (phone) and 1440px, in light and dark mode** (browser dev tools can emulate both).

## Where things live
| To change... | Edit |
|---|---|
| Colours, card look, corners, shadows | top of `style.css`: the `:root { --bg --surface --fg --muted --line --accent ... }` block, plus the dark set right under it |
| Page width, columns, spacing | `style.css`: `main { max-width }`, `.cols` (project page grid), `.col-side`, `.versions-scroll` |
| Header, navigation, footer markup | `collab_private/src/layout.php`: `page_start()`, `subnav_html()`, `page_end()` |
| The project page | `public_html/collab/project.php`: left column (`<div class="col-main">`: news, versions, lyrics), right column (`<aside class="col-side">`: Tasks, Members, then the creator-only forms) |
| Other pages | the page's own file in `public_html/collab/` (people.php, invites.php, storage.php, ...) |
| Header name | `app_name` in `collab_private/config.php` |
| Terms of Service text | `collab_private/terms.html` (copy of `terms.example.html`) |
| About text | `public_html/collab/about.php` (fixed text in the code) |

## CSS properties worth playing with
- **Layout:** `max-width` (main), `grid-template-columns` and `gap` (project page columns), `width` of the side column (21rem), `padding` / `margin` on `.version`, `ul.projects li`, `.col-side`.
- **Look of cards:** `border-radius` (`--radius`), `box-shadow` (`--shadow`), `background`, `border`.
- **Colour:** change the `--accent`, `--bg`, `--surface` variables once and the whole app follows; keep text contrast high (WCAG AA: 4.5:1 for normal text) and change the dark-mode values too.
- **Type:** `font` on `body` (size and family), `h1`/`h2` `font-size`, `line-height`, `letter-spacing`.
- **Fold-away sections:** `details` and `summary`: `cursor`, `padding`, `font-weight`, `list-style` / `summary::marker` (the arrow), `details[open] > summary` (look when open). No JavaScript needed.
- **Small bits:** `.badge` (pills), `button` and `a.button`, `.hint` (grey help text), `.notice` (blue boxes).
- **Responsive:** `@media (min-width: 62rem)` is where the project page becomes two columns; `@media (max-width: 47.99rem)` is "small phone" behaviour for tables.

## Your two ideas, as recipes (not installed; try them on the spare copy)
**1. Keep Project details and Add a member visible; fold everything BELOW "Add a member" into a "Project settings" box.** In `project.php` (creator-only part of the right column), the order is: Project details, Add a member, then Accepted formats, Storage limit, Locks, Pause, Delete project. Put the opening tag just before `<h2>Accepted formats</h2>` and the closing tag just before the `<?php endif; ?>` that ends the creator-only block (right after the "Delete this project..." link, just before `</aside>`):
```
    <details class="settings">
        <summary>Project settings</summary>
        <h2>Accepted formats</h2>
        ... Storage limit, Locks, Pause, Delete project ...
    </details>
<?php endif; ?>
</aside></div>
```
The "Add a member" form ends with its own `<?php endif; ?>` just above Accepted formats; leave that one alone. Then in style.css (same look as the "Assign task" boxes): `details.settings > summary { cursor: pointer; font-weight: 600; padding: .7rem 0; }`.
Watch out: links that jump to a section inside the box (the `#locks` anchor, used by some banners) will not open a closed box. Either accept that, or add `open` to the `<details>` tag. Delete and Pause stay one click further away, which is probably what you want. This shortens the manager's column to: Tasks, Members, Project details, Add a member, and one closed "Project settings" line.

**2. Show only the latest task; fold the rest away (for the 12-tasks case).** In `project.php`, the Tasks list is built from `$tasks` (open tasks first, then done). Split it into the first item and the rest:
```
<?php $ordered = array_merge(array_filter($tasks, ...open...), array_filter($tasks, ...done...)); ?>
<?php $first = array_slice($ordered, 0, 1); $rest = array_slice($ordered, 1); ?>
```
Print `$first` in the existing `<ul class="projects">` and, if `$rest !== []`, print the rest inside
`<details class="older"><summary>All other tasks (<?= count($rest) ?>)</summary> <ul class="projects"> ... </ul></details>`.
(`details.older` is already styled in style.css for the older versions, so it will match.) The yellow box near the top of the LEFT column ("Your open tasks in this project") can get long too; the same split works there. Decide what "latest" means: with the current order it is the oldest OPEN task; "newest created" needs sorting by `created_at` descending first.

## Other easy experiments
- Fold the Members list the same way (`<details class="older">`).
- Put the footer links in a different order, or change the footer wording (`page_end()` in layout.php).
- Try `main { max-width: 90rem }` or `110rem`; try `.cols` column width 18rem or 24rem.
- Swap the accent colour and look at both light and dark mode.

Parked for v1.1 (not in the app yet): project creators who aren't admins can send invites; a quick-links menu for long project pages; chat; timestamped track comments.

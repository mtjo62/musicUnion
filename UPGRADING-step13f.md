# Step 13f - feedback on 13e: table spill, Cancel spacing, footer as a 3-row grid, no logo, About page

Install: unzip `collab-step13f.zip` over your site. No database change. **CSS: in your style.css, delete the whole "STEP 13e" block at the end (from `/* STEP 13e: (1) the header name` to the end of the file) and paste the contents of `style-snippet-13f.css` in its place.** (It contains everything the 13e block did, adjusted.)

## What changed
1. **Pinned first column in scrolling tables** wraps long text (emails) inside its own box and clips anything that would spill, so it never runs into the scrolling columns.
2. **Cancel** on the delete pages: 2.5rem gap above it (on a phone it sits on its own line) and a taller tap area.
3. **Footer** is now your grid layout idea: header and footer take only their content, main takes the rest, so the footer rests at the bottom even on a short page. Centered. Wording: "musicUnion - A private, invite-only space for music collaboration and documentation." then links **Terms of Service** (only if you published terms) and **About musicUnion**. The SVG logo is gone.
4. **About page** (`about.php`): what musicUnion is, what it keeps, how it is built, acknowledgements. Its text is in the code, so site owners cannot edit it. Same layout and style.css as every page; readable without logging in. **Please read the Acknowledgements and tell me what to change** (I wrote "shadetreeCoder" as the author and credited Claude for writing/testing help).
5. The Terms page title is now "Terms of Service".

## Check these
- [ ] On your phone, Invites and People: the first column's long text wraps inside its box; nothing overlaps the columns that scroll.
- [ ] Delete project: Cancel is comfortably away from the delete button.
- [ ] A short page (Projects with one project): the footer sits at the bottom of the screen; on a long page it sits after the content.
- [ ] Footer is centered at phone and desktop widths; About link opens the About page (logged in and logged out).
- [ ] Terms of Service link only shows once terms.html exists.
- [ ] Nothing scrolls sideways at phone width except inside the table boxes.

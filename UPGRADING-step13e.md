# Step 13e - from the owner's list: Cancel spacing, bigger header name, footer, optional Terms page, inviter's name in invites

Install: unzip `collab-step13e.zip` over your site (same two-folder layout). No database change (schema stays 18). **Then paste `style-snippet-13e.css` at the very end of your own style.css** (the zip does not include style.css, so your edits are safe).

## What changed
1. **Cancel link spacing.** On the Delete project, Delete audio and Put the file back pages the button and Cancel now sit in a `.form-actions` row with a wide gap (about 3rem on a desktop; on a 320px phone Cancel drops to its own line, 1.5rem below the button, with a taller tap area).
2. **Header name** is bigger (1.5rem). It is still plain text from `app_name` in config.php, so anyone can put their own name there.
3. **Footer** on every page, including the login page: the musicUnion mark (inline SVG, two overlapping circles, follows light/dark mode) + "musicUnion" + a one-line note. Static; it does not follow the scroll. Hidden when printing.
4. **Optional Terms page.** Copy `collab_private/terms.example.html` to `collab_private/terms.html` and edit it in the host's File Manager or FTP. As soon as `terms.html` exists a **Terms** link appears in the footer and `terms.php` shows the page (readable without logging in, so invitees can read it first). Delete the file and both disappear. The template is plain-language boilerplate, not legal advice; the owner edits it. Nothing about terms is stored in the database.
5. **Invite wording** now reads: "You're invited to musicUnion by Joe Smith. Open this link to choose your name and password. It works once and expires in 7 days:" (the name is the owner who created the invite).

## Check these
- [ ] Open Delete project on your phone: Cancel is clearly away from the red-zone button; tapping the empty space between does nothing.
- [ ] The header name looks right at phone width (the row may wrap; nothing overflows sideways).
- [ ] The footer shows on the login page and on a project page, and does not stick to the screen when you scroll.
- [ ] No Terms link yet. Copy terms.example.html to terms.html in collab_private, reload: the Terms link appears and the page opens when logged out.
- [ ] Rename terms.html (or delete it): the link is gone and /collab/terms.php shows "no terms page".
- [ ] Create an invite, press "Email this invite from my mail program": the message names you.
- [ ] Anything odd about the footer text or the logo shape: tell me and we'll change it (parked: a real logo file).

Tests: new test_step13e (13) and the whole earlier suite pass.

# Upgrading to step 11g (header: Admin drop-down)

No database change. Install 11d and 11f first. This package replaces `collab_private/src/layout.php` and `public_html/collab/style.css`
with versions that ALSO contain everything from 11e ("Logged in as"), so 11e's own zip is not needed if you install this one.

## What changed
- The header now holds only Projects, Account and Log out, with "Logged in as NAME" under them.
- The owner's admin links (People, Invites, Storage, Email) moved into an "Admin" drop-down with a small menu icon. It is a native
  `<details>` control: no JavaScript, works with the keyboard and screen readers, opens in place (pushes the page down instead of
  floating over it) and has no animation. Members see no Admin menu at all.
- The navigation is labelled "Main" for screen readers.

## Check these
1. Log in as the owner: the header shows Projects, Account, Log out, then a line "Logged in as YOUR NAME  [menu icon] Admin".
2. Click Admin: People, Invites, Storage and Email appear below it. Click again: they hide. Each link goes to its page.
3. Keyboard: Tab to "Admin", press Enter or Space: it opens; Tab moves through the four links.
4. Log in as a member: no Admin menu, no admin links, "Logged in as" still shown.
5. Phone width: the header wraps tidily, nothing runs off the edge, the menu still works.
6. Light and dark mode: the line and menu are readable in both.

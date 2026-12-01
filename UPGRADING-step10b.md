# Step 10b: more than one owner

## What changed
- **People page (owners only):**
  - **Make owner** next to each active member. It opens a short explanation first; then **Yes, make <name> an owner**.
  - **Remove owner rights** next to other owners, and **Remove my owner rights** on your own row.
  - Under the table, an **Owner changes** list shows who made or removed whom, and when.
- **Safety rules:** there is always at least one active owner (the last owner can't be removed); a switched-off account can't be made an owner; owners still can't be switched off directly, so remove their owner rights first. Changes take effect at the person's next click (no re-login).
- **README:** new section "Handing the site over to someone else". Being an owner inside the app doesn't remove the host operator's access to `config.php` and the database.

**Database change:** migration 13 adds one table (runs by itself on first page load). **Back up `collab_private/data/` first.**

## Install (overlay on step 10)
- `collab_private/src/db.php`, `collab_private/src/users.php`
- `public_html/collab/people.php`
- Also in the zip: `README.md`, `ARCHITECTURE.md`, `PROJECT_LOG.md`, this file.

## Check these
1. [ ] People page: other active members have **Make owner**; your own row shows **Remove my owner rights** (while you're the only owner).
2. [ ] Press **Remove my owner rights** while you're the only owner: refused with "at least one active owner".
3. [ ] Make a (test) member an owner. They see People/Invites/Storage/Email at their next click, and "Owner changes" lists it.
4. [ ] As that new owner, remove the original owner's rights: the original owner loses the owner links and gets "Owners only" on People.
5. [ ] Try switching off an owner: refused with a hint to remove owner rights first. Then remove rights, switch off, switch on again.
6. [ ] A switched-off account shows no **Make owner** button.
7. [ ] When finished testing, put the owners back the way you want them.

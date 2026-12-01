# Step 21 - moving guide (documentation only)

Install: nothing to upload to your live site. Adds `MOVING.md` and a pointer in the README, for your repository and for your own musicunion.live move.

## What's new
- **MOVING.md**: what to copy (code, the `data` folder, `config.php`, `terms.html`, `style.css`), what changes for people (log in again, old invitation and email links point at the old address), numbered steps with the settings to change (`base_url`, `mail_from`), a test list, and what to do if something goes wrong.
- README: a short "Moving to a new domain or host" section linking to it.

## Check these
- [ ] Read MOVING.md against how you actually plan to move. Is any step missing for your host (DirectAdmin, parent-folder rewrite rules, a different PHP version)?
- [ ] Before the move, take the backup in step 1 and keep it.

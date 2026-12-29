# Step 22d - documentation only (nginx and the folder layout)

Install: replace `INSTALL.md`, `FAQ.md`, `README.md` and `DESIGN-DECISIONS.md`. No code, settings or database change.

## What's new
- A test on an nginx server with `collab_private` inside the public folder showed that nginx ignores `.htaccess`: the database and audio files could be downloaded. The documents now say so plainly.
- INSTALL.md has a new section "If your host runs nginx" with an example blocking rule, and the security checklist now checks the database address (`collab_private/data/app.sqlite`), which is the check that matters. A blank page for `config.php` is no longer listed as a failure: it means PHP ran the file and did not show it.
- FAQ.md has a new question "What if my host runs nginx?".

## Check these
- [ ] Read "If your host runs nginx" in INSTALL.md and the new FAQ answer.
- [ ] Read the security checklist in INSTALL.md (step 10): the second item now names `app.sqlite`.
- [ ] On your live site, open `https://your-site/collab_private/data/app.sqlite`. It should show an error and never offer a download. (With `collab_private` outside the public folder the address does not exist.)

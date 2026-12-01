# Step 19 - "How to use musicUnion" page

Install: unzip `collab-step19.zip` over your site. No database change, no CSS change, no config change. Two code files are new or changed: `howto.php` (new) and `index.php` (one added line). The rest are documentation.

## What's new
1. **howto.php**: a plain-language guide for new members, fixed text in the code like the About page (site owners can't edit it), public, normal layout. It covers: the one habit that matters most (write good notes, with examples), projects and the project manager's role, adding a version (stage, title, tempo/key, made from, AI details, note, file fingerprint, MP3 vs FLAC), lyrics and revisions, members, tasks and update emails, approving and locking, history/export/archive, storage, your account and passwords, and who to tell when something looks wrong.
2. **Start page**: a quiet "New here? How to use musicUnion" line at the bottom. The footer is untouched (layout stays frozen).
3. Docs: README, ARCHITECTURE (section S), DESIGN-DECISIONS updated.

## Check these
- [ ] Log in, scroll to the bottom of the start page: "New here? How to use musicUnion" is there and opens the page.
- [ ] Log out and open `https://your-site/collab/howto.php`: it loads (public, like About).
- [ ] Read it as a new member would. Does every button and label it names exist on your screens? Anything missing or wrong for how your group works?
- [ ] On your phone it reads fine and doesn't scroll sideways.
- [ ] Tell me if you would rather also have a link in the footer (that would change the frozen footer, so I haven't).

Tests: new test_step19 (18 checks); whole earlier suite re-run after the start-page change (see chat).

## Also fixed (repository tidy-up)
- The browser tests wrote screenshots and a PDF into `tests/`, and those files were committed to your repository with step 17. The runner now works in a scratch folder, and `.gitignore` lists them. In your repo, remove the leftovers: `git rm tests/*.png tests/lyrics_print.pdf`, then commit.

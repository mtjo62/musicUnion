# Step 18 - public-safe documentation (no code change)

Install: nothing to upload to your live site. This is for your GitHub repository.

## What's new
1. **DESIGN-DECISIONS.md**: the public explanation of why musicUnion is built the way it is (principles, interface rules, security decisions, features, what was deliberately not built, testing, step history). No names, domains, mailboxes or personal details.
2. **PROJECT_LOG.md leaves the repository.** It is now in `.gitignore`. It stays in your Claude Project (`claude/musicunion-handoff.md`) and in my working copy.
3. **LICENSE.txt** (the official AGPLv3 text GitHub added) is part of the project folder now.
4. CLAUDE.md, README.md and UPGRADING-step6b.md/step9.md updated to match (the example mailbox is now a placeholder).

## IMPORTANT: the old log is still in the repository's history
The first commit on GitHub contains PROJECT_LOG.md, and deleting the file later does not remove it from history. Before the repository is ever made public, do one of:
- **Easiest:** create a NEW repository, upload this cleaned project folder as its first commit (history starts clean), then delete the old one.
- Or ask me for the commands to rewrite the history of the existing repository.
Until then, keep the repository private.

## Check these
- [ ] The project folder has DESIGN-DECISIONS.md and LICENSE.txt, and .gitignore lists PROJECT_LOG.md.
- [ ] `git status` does not list PROJECT_LOG.md after you copy the new files over (if it is still tracked, run `git rm --cached PROJECT_LOG.md`).
- [ ] Read DESIGN-DECISIONS.md: anything in it you would not want public, or a decision it gets wrong?

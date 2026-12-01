# Step 17 - GitHub package: tests folder, .gitignore, licence notices (no behaviour change)

Install: you do NOT need to upload anything to your live site for this step. The only change to code files is a short licence notice added to the comment block at the top of every PHP and JavaScript file (comments only; nothing runs differently). If you do upload them, nothing visible changes.

## What's new
1. **tests/** folder: all test suites plus helpers, runnable on any machine (`bash tests/run_all.sh`; see tests/README.md). Includes `run_site.sh` (fresh copy of the app on port 8099), `fake_smtp.py` (a fake mail server; makes its own test certificate), `layout_seed.py`, `race.php`, `test_diff.php`.
2. **.gitignore**: keeps `config.php`, `collab_private/data/`, your `terms.html`, `recover.php`, logs, zips and scratch files out of the repository.
3. **Licence notices**: 59 PHP/JS files plus config.example.php now say "Copyright (C) 2026 Mike Jordan, AGPLv3 or later, no warranty". README has a Licence section; FAQ already describes the plan.
4. **CLAUDE.md** updated (licence and tests).

## NOT included: the LICENSE file itself
My workspace can't download the official licence text, and a licence must be the exact official text. Easiest: when you create the repository on GitHub, choose **GNU Affero General Public License v3.0** in the licence picker (or Add file > Create new file > name it LICENSE; GitHub offers the template). Please read it once yourself.

## Check these
- [ ] Open any PHP file: the header comment ends with a "LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan" block.
- [ ] Decide "AGPLv3 only" or "AGPLv3 or later" (I used "or later", the usual FSF wording). If you want "only", tell me and I change the one line everywhere.
- [ ] In the project folder: `tests/` exists, `.gitignore` exists, and `config.php` / `data/` are NOT in what you commit (git status should not list them).
- [ ] Optional: run `bash tests/run_all.sh` on your own computer if it has PHP and Python.

Tests: all 23 suites + the 3000-case diff check passed from the new tests/ folder before the notices were added; rerun after (see chat).

# Step 20 - comment-stripping tool (optional; nothing changes on your live site)

Install: nothing to upload to your live site. This adds `tools/strip-comments.php`, a test for it, and a few documentation lines, for your project copy and GitHub repository.

## What's new
1. **tools/strip-comments.php**: `php tools/strip-comments.php /path/to/new-empty-folder --check` writes a comment-free copy of the whole project into a NEW folder. Your source files are never touched. It removes comments from the PHP and JavaScript files (using PHP's own tokenizer, so a `//` inside a string or web address is safe), keeps one line with the copyright and licence notice in each, tidies blank lines, and leaves `config.example.php`, `.htaccess`, `style.css` and the documents alone. `--check` proves every PHP file has exactly the same code as the original and passes `php -l`.
2. **tests/test_strip.py** (10 checks): the script runs and verifies itself, never modifies the source, keeps the notice, leaves no full-line comments, keeps config.example.php whole, skips tests/tools/data/config.php, strips JavaScript properly and refuses a non-empty output folder.
3. **One test fixed**: a check in test_step13e looked for the text "about.php" which only existed in a comment; it now looks for real page text. Found by running the suite against the stripped copy.
4. README, ARCHITECTURE (section T), DESIGN-DECISIONS and CLAUDE.md mention the tool.

## Results
The stripped PHP and JavaScript files are about 37% smaller (469 KB down to 296 KB), and the complete test suite (all suites plus the 3000-case diff check) passes against it. Your comments stay in the repository; the stripped copy is for anyone who wants a lean install.

## Check these
- [ ] On a computer with PHP, run `php tools/strip-comments.php /tmp/musicunion-lean --check` (any new folder). It should end with "CHECK OK".
- [ ] Open a file in the copy, for example `collab_private/src/passwords.php`: no explanatory comments, one licence line at the top, code unchanged.
- [ ] Decide: do you want the stripped copy published anywhere (a "lean" download), or only kept as a tool? I have not published anything.

## Fixed after your first Windows run (step 20, revised)
- **No files were stripped on Windows.** Windows paths use backslashes, and the tool looked for `public_html/` at the start of each path, so it matched nothing and copied everything unchanged. It now normalises paths, accepts Windows output paths, and stops with an error ("Nothing was stripped...") if it ever finds no files to strip.
- **Windows line endings.** The tidy-up step now touches only whitespace between code tokens (never text inside HTML or strings), so files with Windows or Unix line endings both work. I tested a copy of the whole project converted to Windows line endings: the check passes.
- It also uses the same PHP program for the syntax check that you started it with, instead of looking for a command called `php`.
- Please run it again: the same command as before, with a NEW output folder (the old one has unstripped files in it; delete it or pick another name).

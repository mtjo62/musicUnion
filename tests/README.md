# musicUnion tests

Black-box tests: each suite builds a fresh copy of the app (`run_site.sh`), starts PHP's built-in web server on port 8099, and drives it over HTTP like a browser would (log in, upload, approve, lock, reset a password, ...). A tiny fake mail server (`fake_smtp.py`) stands in for SMTP so email can be tested without sending anything.

## Run everything
```
bash tests/run_all.sh
```
Needs: `php` 8.1+ (with `pdo_sqlite`), `python3` with the `requests` package (`pip install requests`), `openssl` and `unzip`. Four suites (`print`, `step11b`, `step11f`, `step11g`) also use Playwright for Python with Chromium (real browser checks and PDF output); without it they are skipped. These tools are for testing only: the app itself has no dependencies.

Run one suite: `bash tests/run_site.sh /tmp/site && SITE=/tmp/site python3 tests/test_step14.py` (the `SITE` variable points at the fresh copy).

## What is here
- `test_app.py`, `test_formats.py`, `test_mail.py`: the core app, upload formats, and email.
- `test_stepN.py`: one suite per build step (approvals and locks, archive, tasks, owners, storage, wind-down, missing audio, password reset, security review, ...). The step number is history, not a version number.
- `test_recover.py`: the emergency owner-recovery page. `test_robots.py`: search-engine headers. `test_diff.php`: random checks of the lyric line-diff.
- `fake_smtp.py`, `run_site.sh`, `layout_seed.py`, `race.php`: helpers.

## Conventions
- Every suite prints `PASS`/`FAIL` lines and ends with a count. A new feature gets a new suite (or checks in an existing one) before it ships.
- Database-version checks (`PRAGMA user_version`) are bumped in the suites whenever a migration is added.
- Set `REPO` to test a different checkout, and `TMPD` to choose where scratch files go (default: a fresh temporary folder).

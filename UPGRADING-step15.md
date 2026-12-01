# Step 15 - security review fixes

Install: unzip `collab-step15.zip` over your site. No database change (schema stays 19). No CSS change. Nothing in config.php must change, **but password reset emails now need `base_url` set** (see 1).

## What the review found and fixed
1. **Password-reset emails could be given a forged web address (fixed).** Reset links were built from base_url when set, otherwise from the address the visitor's browser claimed to be visiting. A stranger could have sent a request with a forged address for someone else's email, and the emailed link would point at the stranger's server. Emailed reset links now use ONLY `base_url` from config.php. If `base_url` is not set, the Forgot page says email reset isn't available (ask the owner for a link) and nothing is sent; the Email page notes this. The owner-made link on the People page is unchanged (only the owner sees it).
2. **Setup page skipped one password check (fixed).** The first-owner setup page now also refuses a password built from the owner's own email or name, like every other page.
3. **Hygiene:** one database query in the project archive used string-joined text (the value was always a whole number from the database, so not exploitable); now a prepared statement like everything else.

## What was checked and found fine
Downloads and range requests (membership check on every file, GET/HEAD only, safe file names, nosniff); upload type checked by file contents; files stored outside the web folder with random names; login (same work for unknown emails, throttling by address and by email, new session id on login and logout, password change ends other logins); CSRF check on every form that changes anything; invite and reset links stored only as hashes; mail headers cleaned; cron page off unless a key of 20+ characters is set; security headers and the strict CSP; every database query uses placeholders.

## Check these
- [ ] config.php has `"base_url" => "https://your-site/collab"` (no trailing slash). Without it, "Forgot your password?" says to ask the owner.
- [ ] Email page: "Links in emails" shows your base_url.
- [ ] Ask for a reset link for your own address: the email arrives and the link starts with your base_url.
- [ ] Download a project archive (Archive): it still works.
- [ ] Everything else behaves as before.

Tests: new test_step15 (7 checks, including a forged-address attempt) plus the whole earlier suite.

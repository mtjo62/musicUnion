# Step 15a - emergency recovery for a locked-out owner (nothing changes unless you use it)

Install: unzip `collab-step15a.zip` over your site's project folder. It adds `recover-owner.php.example` (a template kept OUTSIDE the running app), README text, and the log. No change to any running page, no database change, no CSS.

## What it is
If the only owner forgets the password and email can't deliver a reset link, copy the template to `public_html/collab/recover.php`, open it, type the owner's email and the `setup_code` from config.php, and it makes a one-time (1 hour) reset link, then locks itself (step 15a revised: it no longer deletes itself, because some hosts answer 404 when the running file disappears). See README, "If the only owner is locked out". Needs a `setup_code` of 20+ characters. Only active owners; wrong tries are throttled like logins.

## Check these
- [ ] Nothing on your live site changed (you do not need to upload the template to the live site; keep it in your project copy).
- [ ] Copy the NEW recover-owner.php.example over your recover.php (old one deletes itself and your host may answer 404). Try the right code: it shows a link and says to delete recover.php. Then DELETE recover.php (and data/recover.used if you want to try again). Never leave it on the live site.
- [ ] If your live `setup_code` is shorter than 20 characters, make it longer so recovery will work when needed.

Tests: new test_recover (8 checks: wrong code, member refused, unknown email, owner link, self-delete, login with new password, page gone). Whole earlier suite unchanged.

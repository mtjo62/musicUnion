# Step 14 - password reset by emailed link, owner-made reset links, common-password check

Install: unzip `collab-step14.zip` over your site. **The database updates itself on your first visit (schema 18 -> 19: one new table, password_resets).** No CSS change (layout stays frozen). Optional new settings in config.php (defaults shown in config.example.php):
`"reset_email_minutes" => 60` (how long an emailed link works) and `"reset_owner_hours" => 24` (how long an owner-made link works).

## What's new
1. **"Forgot your password?"** link on the login page -> `forgot.php`. The person types their email. If it belongs to an active account and email is set up, a one-time link is emailed (works once, expires in 60 minutes). The page gives the SAME answer for real, unknown or junk addresses, so it can't be used to find out who has an account, and the email is sent after the page is delivered. Limit: 3 requests per email and 10 per network address per hour. With email not set up, the page says to ask the site owner.
2. **`reset.php`** (the link's page): choose a new password. Saving changes it, spends the link, ends every login of that person, and sends a short "your password was changed" email (if email is set up). It does not log anyone in; they log in with the new password. A newer link for the same person cancels older ones; a switched-off account's links stop working.
3. **Owner-made links** (People page, "Reset password link" on each member row): for when email isn't set up or the person can't get it. The link is shown once, works once, expires in 24 hours; you send it yourself. Not offered for owners, switched-off accounts or yourself (an owner who is locked out uses "Forgot your password?", so keep email working on your own site). The People page also lists recent reset links: who, made by whom or asked by email, used / not used / replaced / expired. Only a hash of each link is stored.
4. **Common-password check** wherever a password is chosen (accepting an invite, Account page, reset page): refuses a built-in list of very common passwords and easy variants ("Password123!", "P@ssw0rd2024", "welcome1234"), number runs and keyboard rows (1234567890, qwertyuiop), one short chunk repeated, and passwords built from the person's own email or name. The list is inside the code (no download, nothing sent anywhere). The message suggests three or four unrelated words.
5. **Small security fix found while testing:** a login that started in the very same second as a password change was not ended. Times are now compared to the fraction of a second, so every other login ends.

## Check these
- [ ] Log out: the login page shows "Forgot your password?".
- [ ] With email set up: ask for a link for your own address; the email arrives (check spam), opens the page, and a new password works. Your old password no longer works.
- [ ] Ask for a link with an address that has no account: you see the same "on its way" message and nothing arrives.
- [ ] Use the same link twice: the second time says it is invalid, expired or already used.
- [ ] People page: "Reset password link" on a member makes a link (shown once); open it in a private window and choose a password. The "Password reset links" list shows it as used.
- [ ] Try "password123" or "qwertyuiop" as a new password anywhere: refused with the "too easy to guess" message; a few unrelated words is accepted.
- [ ] With email NOT set up, the Forgot page tells people to ask the owner.
- [ ] Existing passwords keep working (the check only applies when a password is chosen).

Tests: new test_step14 (65 checks) and the whole earlier suite pass (schema checks bumped to 19).

# Upgrading from step 6b to step 7 (security pass and owner tools)

Back up collab_private/data/ first (the database and the audio folder). Then upload these, replacing the
old copies. One database change (migration 9) runs automatically the first time any page loads. No config
changes are needed. People who are logged in stay logged in.

collab_private/src/: app.php, auth.php, db.php, layout.php, projects.php, users.php
public_html/collab/: account.php, email.php, invites.php, project.php, storage.php, style.css,
                     people.php (new), project_delete.php (new)
Extra: config.example.php (new, at the top level; a documented list of every setting; nothing to upload to the server)

## What's new
- **People page (owner):** everyone with an account, with projects, audio stored and last login. A
  "Switch off" button stops an account logging in; an open login stops working at its next click. Nothing
  they made is removed, and "Switch on" restores it. The owner account can't be switched off.
- **Delete a project:** the project's creator sees "Delete this project..." on the project page, and the
  owner sees "Delete..." beside each project on the Storage page (also for projects they aren't a member of).
  It removes the audio files, versions, lyrics, member list and history for good, after the title is typed in.
  The page offers the CSV, history and lyrics to save first.
- **Change your password** (Account page). It asks for the current one, and every other device or browser
  where you were logged in is logged out. Wrong guesses are throttled like login.
- **Email this invite:** after creating an invite, a button opens a ready-made message in your own mail
  program, with the link inside. Nothing is sent until you press Send there.
- **Email page:** a table of common SMTP settings (your host's mailbox, SMTP2GO, Brevo, Mailgun).
- **Security review.** I read through the whole app again. Access checks, uploads, sessions, CSRF and email
  header handling held up. Added: stricter browser headers (Permissions-Policy, cross-origin isolation,
  HSTS once the site is reached over HTTPS) and the logout-on-password-change rule.

## Check these
1. People page (owner): lists Alice, Bob and anyone else; a member opening /people.php gets "Owners only".
2. Switch Bob off: Bob's open browser goes to the login page at the next click; Bob can't log in; his
   versions and lyrics are still in the project. Switch him on: he can log in again.
3. The owner row has no Switch off button.
4. Account page, password section: wrong current password is refused; mismatched or short passwords are
   refused; a good change says so. Log in as the same person in a second browser first: after the change
   that second browser is logged out, the first stays logged in. The old password no longer works.
5. Project page (creator): "Delete this project..." leads to a confirm page. A wrong title deletes nothing;
   the exact title deletes the project, and its audio disappears (storage page shows the space freed).
   Do this with a throwaway project.
6. A member who isn't the creator sees no delete link and gets "Not found" at project_delete.php.
7. Storage page (owner): each project has "Delete...". The confirm page doesn't link into a project the
   owner isn't a member of.
8. Invites: create an invite; "Email this invite from my mail program" opens your mail program with the
   address, subject and the invite link filled in. Reloading the page hides the button (the link is shown once).
9. Email page: the settings table is there; your test email still works.
10. Everything from before still works: audio, lyrics, history, CSV, badges, the digest email.

## Please check these decisions
- Deleting a project is real deletion: no trash can, no backup. The typed-title step is the only guard.
- The owner can delete any project (so test data can be cleaned up) but still can't open projects they
  aren't in. They see title, creator and size only.
- Switching an account off keeps their contributions in the history, with their name.
- There's still no "I forgot my password" email. The owner can switch the old account off and invite the
  person again with another address. Say if you want a proper reset-link feature.
- Accounts can't be deleted, only switched off, so history never loses its authors.

## Known limitations
- data/error.log is never trimmed; delete it now and then.
- Logins on other devices end only when the password is changed, the account is switched off, or the idle
  timeout passes (8 hours by default).
- Removed members and settings changes are still not recorded in the history.

Tested: a real PHP 8.3 server, 61 new checks for this step, 10 for the upgrade from a real step 6b install,
plus all earlier suites (203 app, 54 formats, 48 email). Not tested: your Apache host.

# Moving musicUnion to a new domain or host

Use this when the site changes address (for example to a new domain) or moves to a different hosting account. Nothing about the app changes: you copy two folders and your data, point `config.php` at the new address, and test.

## What you are moving
- **The code:** `collab_private` (beside your public folder) and `public_html/collab` (inside it).
- **Your data:** the whole `collab_private/data` folder. It holds the database (`app.sqlite`, a single file) and every audio file. Nothing is kept anywhere else.
- **Your settings:** `collab_private/config.php`.
- **If you use them:** `collab_private/terms.html` (your Terms of Service) and your edited `style.css`.

## What changes for people
- **Everyone has to log in again.** Login cookies belong to the old address.
- **Links in old emails and unused invitations point at the old address.** Invitations and reset links contain the web address they were made with. Make new ones on the new site.
- **Bookmarks** need updating.

## Steps
1. **Back up first.** Copy `collab_private/data` and `config.php` from the old site to your computer.
2. **Pick a quiet time.** Tell people to stop using the app. The database is one file, and copying it while someone saves can give you a half-written copy.
3. **Prepare the new host.** PHP 8.1 or newer with `pdo_sqlite` and `mbstring`, and HTTPS working on the new address. (INSTALL.md section 1 lists the needs.)
4. **Upload the code:** `collab_private` beside the public folder, `collab` inside it. Use a fresh copy of the code, not a copy of the old site's folders. (A comment-free copy made with `tools/strip-comments.php` is fine too.)
5. **Bring your settings:** copy your old `config.php` into the new `collab_private`, then change:
   - `base_url`: the new address, for example `https://your-new-domain/collab`, no slash on the end;
   - `data_dir`, only if you moved it from the default (`__DIR__ . "/data"`);
   - `mail_from`, if the sending address changes, and check that your email provider has verified the new sending domain (SPF and DKIM records).
6. **Bring your data:** copy the old `data` folder (database and audio together) into the new `collab_private`. Do not start the new site first and copy afterwards: the app makes an empty database the first time it runs, and you do not want to merge two.
7. **Copy `terms.html` and `style.css`** if you have them.
8. **Check the server rules:** the `.htaccess` files travel with the code. If the new host rewrites `.php` to `.html` on the parent site, `public_html/collab/.htaccess` already turns that off for this folder.
9. **Test before you tell anyone:**
   - log in as the owner;
   - open a project, play a version, download one;
   - upload a small file and write a lyric revision;
   - open Email and send a test message;
   - ask for a password reset link for your own address; it should arrive and start with the new address;
   - open `https://your-new-domain/collab_private/config.php`: it must show an error, not a blank page.
10. **Tell people the new address,** and send new invitations to anyone who had not yet accepted.
11. **Keep the old site for a while.** When you are happy, switch it off or put a notice on it. Keep your backup from step 1 until you are sure.

## If something goes wrong
- A plain error page: look in `collab_private/data/error.log` on the new site.
- "Audio file missing" on every version: the `audio` folder did not come across. Copy it again (it lives inside `data`).
- Everything looks empty and asks for setup: the app started before your `data` folder was in place. Stop, put the right `data` folder in place, and reload. If it already created a new empty one, delete that new empty `data` first, then copy yours in.
- Old site still running as a fallback? Nothing on it has changed, so you can go back to it.

## Check these
- [ ] The new site shows your projects, versions and lyrics exactly as before.
- [ ] A file you uploaded last week plays.
- [ ] The test email arrives and the password-reset email link starts with the new address.
- [ ] `/collab_private/config.php` on the new address shows an error.
- [ ] People can log in, and nobody is using the old address any more.

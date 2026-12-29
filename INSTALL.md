# Installing musicUnion

This guide is for someone who can use a hosting control panel and upload files, but is not a programmer. Allow about an hour for the basics. Email is optional and can be added later.

musicUnion is a private, invite-only web app for a small group (two or three people is the sweet spot) to share song versions and lyrics and to keep a clear history of how a song was made. It is plain PHP and SQLite with no extra libraries, so it runs on ordinary shared hosting.

---

## 1. What you need

- **A web host with PHP 8.1 or newer** and these PHP extensions switched on: `pdo_sqlite` and `mbstring`. (Email, if you use it, also needs `openssl`, which nearly every host has.) The control panel usually has a "PHP version" or "PHP extensions" page.
- **HTTPS on your site** (a free certificate from your host is fine). Login cookies are marked secure.
- **The ability to put a folder next to your public web folder**, not inside it. This is where the private data lives (see step 3). Most hosts allow this.
- **Optional, for email:** a mailbox on your own domain, or a free account with an email-sending service (examples: SMTP2GO, Brevo, Mailgun). You can skip email completely.

If you are not sure about the PHP version or extensions, ask your host's support or look at the control panel before you start. It saves a lot of guessing later.

---

## 2. Unpack the download

Unzip the project on your own computer. You will see two folders that matter:

- `collab_private` (the application's code and, once running, its data)
- `public_html/collab` (the pages visitors reach)

The other files (`README.md`, `UPGRADING-*.md`, `config.example.php`, `ARCHITECTURE.md`, and so on) are documentation. You do not need to upload them.

---

## 3. Upload the two folders

Your host gives you a folder visitors can reach, usually called `public_html` (some hosts call it `www` or `htdocs`). Upload like this:

```
(your account's top folder)
├── collab_private/        <- NEXT TO public_html, not inside it
└── public_html/
    └── collab/            <- the only folder visitors can reach
```

- `collab_private` goes **beside** `public_html`.
- The `collab` folder goes **inside** `public_html`. Your app will then live at `https://your-site/collab/`.

Why the split: the database, the audio files and your passwords live in `collab_private`. Because it sits outside the public folder, the web server cannot serve it to anyone.

**If your host will not let you create a folder beside `public_html`**, put `collab_private` inside `public_html` as a fallback. Its `.htaccess` file then blocks all web access on Apache-style hosts (Apache and LiteSpeed). This is weaker, and on a host that runs **nginx** it does not work at all: nginx ignores `.htaccess` files, so the database and the audio files can be downloaded by anyone who knows the address. After setup, check that `https://your-site/collab_private/data/app.sqlite` shows an error page and does not offer a download. If it does offer a download, take `collab_private` out of the public folder, or ask your host to block that folder (see "If your host runs nginx" below). You would also need to edit the `PRIVATE_DIR` line in `public_html/collab/_boot.php` to point at the new location.

---

## 4. Create your settings file

1. In `collab_private`, copy `config.example.php` and name the copy **`config.php`** (the copy, not the original).
2. Open `config.php` in a plain text editor (not a word processor) and change these:
   - **`setup_code`**: replace the placeholder with a long random string, at least 20 characters. A password manager will generate one. You type it once at setup, and it is also what unlocks the emergency recovery page (see the FAQ), so keep it somewhere safe.
   - **`app_name`**: leave as `musicUnion` or use your group's name.
   - **`timezone`**: for example `America/New_York` or `Europe/London`. Dates are shown in this zone.
   - **`base_url`** (remove the `//` at the start of the line): the address of the app with no slash on the end, for example `https://your-site.com/collab`. Links in emails use it, and **password-reset emails are only sent when it is set**.
   - **`max_upload_mb`**: leave at **12**. See "The upload limit" below.
3. Leave `cookie_secure` as `true` on a live HTTPS site.

Never share `config.php` or paste its contents into an email or a chat. It holds your setup code and, if you add email later, your mail password.

---

## 5. Create the owner account

1. Open `https://your-site/collab/setup.php` in your browser.
2. Enter your name, email, a password (10 to 72 characters; three or four unrelated words work well and are easy to remember) and your `setup_code`.
3. You are logged in as the **owner**, the person who runs the site.
4. **Delete `setup.php`** from `public_html/collab`. It refuses to run once an account exists, but it has no reason to stay.

If the page says to set a setup code first, you have not changed the placeholder in `config.php` yet.

**What you will see before setup, and that is normal.** Until you run `setup.php`, opening the app's address shows the login page ("Access is by invitation only"), because there are no accounts yet. The first visit also creates the `data` folder inside `collab_private` (the database and a `sessions` folder). Even a failed login does this. It does not stop setup from working.

---

## 6. Try it yourself first

Before inviting anyone:

1. Create a project.
2. Upload a **small** MP3 or FLAC (under a few MB) as a version, and play it.
3. Add some lyrics.
4. Open **History** and see your entries there.

If any of that fails, look at `collab_private/data/error.log` (created automatically) and the Troubleshooting section of `README.md`.

---

## 7. The upload limit (read before inviting anyone)

`max_upload_mb` is the biggest single file the app accepts. **12 is the safe starting point.** Many shared hosts run a web firewall that refuses uploads over about 12.5 MB with a plain "500 Internal Server Error" page, before the app can explain anything.

- MP3 (for demos) and FLAC (for finished or production audio) fit comfortably. A FLAC is lossless and roughly half the size of the same WAV, so it also saves storage. A free editor such as Audacity can convert a WAV to FLAC.
- If you want to allow bigger files, raise `max_upload_mb` and **test with a file of that size right away**. If you get a 500 page, set it back and ask your host to raise its request limit (the README's Troubleshooting section has what to ask for).

---

## 8. Invite your collaborators

Open **Invites**, enter a person's email, and send them the link. The link works once and expires (7 days by default). They choose their name and password and are in. You can copy the link yourself, or use the button that opens your own mail program with the message filled in. No server email setup is needed for that.

---

## 9. Optional: email

The app is fully usable without email. Without it, the start page shows "N new" for each project and each project shows what changed since your last visit. Email adds:

- **Update emails**: a person in a project presses **Email an update now** and the others get one summary. Nothing is sent automatically unless you choose to set that up.
- **Password reset by email** ("Forgot your password?"), which is the one most worth having.

To set it up:

1. Pick a sender: a mailbox on your own domain, or a sending service (SMTP2GO, Brevo and Mailgun all have free levels).
2. The sending domain needs the **SPF and DKIM records** the provider shows you, added in your domain's DNS settings. This is the fiddly part. Without them mail often lands in spam. A DMARC record is a good extra.
3. Uncomment the email lines in `config.php` (`smtp_host`, `smtp_port`, `smtp_encryption`, `smtp_user`, `smtp_password`, `mail_from`, `base_url`) and fill them in. Type the password into your own copy of the file only.
4. Log in as owner, open **Email**, and send a test message. The page shows the mail server's exact answer if something goes wrong.

Deliveries can be slow or deferred for a while on a brand-new domain, especially to Microsoft addresses. If a test doesn't arrive, wait before resending and check the spam folder.

---

## 10. Security checklist

- [ ] `setup.php` is deleted.
- [ ] `https://your-site/collab_private/data/app.sqlite` shows an error and does not offer a download. (With the recommended layout this address simply does not exist.)
- [ ] `https://your-site/collab_private/config.php` shows an error or a blank page, never your settings. (A blank page is acceptable: PHP ran the file and did not show it. The database address above is the check that matters.)
- [ ] `https://your-site/collab/_boot.php` shows an error or nothing (it must not show code).
- [ ] The site loads over `https://`.
- [ ] `setup_code` is 20+ characters and stored somewhere safe.
- [ ] Your owner password is a good one, kept in a password manager.
- [ ] You have thought about a **second owner** (People page, "Make owner") so one forgotten password can't lock everyone out.

### If your host runs nginx

The `.htaccess` files that ship with the app work on Apache-style hosts. nginx ignores them. The private data is safe on nginx only when `collab_private` is **outside** the public folder, because then no web address reaches it.

This was tested on an nginx server with `collab_private` placed inside the public folder: the database (`app.sqlite`) and an audio file were offered as downloads. PHP files such as `config.php` only showed a blank page, because nginx runs them and does not display them. So the layout is the real protection, not the `.htaccess` files.

If you cannot move the folder, the host's nginx configuration needs a rule that blocks it, for example:

```
location ^~ /collab_private/ { return 404; }
```

On shared hosting you usually cannot edit that file yourself, so ask your host to add it (adjust the path if your folder is in a subfolder). Then check the addresses above again.

---

## 11. Backups

Everything the app keeps is in `collab_private/data/`: the database (`app.sqlite`), the `audio` folder, the sessions, and `error.log`.

- To back up, **copy the whole `data` folder** (database and audio together) to your own computer. Do it before every update and after any big working session.
- **Never delete, replace or move `data` or `config.php`** when you update or tidy old copies. If the `audio` folder is removed, the app quietly makes a new empty one and your versions show "audio file missing".
- Each project also has a **Download project archive** button on its delete page (audio, version list, lyrics and history in one zip), useful for keeping a copy of a finished project.

---

## 12. Updating

Updates arrive as zip files containing only the changed files, plus a `UPGRADING-stepN.md` note with a "Check these" list.

1. Back up `collab_private/data/` first.
2. Unzip over your site folders. The zip never contains your `config.php`, your data, or `style.css`. (If you edited `style.css`, your copy stays yours; any CSS change arrives as a snippet to paste.)
3. The database updates itself the first time you visit. You will see nothing special.
4. Go through the "Check these" list in the UPGRADING note.

---

## 13. If something goes wrong

- A plain "500" or a blank page: look in `collab_private/data/error.log`.
- Uploads over about 12 MB fail with a 500: this is the host's firewall; see step 7 and the README.
- A forgotten owner password with no working email: see the FAQ ("What if the only owner is locked out?").
- Anything else: the FAQ and the Troubleshooting section of `README.md`.

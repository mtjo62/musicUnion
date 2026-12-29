# musicUnion FAQ

Short answers to the questions people ask most. For setup see `INSTALL.md`; for fixes see the Troubleshooting section of `README.md`.

## The basics

**What is musicUnion?**
A private, invite-only web app for small groups (two or three people is the sweet spot) to share versions of a song and its lyrics, and to keep a clear record of how the song was made: who did what, when, and with which tools, including AI tools.

**What is it not?**
It is not a place to store everything forever, a public sharing site, or a streaming service. It is for documenting songs you are working on. There is no public sign-up; people join only by invitation.

**Does the history count as legal evidence?**
No. The history is a record kept by the app, and it is useful documentation: dates, names, file fingerprints, notes. It is not a legal document or a tamper-proof ledger. Someone with access to the hosting could change the database. If you need something legal, talk to a lawyer; the records are good supporting material for that conversation.

**Why do the notes matter so much?**
The history is only as useful as the notes people write. The app can record the date, the person and the file by itself, but only you can say *why* a version exists ("Changed the rhythm guitar part to piano", "Had Chad redo the lead part"). Notes written in a hurry are the ones you will wish you had written properly.

**How many people can use it?**
It is designed for groups of two or three, and nothing stops a few more. It is not built for large teams.

## Uploads, formats and storage

**Why do uploads over about 12 MB give a plain "500 Internal Server Error"?**
Many shared hosts run a web firewall that refuses any request over a fixed size, often 12.5 MB, before the app sees it. That is why the default `max_upload_mb` is 12. The README's Troubleshooting section lists what to ask your host (raise the request limit, or exempt `version_new.php`). Asking for a raised limit is better than asking for the firewall to be turned off: turning it off for the whole domain removes a layer of protection for every page.

**What file formats should we use?**
MP3 for demos and quick sketches. FLAC for production audio: it is lossless and roughly half the size of the same WAV, so it fits under the upload limit and saves storage. WAV is accepted but large. A free editor such as Audacity can convert WAV to FLAC.

**Can I change which formats a project accepts?**
The site owner sets the formats the site accepts at all (`allowed_formats` in `config.php`). A project's manager picks from those for each project.

**How much storage does each project get?**
The default is 500 MB per project (`default_project_limit_mb`). Only the site owners can change a project's limit; the project's manager can press "Ask the owners for more space". The app warns at 75% and 95% of the limit, and at 100% new uploads are blocked. Nothing is ever deleted automatically.

**A version says "audio file missing". What happened?**
The record is still there, but the file is not in the audio folder. The usual cause is the `collab_private/data/audio` folder being deleted, moved or replaced during an update or tidy-up. The owner's **Files** page (in the Admin menu; a banner on the start page points to it) lists what is missing and lets you put the original file back, checking it against its fingerprint where one was recorded.

**Can someone delete my files?**
Only the person who uploaded a version, or the project's manager, can delete its audio, and the record of the version stays in the history. A project's manager can **lock uploads**, which also stops audio being deleted, and can **approve** a version so it is clearly marked. Only a project's creator or a site owner can delete a whole project, and only by typing its title; the delete page offers an archive download first.

## People and passwords

**I forgot my password.**
Press "Forgot your password?" on the login page. If email is set up on the site, you get a one-time link (60 minutes). If email is not set up, ask the owner: the **People** page can make a one-time link for you (24 hours).

**What if the only owner is locked out?**
Keep email working (the Email page can send a test), and consider making a second owner on the People page. If it has still happened, use the emergency page: copy `recover-owner.php.example` to `public_html/collab/recover.php`, open it, and enter the owner's email and the `setup_code` from `config.php` (20+ characters). It shows a one-hour reset link and locks itself. **Delete `recover.php` afterwards.** The README's "If the only owner is locked out" section has the steps.

**Can the owner read everyone's work?**
Inside the app, a person (the owner included) sees only the projects they are a member of; owners can see a project's storage details and delete it, but they cannot open its audio or lyrics unless they are members. In practice, though, whoever holds the hosting login can reach `collab_private/data/`, which holds everything. If privacy between members matters, say so up front.

**Why is a password refused as "too easy to guess"?**
The app checks new passwords against a built-in list of very common ones and easy variants ("Password123!"), number runs, keyboard patterns, and anything built from your own name or email. Three or four unrelated words is a good choice.

**Can I run a demo copy next to the real site?**
Yes, but give it its own private folder (so it has its own database and audio) and its own settings file. If both copies share a web address (for example `yoursite.com/collab` and `yoursite.com/collab_demo`), also add `"session_name" => "demo_sid",` to the demo's `config.php`; otherwise the two copies keep logging each other out. A separate subdomain with its own HTTPS certificate avoids the problem and needs no setting.

**How do we hand the site to someone else?**
Make them an owner on the People page, then remove the old owner's rights. That changes who can run the app, but not who holds the hosting login or `config.php`. For a full handover, move the hosting (or copy both folders to hosting the group controls) and change the email password and other secrets. See "Handing the site over to someone else" in the README.

## Email

**Do we need email?**
No. The app works without it: the start page shows "N new" and each project shows what changed since your last visit. Email adds update summaries and password reset by link, and the reset link is the most valuable part.

**Do update emails go out by themselves?**
No. A project member presses **Email an update now**, and the "Others haven't been told yet" banner reminds people to do so. Fully automatic sending is an optional extra (see the README).

**Emails land in spam, or take hours.**
Check that the sending domain has SPF and DKIM records (and ideally DMARC), which your email provider shows you. On a brand-new domain, some providers (Microsoft addresses in particular) delay mail for a while. Wait rather than resending repeatedly, and check the spam folder.

**The "Forgot your password?" page says reset by email isn't available.**
Email is not set up, or `base_url` is missing from `config.php`. Both are needed, because the link in the email is built from `base_url`.

## Running it

**Which hosting works?**
Ordinary PHP shared hosting with PHP 8.1 or newer, `pdo_sqlite` and `mbstring`, and HTTPS. It was built and tested on Apache-style hosting with a DirectAdmin control panel. It was developed and tested on PHP 8.3 and has also run without errors on PHP 8.5.12; the code uses nothing newer than 8.1, but 8.1 itself has not been run. On nginx, `.htaccess` files are ignored, so keep `collab_private` outside the public folder (the recommended layout); see the next question.

**What if my host runs nginx?**
It works the same, with one rule: keep `collab_private` **outside** the public folder. nginx ignores `.htaccess` files, so they cannot protect the folder there. In a test with the folder inside the public folder on nginx, the database and the audio files were offered as downloads. With the recommended layout nothing in `collab_private` has a web address at all. If you cannot move it, ask your host to block the folder; `INSTALL.md` ("If your host runs nginx") has an example rule, and the address to check.

**How do I back up?**
Copy the whole `collab_private/data/` folder (database and audio together) before every update and now and then. To keep a finished project, use its **Download project archive** button.

**How do I update?**
Back up `data`, unzip the update over your site folders, then go through the "Check these" list in the matching `UPGRADING-stepN.md`. The database updates itself. Never delete or replace `collab_private/data/` or `config.php`.

**Can I change how it looks?**
Yes. The look is in `public_html/collab/style.css`. Updates never replace your copy; any CSS change comes as a small snippet to paste. Keep your own backup of the file.

**Can search engines find it?**
The app asks them not to index it (a header on every page, and a `robots.txt` template if you want one at the domain root). That is a request, not a lock: anything private is protected by the login.

**What happens to projects nobody touches?**
The app is for documenting songs, not for keeping abandoned projects. After a long quiet period (60 days by default) the owner gets buttons to send a notice, lock the project, send a final notice, and finally delete it. Nothing happens by itself, and paused projects are exempt.

**What is the licence?**
The plan is the GNU Affero General Public License (AGPLv3), with the copyright held by Mike Jordan. The `LICENSE` file will be added with the first public release.

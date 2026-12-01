# Upgrading to step 11d (storage limits: owners decide, managers ask)

This package also contains 11b (upload size warning) and the 11c README change, so you can install it whether or not 11b is
already on the site. One database change: a new small table (migration 15), made automatically the first time you open a page.
Back up `collab_private/data/` first, as always.

## What changed
- New projects start with a storage limit (default 500 MB, `default_project_limit_mb` in `config.example.php`; your live
  `config.php` keeps whatever it has, and projects that already exist keep their current limit, which may be none).
- Only owners change a project's storage limit. The Storage page now has a limit box per project. A manager sees the limit
  as text with an "Ask the owners for more space" button and an optional short message.
- Owners see requests on the Storage page and as a notice on the start page, and are emailed if email is set up and their
  email alerts are on. Changing the project's limit closes the request.
- The upload limit is now impossible to miss: a boxed IMPORTANT comment at the top of `config.example.php`, a notice on the setup page, a welcome message after setup, and its own README section.
- The New project page now explains the limit, MP3 for demos, FLAC for production, and the per-file upload limit.

## Install
1. Upload the files from `collab-step11d.zip` over the existing ones (new files: `project_limit.php`, `space_request.php`, `upload_check.js`).
2. Optional: add `"default_project_limit_mb" => 500,` to your live `config.php` (if you leave it out, new projects have no limit).

## Check these
1. Log in as an owner, open **Storage**: each project has a limit box with a Save button. Change one and Save: a message confirms it.
2. A bad value (such as `abc` or `0`) is refused with a message; blank means no limit.
3. Log in as a project manager who is not an owner, open their project: the Storage limit section shows the limit as text, no edit box.
4. Press "Ask the owners for more space" (with a short message). The page says it was sent or recorded. The button is replaced by "Your request ... was sent".
5. As an owner: the Storage page shows "Asking for more space" with who asked, and the start page shows a notice. If email is on, an email arrives.
6. As an owner, change that project's limit: the request disappears from both places.
7. Press the request button a second time within a day: refused politely.
8. Open **New project**: the notice about the limit, MP3/FLAC and the upload size is shown.
9. Upload a file under the limit still works; a file over `max_upload_mb` shows the friendly message (from 11b).
10. (Only matters on a fresh install) The setup page shows "Before you invite anyone" with the current upload limit, and the first start page after setup repeats it once.

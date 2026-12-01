# Upgrading to step 11b (upload size warning + troubleshooting)

No database change. No new settings are required.

## What changed
- New file `public_html/collab/upload_check.js` (the app's second tiny JavaScript file). When someone picks a file over the
  upload limit, the page shows a plain message and does not start the upload. Nothing is sent anywhere.
- `version_new.php` passes the limit to that script and loads it.
- `style.css`: a small rule so hidden messages stay hidden. `print.js` and `lyrics.php`: comment wording only.
- `config.example.php`: a comment about host firewalls. `README.md`: new Troubleshooting entry. `ARCHITECTURE.md`: file map.

## Install
1. Upload the files from the zip over the existing ones (same folders). `upload_check.js` goes in `public_html/collab/`.
2. Your own `config.php` is not touched. Optional: while your host's upload limit is still about 12.5 MB, set
   `"max_upload_mb" => 12,` in `collab_private/config.php`. People then see a clear message for bigger files.
   When the host raises its limit, set it back (for example 63).

## Check these
1. Open a project, then Add a version. The page looks as before (no message showing).
2. Choose a file under the limit: no message. Upload it: it works as before.
3. Choose a file over the limit (with `max_upload_mb` at 12, use the 20 MB test file): a red message appears at once saying
   the file's size and the limit. Click Upload: nothing is sent and you stay on the page.
4. Choose a small file again: the message disappears.
5. With the host limit still in place and `max_upload_mb` left at 63, a 20 MB file still gives the host's 500 page.
   That is expected until the host changes its limit. Setting `max_upload_mb` to 12 is the fix on your side.
6. Nothing else changed: lyrics Print button still works.

## Added in 11c (same day)
- `config.example.php`: default `max_upload_mb` is now 12 (your live `config.php` is not touched; you set 12 yourself).
- `README.md`: Setup step 5 "Check your host's upload limit".
Nothing to check beyond reading the new README step.

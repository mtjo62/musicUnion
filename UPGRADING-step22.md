# Step 22 - optional login-cookie name (for a demo next to the real site)

Install: unzip over your site folders. Only one code file changes: `collab_private/src/app.php`. Nothing changes on a site that doesn't use the new setting. No database change.

## What's new
- **`session_name` (optional) in `config.php`.** The login cookie is normally called `collab_sid`. Two copies of the app on the SAME web address (for example a demo at `yoursite.com/collab_demo` next to the real app at `yoursite.com/collab`) used to overwrite each other's cookie, which logged you out of one whenever you opened the other. Give the second copy its own name, for example `"session_name" => "demo_sid",`, and both can stay logged in.
- Only letters, digits and underscores are accepted (start with a letter, up to 32 characters). Anything else quietly falls back to `collab_sid`.
- A site that does not set it behaves exactly as before.
- `config.example.php` documents the setting (commented out). Your own `config.php` is never replaced.

## Check these
- [ ] Real site: do nothing. After the update, log in and check you are still logged in (you may be asked to log in once).
- [ ] Demo copy: add `"session_name" => "demo_sid",` to the demo's own `config.php` (inside the list, with a comma at the end of the line), upload the new `app.php`, then log in to the demo.
- [ ] Log in to the real app and the demo in the same browser, then switch back and forth. Neither should log you out.
- [ ] Do not set the same `session_name` on both copies.
- [ ] Demo and real app must still use different private folders (`PRIVATE_DIR` in each `_boot.php`) so they never share a database.

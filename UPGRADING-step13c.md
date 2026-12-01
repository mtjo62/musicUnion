# Upgrading to step 13c (Email page test, and keeping the app out of search engines)

Install after step 13b. No database change. Copy the files in the zip over the old ones, keeping the same folders. Do not overwrite `config.php`. This zip does NOT contain `style.css`, so your own CSS edits are untouched.

## What changed
- **Email page:** the "Check for news and email people now" button is gone (each project page keeps its own "Tell them now" button, and the cron job still works). The test email now has a box, filled with your own account email, so you can send a test to any address. A note explains that "Sent from" (`mail_from`) is the address mail appears to come from, not where the test goes, and must be a sender your provider allows (for SES, a verified address or domain).
- **Search engines:** every page and download now sends `X-Robots-Tag: noindex, nofollow, noarchive, nosnippet, noimageindex` (the meta tag stays). The folder's `.htaccess` sends it for style.css and the .js files too. New optional file `robots.txt.example`: copy it to the top of your website's public folder as `robots.txt` (read the notes inside; if the domain also has a public website, use the folder line instead of blocking everything).

## Check these
1. Email page: no "email people now" button. The test box shows your account email. Send a test to yourself, then to another address you own. Typing nonsense shows "doesn't look like an email address" and sends nothing.
2. Page headers: in the browser's developer tools (Network tab), reload the login page: the response headers include `X-Robots-Tag: noindex, nofollow, noarchive, nosnippet, noimageindex`. Check `style.css` too (that one comes from `.htaccess`; if it is missing there, your host has mod_headers off, which is harmless).
3. If your domain is only for musicUnion, copy `robots.txt.example` to the top public folder as `robots.txt` and open `https://yourdomain/robots.txt` to confirm it shows. If shadetreecoder.com also has a public site, use the `/collab/` line instead.
4. The installed `public_html/collab/.htaccess` is replaced by the new one: if you added your own lines to it, tell me first.

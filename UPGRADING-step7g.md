# Step 7g: cron.php (digest by web address, no host cron needed)

Adds ONE new file: `public_html/collab/cron.php`. Nothing else changes (config.example.php only gains a documented line).

## Install
1. Upload `cron.php` into `public_html/collab/` (next to login.php).
2. Make a secret: 30+ random letters and numbers (no spaces or quotes). Add to `collab_private/config.php`:
       "cron_key" => "YOUR-LONG-SECRET",
3. Visit `https://YOUR-SITE/collab/cron.php?key=YOUR-LONG-SECRET` once in a browser.
   You should see a line like `2026-11-12 21:30:01 sent 0, failed 0`.
4. Make something call that address every 15 minutes:
   - Free pinger: cron-job.org (create account, "Create cronjob", paste the address, every 15 minutes), or
   - Host cron: `wget -q -O /dev/null "https://YOUR-SITE/collab/cron.php?key=YOUR-LONG-SECRET"`

## Check these
- [ ] Address WITHOUT the key shows "Not found" (404).
- [ ] Address with a WRONG key shows "Not found".
- [ ] Address with the right key shows the `sent N, failed N` line.
- [ ] With "cron_key" removed or under 20 characters, even the right key gives 404 (feature off).
- [ ] After the pinger runs, a real change (upload in one account) produces an email to the other account after the wait time (notify_delay_minutes, default 10).
- [ ] Keep the key private: anyone who has the address can trigger the normal digest (it can't send to people with nothing new).
- [ ] Once pinging works, don't ALSO run the old cron job (harmless, but pointless).

## Notes
- The key travels in the web address, so it can appear in your host's access log. Use a key you use nowhere else.
- To change it later, edit config.php and update the pinger.

# Upgrading to step 12 (inactive-project stages)

Install after 11f, 11g and 11h. Back up `collab_private/data/` first. The database upgrades itself the first time you open any page (schema 15 to 16, one new table). Existing projects are unchanged.

## Files
Copy the files in the zip over the old ones, keeping the same folders. **Do not overwrite your own `config.php`.** Add these four lines to it if you want something other than the defaults (they are optional):

    "inactive_notice_days" => 60,
    "inactive_lock_days" => 30,
    "inactive_final_days" => 30,
    "inactive_delete_days" => 30,

Set `inactive_notice_days` to 0 to switch the feature off. New files: `public_html/collab/winddown.php` and `collab_private/src/winddown.php`.

## What it does
Nothing happens by itself. When a project has had no activity for 60 days, the site owner sees a banner on the start page with a button; each later step has its own button after 30 more days: send inactivity notice, lock and email members, send final notice, then a link to the usual delete page. While locked, every member can download the whole project (zip). Any new version, lyrics revision, approval, task, added member, or a person locking or unlocking ends the wind-down. Paused projects are never flagged.

## Check these
1. Open the start page: no new banners on a normal site, and nothing is broken.
2. To see a banner without waiting, set `"inactive_notice_days" => 1` in `config.php` and look at a project that has been quiet for a day or more. Put it back to 60 afterwards.
3. As owner, press **Send notice**: the message says whether members were emailed. Members then see "Inactivity notice" on the project page.
4. After the lock step (the buttons only appear after the waiting days), a member who is not the manager sees "Download project archive (zip)" on the project page, and the zip has the audio, lyrics, history and README.
5. Add a task to the project: the banner and notices go away (the project is active again). The History keeps the rows.
6. A paused project shows no wind-down notices.
7. Tell me if any wording in the emails or notices sounds too harsh or unclear.

<?php declare(strict_types=1);

/**
 * App configuration. Copy this file to collab_private/config.php and edit it.
 * Keep it outside the public web folder. Never share it: it holds passwords.
 * Everything marked (optional) can be left out.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

// HOW THIS FILE WORKS: it simply returns a list of "setting" => value pairs. The app reads
// it through config("setting", default) in src/app.php. Lines starting with // are comments
// (switched-off settings). Copy this file to collab_private/config.php and edit the copy.
return [
    // app_name: the site's name in page titles, the header, invites and emails. timezone: how dates are displayed.
    "app_name"             => "musicUnion",     // shown in page titles and emails
    "timezone"             => "America/New_York",

    // Database, sessions and audio live here. Created automatically.
    // data_dir: where the database (app.sqlite), uploaded audio, sessions and error.log are kept. Must be OUTSIDE the public web folder.
    "data_dir"             => __DIR__ . "/data",

    // Needed once, to create the first (owner) account at setup.php.
    // Replace with a long random string, and delete setup.php afterwards.
    "setup_code"           => "CHANGE-ME-TO-A-LONG-RANDOM-STRING",

    // ============================================================================================================
    // IMPORTANT: THE UPLOAD LIMIT. Read this before you invite anyone.
    // max_upload_mb is the biggest single audio file, in megabytes. 12 is the safe starting point.
    // Many shared hosts run a web firewall that refuses any upload over about 12.5 MB and shows a plain
    // "500 Internal Server Error" page, before this app can explain anything. If you raise this number, upload a test
    // file of that size right away. If you get a 500 page, set it back and ask your host to raise its limit.
    // (The app also respects PHP's own limits and uses the smaller.) MP3 and FLAC fit comfortably under 12 MB.
    // ============================================================================================================
    "max_upload_mb"        => 12,

    // invite_days: how many days an invitation link works. session_idle_seconds: automatic logout after this long without a click (28800 = 8 hours).
    "invite_days"          => 7,        // how long an invite link stays valid
    "session_idle_seconds" => 28800,    // log out after 8 hours without activity

    // PASSWORD RESET (step 14). reset_email_minutes: how long a link emailed from "Forgot your password?" works (needs email set up below).
    // reset_owner_hours: how long a link an owner makes on the People page works.
    "reset_email_minutes"  => 60,
    "reset_owner_hours"    => 24,

    // session_name (optional, step 22): the name of the login cookie. Leave it out for a normal site. Set it ONLY on a second copy of
    // the app that lives on the same web address as another one (for example a demo at yoursite.com/demo next to the real
    // app), so the two do not log each other out. Letters, digits and underscores only, e.g. "demo_sid".
    // "session_name"      => "demo_sid",

    // true on a live HTTPS site. Set false only for local testing over plain http.
    "cookie_secure"        => true,

    // Uploads and storage (optional)
    // UPLOADS AND STORAGE. (The upload limit is near the top of this file because it matters on day one.)
    // storage_limit_mb = total audio the whole site may hold.
    // allowed_formats = the formats the site accepts at all; default_project_formats = what each new project starts with;
    // default_project_limit_mb = the cap each new project starts with (0 = none).
    "storage_limit_mb"          => 8000,    // whole-site ceiling; 0 or left out means use the disk's free space
    "allowed_formats"           => "wav,mp3,flac",   // the most any project may accept
    "default_project_formats"   => "wav,mp3,flac",   // what a new project starts with
    // INACTIVE PROJECTS (step 12). Days with no activity (new version, lyrics, approval, task, member added) before a site
    // owner gets a button to send the members an inactivity notice. Then, each after the previous step: days until the
    // owner may lock it, until they may send a final notice, and until they may delete it. Nothing happens by itself: each
    // step is a button only a site owner can press. 0 for inactive_notice_days turns the whole thing off. Paused projects are exempt.
    "inactive_notice_days" => 60,
    "inactive_lock_days" => 30,
    "inactive_final_days" => 30,
    "inactive_delete_days" => 30,
    "default_project_limit_mb"  => 500,     // storage limit given to each new project; 0 = none. Only the site owners can change a project's limit

    // STORAGE WARNINGS (step 11). A project's manager sees a banner at storage_warn_percent of the project's own limit,
    // a stronger one at storage_urgent_percent (the site's owners see that one too, with a button to email the manager).
    // A project WITHOUT a limit triggers the banner (manager and owners) once it holds project_warn_mb of audio; 0 turns that off.
    // Every warning suggests downloading and deleting old audio versions. Nothing is ever deleted automatically.
    "storage_warn_percent"      => 75,
    "storage_urgent_percent"    => 95,
    "project_warn_mb"           => 2000,

    // EMAIL SETTINGS (all optional). Email stays OFF until smtp_host and mail_from are both set.
    // Read by src/mail.php (sending) and src/notify.php (digests). Remove the leading // to switch a line on.
    // Never paste your password into chat or email; type it into your own copy of config.php only.
    // Email (optional). Without smtp_host and mail_from, email is simply off and the app still works:
    // the "N new" badges and "Since your last visit" list do not need it.
    // Presets for common providers are on the owner's Email page.
    // "smtp_host"            => "mail.example.com",
    // "smtp_port"            => 587,
    // "smtp_encryption"      => "starttls",       // "starttls" (587), "ssl" (465) or "none"
    // "smtp_user"            => "mailbox-or-smtp-user",
    // "smtp_password"        => "its-password",
    // "mail_from"            => "noreply@example.com",   // must be on a domain your provider has verified
    // "mail_from_name"       => "musicUnion",
    // "mail_reply_to"        => "you@example.com",      // where replies go; leave out to use mail_from
    // "base_url"             => "https://example.com/collab",   // for links inside emails; no trailing slash
    //   NOTE (step 15): password-reset emails are only sent when base_url is set.
    // "notify_delay_minutes" => 10,                // wait until the newest item is this old before emailing
    // "cron_key"             => "",                // long random secret (20+ chars) to allow cron.php?key=... (for hosts where cron won't run)
    // "smtp_verify_cert"     => true,              // false only as a last resort
    // "smtp_timeout"         => 15,
];

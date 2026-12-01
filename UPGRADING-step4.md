# Upgrading from step 3 to step 4 (lyrics, CSV export, formats, storage limits)

Back up collab_private/data/app.sqlite first. Then upload these, replacing the old copies.
Three database changes (migrations 4, 5 and 6) run automatically the first time any page loads.
If you already uploaded the first copy of step 4, upload this one over it: only the last change runs.

collab_private/src/: app.php, db.php, layout.php, projects.php, versions.php, lyrics.php (new)
public_html/collab/: project.php, style.css, version_new.php,
                     lyrics.php (new), lyrics_edit.php (new), lyrics_compare.php (new),
                     export.php (new), storage.php (new)

config.php is NOT included. Everything below is optional; without it the defaults apply.
Add any of these to your own collab_private/config.php:

    "allowed_formats"          => ["wav", "mp3", "flac"],  // the most this SERVER will take (default: all three)
    "default_project_formats"  => ["mp3", "flac"],         // what NEW projects start with (default: same as above)
    "default_project_limit_mb" => 0,                       // limit given to each NEW project; 0 = none

How the two format settings work together: allowed_formats is the ceiling for the whole site.
default_project_formats is only where each new project starts; its creator can then tick or
untick any format the site allows. So for your 10 GB host I'd leave allowed_formats alone, set
default_project_formats to ["mp3", "flac"], and let a creator turn WAV on for something small
like 30-second TikTok clips. If you want WAV impossible everywhere, leave it out of
allowed_formats instead. Changes only affect new uploads: files already uploaded keep playing
and downloading. Also add the two lines from step 3 ("max_upload_mb" => 63, "storage_limit_mb"
=> 8000).

What's new
- Lyrics: any project member can write or edit them. Every save is a new numbered revision
  with the author, time and an optional "what changed" note. Nothing is ever overwritten or
  deleted. You can read any old revision, compare any two (added lines marked +, removed
  lines marked -, with line-through, so it doesn't rely on colour), and restore an old
  wording (it is saved as a NEW revision on top).
- Edit collisions: if two people edit at once, the second save is refused with a warning and
  a link to see what changed; their text stays in the box. Nothing is lost either way.
- Saving lyrics raises the "New" badge for the other members, like a new version does.
- Export list (CSV): one row per version, oldest first, for Excel, LibreOffice, Numbers or
  Google Sheets. Dates are YYYY-MM-DD HH:MM. Text that starts with = + - or @ gets a leading
  apostrophe so a spreadsheet can't run it as a formula.
- Accepted formats, per project: the creator ticks which of the site's formats their project
  takes (Accepted formats on the project page). The upload page lists only those, and the
  server checks them, including the real file type, so renaming a WAV to .flac doesn't get
  past it. A project that never chose follows default_project_formats, even if you change that
  later. If a creator's choice no longer overlaps what the site allows (say you later switch
  WAV off for the whole site), the site's list is used so uploads never become impossible.
- Most DAWs can import FLAC but not export it, so when WAV is refused the message says to
  convert to FLAC (Audacity and similar free tools do it; use a 24-bit WAV as the source, since
  FLAC can't hold 32-bit float losslessly).
- Storage limit per project, set by the project creator on the project page (whole MB; blank =
  none). It stops one busy project from using all the space. The site-wide limit still applies.
  Lowering a limit below current use deletes nothing; it just blocks new uploads until some
  audio is removed or the limit is raised.
- Storage details page for each project: usage by person and the ten largest files, with a
  delete link where you're allowed to delete. The owner also gets a Storage link in the menu:
  usage by project and by person across the site.

Please check these decisions, and tell me if you want any changed
- The owner's site-wide Storage page lists every project's title, who started it and its size,
  including projects the owner isn't a member of. It shows no lyrics, notes or audio, and the
  owner still can't open those projects. If you'd rather it showed only totals, say so.
- Any member can edit lyrics, not only the project creator.
- A creator can switch any format the site allows back on for their own project, so
  default_project_formats is a default, not a lock. allowed_formats is the lock.
- Lyric revisions can't be deleted from inside the app, by anyone. If something that shouldn't
  be kept gets pasted in, the fix is a manual edit of the database.

Tested: a real PHP 8.3 server, 216 automated checks: the original 54 plus lyrics (saving,
validation, collisions, compare, restore, permissions), CSV contents, formats (site-wide and
per project), limits, the storage pages, and a real upgrade from the step 3 files and
database (old data and audio intact, scrubbing still works, schema moves to version 6). The line comparison also passed
3000 random cases. Not tested: your Apache host, and opening the CSV in Excel/LibreOffice
itself (the file format is standard, so it should open cleanly; tell me if accents look wrong).

Known limitations
- The storage limits are soft: two uploads at the very same moment could overshoot by one file.
- Lyric comparison is line by line; a changed word marks the whole line.
- Lyrics are limited to 20,000 characters and 500 lines.
- Notes on a version still can't be edited after upload.
- No notifications yet (step 5).

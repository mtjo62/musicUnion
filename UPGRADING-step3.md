# Upgrading from step 2 to step 3 (audio versions)

Back up collab_private/data/app.sqlite first. Then upload these, replacing the old copies.
The new table is created automatically the first time any page loads (migration 3).

collab_private/src/: app.php, db.php, helpers.php, versions.php (new)
public_html/collab/: project.php, style.css, audio.php (new), version_new.php (new), version_delete.php (new)

config.php is NOT included (it holds your setup code). Optionally add these two lines to
your own collab_private/config.php; without them the defaults shown are used:

    "max_upload_mb"    => 60,     // per file; the server's own limits can only lower this
    "storage_limit_mb" => 8000,   // the warning/blocking ceiling for all audio together

Your host allows 64M uploads, so the real limit is about 63 MB (64 MB minus room for the form
fields). To use all of it, set "max_upload_mb" => 63. Set storage_limit_mb below your host's
10 GB quota, since the site's other files and the database count toward it too.

What's new
- Add a version: one audio file (WAV, MP3 or FLAC) plus stage, optional title, optional
  tempo/key, an "AI was used" box with a short note, and a free-text note.
- Versions are numbered automatically (v1, v2...) and never overwritten.
- Versions list on the project page, newest first, each with the browser's audio player.
- Playback and downloads go through audio.php, which checks the person is a member of the
  project. Files are stored outside the public folder under random names.
- audio.php supports HTTP Range, so you can scrub through a track.
- Delete audio: the uploader can delete their own, and the project creator can delete anyone's,
  after a confirmation page. The record (who, when, stage, notes) stays.
- Storage meter on the project page; warning from 80%; uploads blocked when full.
- Uploads are checked by real file type (first bytes), not just the file name.

Tested: a real PHP 8.3 server with 54 automated checks (upload, rejections, quota, Range,
permissions, deletion, CSRF, the "New" badge). Not tested: your actual Apache host, so check
that scrubbing works on the live site, and watch the host's error log on the first uploads.

Known limitations
- Timestamps are whole seconds, so if someone uploads in the same second you open the project,
  you might miss the "New" badge. In practice that is vanishingly rare.
- No upload progress bar (that needs JavaScript); large files just take a while.
- Notes on a version can't be edited after upload yet.
- If the host puts a proxy or compression module in front of PHP, some browsers may not scrub;
  tell me and we'll adjust.

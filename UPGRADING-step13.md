# Upgrading to step 13 (missing audio check, and put the original back)

Install after step 12 and 11i. Back up `collab_private/data/` first (including the `audio` folder). The database upgrades itself on the first page you open (schema 16 to 17, one new table). Copy the files in the zip over the old ones, keeping the same folders. Do not overwrite your own `config.php`. New files: `public_html/collab/files_check.php`, `public_html/collab/version_reattach.php`, `collab_private/src/reattach.php`.

## What it does
- Owner start page: a banner when audio files are missing from the server, and **Admin settings > Files** listing them (project, version, uploader, date, original name, short fingerprint).
- Project page: a version whose file is missing shows a note instead of a player. The uploader or the project creator gets "put it back here".
- That page accepts the ORIGINAL file only: same size and same SHA-256 as recorded at upload. Anything else is refused and nothing is saved. Success is recorded in the project history.
- Audio that someone deleted on purpose is not treated as missing and can't be put back.

## Check these
1. Start page: since your audio folder lost its files, expect the banner. Open Admin settings > Files and confirm the list matches what you know is gone.
2. As the creator, open a project with a missing version: you see "The audio file for this version is missing ... put it back here". A member who is neither uploader nor creator sees the note without the link.
3. Upload a DIFFERENT file at the put-it-back page: it must be refused with "not the same file", and the version still has no audio.
4. Upload the exact original (same file you first uploaded): it is accepted, the player works, and the history shows "put the original audio for vN back" with the fingerprint.
5. The banner count goes down by one each time. When all are fixed (or you decide to leave some), Files says "All audio files are present" only when nothing is missing.
6. Older versions: if a file still can't be put back with "no fingerprint on record", tell me which one.

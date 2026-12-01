# Upgrading to step 13b (re-attach: older versions and "fill in all matching")

Install after step 13. Back up `collab_private/data/` first. The database upgrades itself on the first page you open (schema 17 to 18, one small column). Copy the files in the zip over the old ones, keeping the same folders. Do not overwrite `config.php`.

## What changed
- Versions with NO fingerprint on record (the oldest ones, uploaded before fingerprints existed) can now be put back. They are checked by size and original file name, and the project history says "only the size and file name were checked". Versions with a fingerprint are still checked by SHA-256, exactly as before.
- One uploaded file also fills in every other missing version it fits, that you are allowed to repair (you are the uploader or the project creator): the same fingerprint, or, for the older no-fingerprint versions, the same size and file name. So uploading "My New Song.mp3" once should restore every copy of it, and "My New Song (2).mp3" once the others.

## Check these
1. On the Files page, note how many are missing. Open one version of "My New Song.mp3" and put the original back. The message should say it also fits N other missing versions.
2. Files now lists fewer rows. Do the same with "My New Song (2).mp3".
3. A file with the right size but a different name is refused for the old no-fingerprint versions (rename it to the original name and try again).
4. Open a restored old version's project history: it should say "No fingerprint was recorded ... only the size and file name were checked", with the file's SHA-256.
5. Play a few restored versions. Anything still missing: tell me which and why it was refused.

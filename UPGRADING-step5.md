# Upgrading from step 4 to step 5 (provenance and project history)

Back up collab_private/data/app.sqlite first. Then upload these, replacing the old copies.
One database change (migration 7) runs automatically the first time any page loads.
No config changes are needed.

collab_private/src/: app.php, db.php, lyrics.php, versions.php, history.php (new)
public_html/collab/: export.php, lyrics.php, lyrics_edit.php, project.php, style.css,
                     version_new.php, history.php (new)

If you are still on step 3, upload the step 4 files and then these (or both zips together).
That path is tested too.

What's new (everything is optional)
- Per version, a clearer AI record: AI tool and model (for example "Suno v4.5"), what the AI
  did (the existing note), and a prompt or settings reference. They are saved only if the
  "AI was used" box is ticked.
- Made from: pick the earlier version a new one came from, so the project has a lineage
  (demo, AI stems, your bass and drums, mix). Shown on each version, with a link to the source.
- Lyrics: tick "AI helped with this revision" and name the AI. The history table and revision
  page show it.
- A SHA-256 fingerprint of every uploaded file, calculated by the server. It identifies the
  exact file: if someone later has a file with the same fingerprint, it is the same file.
  Versions uploaded before this step have none.
- Project history (new button on the project page): one timeline of the project, oldest
  first. It lists who started it, who joined, every version with its stage, AI details,
  made-from, notes, original file name and fingerprint, removed audio, and every lyric
  revision. The top has a summary such as "AI used on 3 of 7 versions: Suno v4.5 (3)". It prints
  cleanly; use the browser's Print and Save as PDF to keep a copy.
- The CSV export gains: Made from (version), AI tool / model, Prompt / settings, SHA-256.

Please check these decisions
- The history is built from the records the app already keeps, not from a separate log. So it
  covers everything uploaded before this step too. The price: people who were removed from a
  project and changes to the pause, format and storage settings aren't shown, because nothing
  records them.
- The history shows what people typed. The app can't check it, and the page says so.
- Provenance can't be edited after upload yet, same as version notes. I held off on purpose:
  silent edits would weaken the record. If you want corrections, I'd add "add a correction"
  entries that sit beside the original instead of replacing it. Tell me if you want that.
- The fingerprint shows a file is unchanged. It is not proof of who made it or when. I'd keep
  the wording to "records" and "history", not "proof" or "legal".

Plan from here: step 6 notifications (in-app first, email second), step 7 final security pass.

Tested: a real PHP 8.3 server, 275 automated checks: the 188 app checks (including 42 new
ones for provenance, fingerprints, the history page, escaping and the CSV columns), 54 for
formats, and upgrades from a real step 3 install and from a real step 4 install with old
data, audio, lyrics and removed audio (all intact, history works on it). Not tested: your
Apache host, and printing the history page to PDF in your browser.

Known limitations
- Old versions show "tool not recorded" and no fingerprint, because that information was
  never collected.
- Provenance and version notes can't be edited after upload (see above).
- The history page shows every event on one page; very long projects will scroll.

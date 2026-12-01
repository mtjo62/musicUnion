<?php declare(strict_types=1);
/**
 * FILE: howto.php  --  HOW TO USE musicUnion (step 19)
 *
 * PURPOSE
 *   A plain-language walkthrough for new members: what each part is for and what good habits make the history useful. Like the About page
 *   its text lives in the code (not editable by a site owner), uses the normal layout and style.css, and anyone may read it, logged in or
 *   not. It names only things that exist in the app today, so update it whenever a screen or button is renamed.
 *
 * WHAT IT CONNECTS TO
 *   layout.php (page_start/page_end), current_user() for the header. Linked from the start page (index.php).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

page_start("How to use musicUnion", current_user());
?>
<p>musicUnion is a private place to share versions of a song and its lyrics with the people you work with, and to keep a record of how the song was made. This page explains the parts and a few habits that make the record worth having.</p>

<h2>The one habit that matters most: write good notes</h2>
<p>The app records the date, the person and the file by itself. Only you can record <em>why</em>. A history that says "Version 4, Tuesday, Dana" is far less useful than one that says "Version 4: changed the rhythm guitar part to piano". Notes are optional, and a hurried note is better than none, but the history is only as useful as the notes people write.</p>

<h2>Your projects</h2>
<p>The start page lists the projects you belong to. A project is normally one song. A small badge shows "New" for a project you have never opened and "N new" for things others added since your last visit. Open a project to see everything in it, with a "Since your last visit" box at the top.</p>
<ul>
    <li><strong>New project:</strong> give it a title (a working title is fine; the creator can rename it later and the old wording stays in the history). In the note, say what the song is for and anything others should know: who it is for, the style or voice you want, the themes of the lyrics, and whether AI tools are welcome.</li>
    <li><strong>The project's creator is its manager.</strong> The manager adds members, can pause the project, can approve versions and lyrics, can lock them, and can delete the project.</li>
</ul>

<h2>Adding a version</h2>
<p>On a project page choose to add a version and pick the audio file. Fill in what you know:</p>
<ul>
    <li><strong>Stage:</strong> Idea, Demo, Tracking, AI generation, Stem prep, Rough mix, Mix, Master or Other.</li>
    <li><strong>Title and tempo / key:</strong> short labels such as "acoustic mix" or "105 BPM, Am".</li>
    <li><strong>Made from:</strong> pick the earlier version this one came from, so the history shows how versions connect.</li>
    <li><strong>AI details:</strong> tick "AI was used" if it was, then say which tool and model, what it did and, if you want, the prompt or settings. Leave it unticked for human-made work.</li>
    <li><strong>Note:</strong> say what changed in <em>this</em> version, for example "Added ambient synth to fill up the background" or "Had Chad redo the lead part".</li>
</ul>
<p>Every upload gets a fingerprint (SHA-256) so a restored or re-uploaded file can be matched against the original. Accepted formats and the largest file size are shown on the upload page. MP3 is good for demos; FLAC is good for production audio because it keeps full quality at about half the size of a WAV.</p>

<h2>Lyrics</h2>
<p>Write the lyrics once on the project page, then edit as often as you like. Every save is a new revision, and earlier wording is never lost. You can open any revision, compare two of them, restore older wording as a new revision, and print the lyrics. If two people edit at the same time, the second save is refused so nobody's work is overwritten, and you are asked to look at the newer text first.</p>

<h2>Working together</h2>
<ul>
    <li><strong>Members:</strong> the manager adds people from those who already have accounts. New people join through an invitation link from a site owner.</li>
    <li><strong>Tasks:</strong> any member can give a task to any member, including themselves ("Redo the bridge", with an optional note and due date). Open tasks show on the project page and your start page; mark them done when finished.</li>
    <li><strong>Updates by email:</strong> if the site has email set up, the project page has an "Email an update now" button, and a banner reminds you when someone hasn't been told about new changes. Nothing is emailed automatically. You can turn update emails on or off for yourself on the Account page.</li>
</ul>

<h2>Approving and locking (project manager)</h2>
<p>The manager can <strong>approve</strong> a version or a lyric revision, with a short note, to mark "this is the one". An approval can be withdrawn later. The manager can also <strong>lock the lyrics</strong> (no new revisions) or <strong>lock uploads</strong> (no new versions, and audio can't be deleted, so approved files stay put). Locks can be undone at any time. Nothing is deleted when you lock.</p>

<h2>History, export and archive</h2>
<p>The project's <strong>History</strong> page lists everything in order: uploads with their AI details and notes, lyric revisions, approvals, locks and tasks, with the dates and the people involved. The history only grows; entries are never rewritten. "Export list (CSV)" gives the versions as a spreadsheet. When a project is finished, the manager (or a site owner) can download a <strong>project archive</strong> (a zip with the audio, the version list, the lyrics and the history) before deleting it.</p>

<h2>Space</h2>
<p>Each project has a storage limit. The manager sees a warning as it fills up and can ask the site owners for more. Deleting a version's audio frees space, but the record of that version stays in the history. Download anything you want to keep first.</p>

<h2>Your account</h2>
<p>The Account page lets you change your password and choose whether to get update emails. Use a password you don't use anywhere else; three or four unrelated words work well. If you forget it, use "Forgot your password?" on the login page, or ask a site owner for a reset link. Please don't share your login: the history names who did what.</p>

<h2>If something looks wrong</h2>
<p>If a version says "audio file missing", or a page gives an error, tell a site owner. They can see the details and fix most things. For more about the software itself, see <a href="about.php">About musicUnion</a>.</p>
<?php
page_end();

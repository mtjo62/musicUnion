<?php declare(strict_types=1);
/**
 * FILE: about.php  --  ABOUT musicUnion (step 13f)
 *
 * PURPOSE
 *   A short page about the software itself and the people and tools behind it. Unlike the Terms page this text is NOT editable by a site
 *   owner: it lives in the code on purpose, so every site running musicUnion carries the same information and acknowledgements. It uses
 *   the normal page layout and style.css, and anyone may read it (logged in or not).
 *
 * WHAT IT CONNECTS TO
 *   layout.php (page_start/page_end, the footer link), current_user() for the header.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

page_start("About musicUnion", current_user());
?>
<p>musicUnion is a small, private space where musicians, writers and producers can collaborate on song versions and lyrics. You can create detailed records of the song's production, including which tools (and which AI tools) were used along the way. Access is by invitation only.</p>
<p>Invited members can create and manage projects from simple TikTok audio sound bites to full song production. From beginning to end, musicUnion creates a detailed record and history of all phases of your recording process, which helps support transparency, provenance, and accountability.</p>

<h2>What it keeps</h2>
<ul>
    <li>Every audio version, with who added it, when, and notes about what changed.</li>
    <li>Every lyric revision, so earlier wording is never lost.</li>
    <li>Approvals, locks and tasks, as a history that only grows: entries are added, never rewritten.</li>
    <li>A fingerprint (SHA-256) of each audio file, so a restored file can be matched against the original.</li>
</ul>
<p>The history is a record kept by this site. It is not a legal document.</p>

<h2>How it is built</h2>
<p>musicUnion is plain PHP and SQLite with no third-party code libraries, made to run on ordinary shared web hosting. Audio and data are stored outside the public web folder, and every page checks that you belong to the project before showing it.</p>

<h2>Source code</h2>
<p>musicUnion is free software under the GNU Affero General Public License, version 3 or later. The source code is at <a href="https://github.com/mtjo62/musicUnion" rel="noopener">github.com/mtjo62/musicUnion</a>.</p>

<h2>Acknowledgements</h2>
<ul>
    <li>Designed and directed by its author, shadetreeCoder, a home musician, step by step and tested on real hosting.</li>
    <li>Written with the help of Claude, an AI assistant from Anthropic. The AI helped write and test the code; the decisions and the testing on a live site were the author's.</li>
    <li>Thanks to the friends who tried it early and said what was confusing.</li>
</ul>
<?php
page_end();

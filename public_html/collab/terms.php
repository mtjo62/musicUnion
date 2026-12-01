<?php declare(strict_types=1);
/**
 * FILE: terms.php  --  THE TERMS PAGE (optional, step 13e)
 *
 * PURPOSE
 *   Shows the site's terms of use if the owner has published them. The text is not kept in the app or the database: it is a plain
 *   HTML file the owner edits by hand (collab_private/terms.html, made by copying terms.example.html). No file = no page and no
 *   footer link. Anyone can read it, logged in or not, so an invited person can read it before choosing a password.
 *
 * WHAT IT CONNECTS TO
 *   layout.php (terms_available(), page_start/page_end, footer link), current_user() for the header.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

// No terms published: behave as if the page does not exist.
if (!terms_available()) {
    http_response_code(404);
    page_start("Not found", current_user());
    echo "<p>There is no terms page on this site.</p>\n";
    page_end();
    exit;
}

page_start("Terms of Service", current_user());
// The file is written by the site owner (trusted), so it is printed as it is. The strict CSP still blocks scripts and inline styles in it.
readfile(PRIVATE_DIR . "/terms.html");
page_end();

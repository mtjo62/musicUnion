<?php declare(strict_types=1);
/**
 * FILE: _boot.php  --  THE DOORWAY INTO THE PRIVATE CODE
 *
 * PURPOSE
 *   Every page in this folder starts with: require __DIR__ . "/_boot.php";
 *   This file tells PHP where the private folder is, then loads the bootstrap
 *   (src/app.php) which sets up everything else. Keeping the real code in a private
 *   folder means a web visitor can never download or view it.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   browser -> some page (e.g. login.php) -> require _boot.php -> require src/app.php
 *   The leading underscore matters: public_html/collab/.htaccess refuses to serve any
 *   file whose name starts with "_", so nobody can open this file by its URL.
 *
 * WHAT IT CONNECTS TO
 *   collab_private/src/app.php. If you move the private folder, change the define().
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

// The folder holding config.php, src/ and data/. Keep it OUTSIDE the public web folder.
// Default layout:  /home/you/collab_private   and   /home/you/public_html/collab
// Edit this line if your folders are arranged differently.
define("PRIVATE_DIR", dirname(__DIR__, 2) . "/collab_private");

require PRIVATE_DIR . "/src/app.php";

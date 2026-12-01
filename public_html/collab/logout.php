<?php declare(strict_types=1);
/**
 * FILE: logout.php  --  LOG OUT (no page of its own)
 *
 * PURPOSE
 *   Ends the session. Only reachable by the 'Log out' button in the navigation, which
 *   is a small POST form, so a stranger's link or image cannot log you out.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   POST from the button in layout.php. A plain GET gets "405 Method not allowed".
 *
 * WHAT IT CONNECTS TO
 *   require_post() (helpers.php), csrf_check() (csrf.php), logout_user() (auth.php).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

// Refuse anything that isn't a POST, and anything without the right security token.
require_post();
csrf_check();
// Wipe the session, then go back to the login page.
logout_user();
redirect("login.php");

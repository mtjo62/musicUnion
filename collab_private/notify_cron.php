<?php declare(strict_types=1);
/**
 * FILE: notify_cron.php  --  THE COMMAND-LINE ENTRY POINT FOR THE EMAIL DIGEST
 *
 * PURPOSE
 *   A tiny script meant to be launched by the server's scheduler (cron), not by a
 *   browser. Each run checks for news and emails people.
 *
 * HOW IT IS REACHED
 *   cron -> php /path/to/collab_private/notify_cron.php
 *   It sits OUTSIDE the web root, so a visitor cannot run it from the web even by guessing.
 *
 * WHAT IT CONNECTS TO
 *   src/app.php (bootstrap) and notify_run() in src/notify.php. Its printed output
 *   is what cron mails to you or writes to a log; the exit code is 1 if any email failed.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

/**
 * Run from cron, for example every 15 minutes:
 *     php /home/YOU/collab_private/notify_cron.php
 * Command line only. Sends each person one email listing what others did since they last looked.
 */

// Belt and braces: if this ever ran through a web server, answer 404 and stop.
if (PHP_SAPI !== "cli") {
    http_response_code(404);
    exit;
}

// Tell app.php where the private folder is (normally _boot.php does this for pages).
define("PRIVATE_DIR", __DIR__);

require __DIR__ . "/src/app.php";

// Run one pass. The config value is in minutes; notify_run wants seconds (hence * 60).
$result = notify_run(max(0, (int)config("notify_delay_minutes", 10)) * 60);

// Print a summary line and then one line per person; this is what you see in the cron log.
echo date("Y-m-d H:i:s") . " sent " . $result["sent"] . ", failed " . $result["failed"] . "\n";

foreach ($result["lines"] as $line) {
    echo "  " . $line . "\n";
}

exit($result["failed"] > 0 ? 1 : 0);

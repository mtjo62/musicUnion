<?php declare(strict_types=1);
/**
 * FILE: cron.php  --  WEB-TRIGGERED EMAIL DIGEST (for hosts where real cron won't work)
 *
 * PURPOSE
 *   Does the same job as collab_private/notify_cron.php, but can be started by visiting a
 *   web address. Point any free "ping a URL every 15 minutes" service at it (cron-job.org,
 *   EasyCron, UptimeRobot) or use your host's cron with wget/curl.
 *
 * SECURITY
 *   Off unless config.php has "cron_key" set to a long random secret (at least 20 characters).
 *   A request must supply the same key: cron.php?key=THE-SECRET. Anything else gets a plain
 *   404, as if this file did not exist. The key is compared in constant time.
 *   Even if someone learned the address, the worst they can do is run the normal digest,
 *   which only emails people who really have unseen news (the wait time and 'already told'
 *   records still apply), so it cannot be used to spam.
 *
 * WHAT IT CONNECTS TO
 *   _boot.php -> src/app.php; notify_run() in src/notify.php (it takes its own lock, so two
 *   overlapping requests cannot send the same email twice).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

// Never let a browser or proxy keep a copy of this answer.
header("Content-Type: text/plain; charset=utf-8");
header("Cache-Control: no-store");

// Plain 404 that gives nothing away.
$deny = static function (): never {
    http_response_code(404);
    echo "Not found\n";
    exit;
};

// The secret from config.php. Too short or missing means the feature is switched off.
$expected = (string)config("cron_key", "");
if (strlen($expected) < 20) {
    $deny();
}

// The secret from the request (query string or POST); must match exactly.
$given = (string)($_GET["key"] ?? $_POST["key"] ?? "");
if ($given === "" || !hash_equals($expected, $given)) {
    $deny();
}

// A digest can take a while if many emails are sent; don't let PHP's time limit cut it short.
@set_time_limit(120);

// Same call notify_cron.php makes (config value is minutes; notify_run wants seconds).
$result = notify_run(max(0, (int)config("notify_delay_minutes", 10)) * 60);

echo date("Y-m-d H:i:s") . " sent " . $result["sent"] . ", failed " . $result["failed"] . "\n";
foreach ($result["lines"] as $line) {
    echo "  " . $line . "\n";
}

// Tell the pinging service if something failed (some services alert on non-200).
if ($result["failed"] > 0) {
    http_response_code(500);
}

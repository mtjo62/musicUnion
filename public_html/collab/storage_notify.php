<?php declare(strict_types=1);
/**
 * FILE: storage_notify.php  --  OWNER'S "EMAIL THE MANAGER" BUTTON (storage warning)
 *
 * PURPOSE
 *   When a project is nearly full (95% or more of its limit) or has grown very big with no limit, the site's owners
 *   see a banner on the start page. Its button posts here. This sends ONE email to the project's manager (the
 *   creator) asking them to download and delete old audio versions. Nothing is deleted by the app, and nothing is
 *   sent unless an owner presses the button (the same "manual alerts" rule as the update emails).
 *
 * HOW A REQUEST REACHES THIS FILE
 *   POST from the owner's banner on index.php. A plain link (GET) gets 405.
 *
 * WHAT IT CONNECTS TO
 *   require_owner() (auth.php), storage_alert() and storage_alert_text() (src/storage_alerts.php),
 *   send_email() (mail.php). Stores storage_alert_at / storage_alert_by on the project so the banner can say
 *   "Manager emailed 2026-11-14 10:15".
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

require __DIR__ . "/_boot.php";

// Owners only, POST only, with the security token.
$owner = require_owner();
require_post();
csrf_check();

$raw = post_string("id");
$stmt = db()->prepare(
    "SELECT p.id, p.title, p.storage_limit_mb, u.id AS manager_id, u.display_name, u.email, u.disabled, u.email_notify
     FROM projects p JOIN users u ON u.id = p.created_by WHERE p.id = ?"
);
$stmt->execute([ctype_digit($raw) && strlen($raw) <= 12 ? (int)$raw : 0]);
$p = $stmt->fetch();

if (!is_array($p)) {
    flash_set("That project doesn't exist.");
    redirect("index.php");
}

// Only send when there is still something to warn about (the manager may have cleared space since the banner was drawn).
$alert = storage_alert($p);

if ($alert === null || $alert["level"] === "warn") {
    flash_set("Storage in \"" . $p["title"] . "\" is no longer a concern, so no email was sent.");
    redirect("index.php");
}

if (!email_enabled()) {
    flash_set("Email isn't set up on this site, so nothing was sent. Tell " . $p["display_name"] . " yourself.");
    redirect("index.php");
}

// The manager's own choices are respected: a switched-off account or one with email alerts off is not emailed.
if ((int)$p["disabled"] === 1 || (int)$p["email_notify"] !== 1) {
    flash_set($p["display_name"] . " has email alerts turned off (or the account is switched off), so nothing was sent. Tell them yourself.");
    redirect("index.php");
}

$base = rtrim((string)config("base_url", ""), "/");
$app = (string)config("app_name", "Collab");
$body = "Hi " . $p["display_name"] . ",\n\n"
    . $owner["display_name"] . " asked me to let you know about the storage for \"" . $p["title"] . "\".\n\n"
    . storage_alert_text($alert) . "\n\n"
    . "Nothing is deleted automatically. Download the versions you want to keep, then delete the old audio from the project page."
    . ($base !== "" ? "\n\n  " . $base . "/project.php?id=" . (int)$p["id"] : "") . "\n";
$result = send_email((string)$p["email"], $app . ": storage is filling up in \"" . $p["title"] . "\"", $body, $base !== "" ? $base . "/account.php" : "");

if ($result["ok"]) {
    db()->prepare("UPDATE projects SET storage_alert_at = ?, storage_alert_by = ? WHERE id = ?")
        ->execute([time(), (int)$owner["id"], (int)$p["id"]]);
    flash_set("Emailed " . $p["display_name"] . " about the storage in \"" . $p["title"] . "\".");
} else {
    error_log("musicUnion storage email to " . $p["email"] . " failed: " . $result["error"]);
    flash_set("The email could not be sent. The details are on the Email page.");
}

redirect("index.php");

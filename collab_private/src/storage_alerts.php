<?php declare(strict_types=1);
/**
 * FILE: src/storage_alerts.php  --  "RUNNING OUT OF SPACE" WARNINGS
 *
 * PURPOSE
 *   Decides when a project is using enough storage to deserve a warning, and words the warning.
 *   Three situations (the numbers are settings in config.php, with these defaults):
 *     "warn"   : a project WITH its own storage limit is at 75% or more of it   (storage_warn_percent)
 *     "urgent" : the same project is at 95% or more                              (storage_urgent_percent)
 *     "size"   : a project WITHOUT a limit has grown past 2000 MB                (project_warn_mb; 0 turns this off)
 *   Who sees what:
 *     - the project's manager (its creator): all three, as a banner on the project page and the start page;
 *     - the site's owners: only "urgent" and "size", on the start page, with a button to email the manager.
 *   Every warning suggests downloading and deleting old audio versions that aren't needed. The wording is
 *   honest about what the app really does at 100%: new uploads are blocked. Nothing is deleted automatically.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Loaded by app.php. Used by project.php and index.php (banners) and storage_notify.php (the email).
 *
 * WHAT IT CONNECTS TO
 *   project_storage_bytes(), project_limit_bytes() and storage_percent() in versions.php;
 *   config() for the three settings; the projects table (storage_alert_at / storage_alert_by, migration 14).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

/**
 * The warning level of ONE project, or null when there is nothing to warn about.
 * $project needs id and storage_limit_mb. $used_bytes can be passed in when the caller already has it.
 *
 * @param array<string, mixed> $project
 * @return array{level: string, used: int, limit: int, pct: int}|null level is "warn", "urgent" or "size"
 */
function storage_alert(array $project, ?int $used_bytes = null): ?array
{
    $used = $used_bytes ?? project_storage_bytes((int)$project["id"]);
    $limit = project_limit_bytes($project);

    // Settings, kept in sensible ranges so a typo in config.php can't switch the warnings off by accident.
    $warn = max(1, min(99, (int)config("storage_warn_percent", 75)));
    $urgent = max($warn, min(100, (int)config("storage_urgent_percent", 95)));

    if ($limit > 0) {
        $pct = storage_percent($used, $limit);

        if ($pct >= $urgent) {
            return ["level" => "urgent", "used" => $used, "limit" => $limit, "pct" => $pct];
        }

        if ($pct >= $warn) {
            return ["level" => "warn", "used" => $used, "limit" => $limit, "pct" => $pct];
        }

        return null;
    }

    // No limit of its own: warn once it is bigger than the size setting (0 = never).
    $size_mb = max(0, (int)config("project_warn_mb", 2000));

    if ($size_mb > 0 && $used >= $size_mb * 1048576) {
        return ["level" => "size", "used" => $used, "limit" => 0, "pct" => 0];
    }

    return null;
}

/**
 * The warning as plain text (the caller escapes it). $manager_name is only used for the owners' version
 * ("Ask Alice to ..."); pass "" for the manager's own banner.
 *
 * @param array{level: string, used: int, limit: int, pct: int} $alert
 */
function storage_alert_text(array $alert, string $manager_name = ""): string
{
    $used = format_bytes($alert["used"]);
    $advice = $manager_name === ""
        ? "Consider downloading and deleting audio versions you no longer need to free up space."
        : "Ask " . $manager_name . " to download and delete audio versions that are no longer needed to free up space.";

    if ($alert["level"] === "size") {
        return "This project has grown to " . $used . " and has no storage limit of its own. " . $advice;
    }

    $of = $used . " of " . format_bytes($alert["limit"]);

    if ($alert["pct"] >= 100) {
        return "This project is full (" . $of . "), so new uploads are blocked. " . $advice;
    }

    if ($alert["level"] === "urgent") {
        return "This project is at " . $alert["pct"] . "% of its storage limit (" . $of . "). Once it is full, new uploads will be blocked. " . $advice;
    }

    return "This project is using " . $alert["pct"] . "% of its storage (" . $of . "). " . $advice;
}

/**
 * Projects the person MANAGES (created) that have a warning, for the start page. Each row has id, title, alert.
 *
 * @return array<int, array{id: int, title: string, alert: array<string, mixed>}>
 */
function manager_storage_alerts(int $user_id): array
{
    $stmt = db()->prepare(
        "SELECT p.id, p.title, p.storage_limit_mb,
                COALESCE((SELECT SUM(v.size_bytes) FROM versions v WHERE v.project_id = p.id AND v.audio_removed_at IS NULL), 0) AS used
         FROM projects p WHERE p.created_by = ? ORDER BY p.title COLLATE NOCASE"
    );
    $stmt->execute([$user_id]);
    $out = [];

    foreach ($stmt->fetchAll() as $p) {
        $alert = storage_alert($p, (int)$p["used"]);

        if ($alert !== null) {
            $out[] = ["id" => (int)$p["id"], "title" => (string)$p["title"], "alert" => $alert];
        }
    }

    return $out;
}

/**
 * For the site's OWNERS: every project on the site at "urgent" or "size", except ones the owner manages
 * themselves (those already get the manager banner). Each row has the manager's name and when/by whom the
 * manager was last emailed about it.
 *
 * @return array<int, array<string, mixed>>
 */
function owner_storage_alerts(int $owner_id): array
{
    $rows = db()->query(
        "SELECT p.id, p.title, p.storage_limit_mb, p.created_by, p.storage_alert_at, u.display_name AS manager_name,
                COALESCE((SELECT SUM(v.size_bytes) FROM versions v WHERE v.project_id = p.id AND v.audio_removed_at IS NULL), 0) AS used
         FROM projects p JOIN users u ON u.id = p.created_by ORDER BY p.title COLLATE NOCASE"
    )->fetchAll();
    $out = [];

    foreach ($rows as $p) {
        if ((int)$p["created_by"] === $owner_id) {
            continue;
        }

        $alert = storage_alert($p, (int)$p["used"]);

        // Owners are only bothered by the serious cases ("warn" is for the manager alone).
        if ($alert !== null && $alert["level"] !== "warn") {
            $p["alert"] = $alert;
            $out[] = $p;
        }
    }

    return $out;
}

// ---------------------------------------------------------------------------------------------------------
// STEP 11d: "Ask the owners for more space". The manager presses a button on the project page; the site's owners
// see the request on the Storage page and the start page (and by email when email is set up). Owners change the
// limit themselves (project_limit.php). There is no queue or approval history.
// ---------------------------------------------------------------------------------------------------------

const STORAGE_REQUEST_MESSAGE_MAX = 200;
const STORAGE_REQUEST_OPEN_DAYS = 30;

/**
 * The project's open request for more space, or null. Open = made while the limit was what it is now, less than
 * 30 days ago. Changing the limit (up or down) closes it.
 *
 * @return array<string, mixed>|null
 */
function open_storage_request(int $project_id): ?array
{
    $stmt = db()->prepare(
        "SELECT r.*, u.display_name AS requester_name
         FROM storage_requests r
         JOIN projects p ON p.id = r.project_id
         JOIN users u ON u.id = r.requested_by
         WHERE r.project_id = ? AND r.limit_mb_at_request = COALESCE(p.storage_limit_mb, 0) AND r.created_at > ?
         ORDER BY r.id DESC LIMIT 1"
    );
    $stmt->execute([$project_id, time() - STORAGE_REQUEST_OPEN_DAYS * 86400]);
    $row = $stmt->fetch();

    return is_array($row) ? $row : null;
}

/** True when a request was already made for this project in the last 24 hours (one a day is plenty). */
function storage_request_recent(int $project_id): bool
{
    $stmt = db()->prepare("SELECT 1 FROM storage_requests WHERE project_id = ? AND created_at > ? LIMIT 1");
    $stmt->execute([$project_id, time() - 86400]);

    return $stmt->fetchColumn() !== false;
}

/** Save a request. $message is already cleaned and length-checked by the caller. */
function create_storage_request(int $project_id, int $user_id, string $message): void
{
    $stmt = db()->prepare(
        "INSERT INTO storage_requests (project_id, requested_by, limit_mb_at_request, message, created_at)
         VALUES (?, ?, COALESCE((SELECT storage_limit_mb FROM projects WHERE id = ?), 0), ?, ?)"
    );
    $stmt->execute([$project_id, $user_id, $project_id, $message, time()]);
}

/**
 * Every project with an open request, newest first, with what the owner needs to decide (used, limit, who asked).
 *
 * @return array<int, array<string, mixed>>
 */
function open_storage_requests(): array
{
    $rows = db()->query("SELECT DISTINCT project_id FROM storage_requests WHERE created_at > " . (time() - STORAGE_REQUEST_OPEN_DAYS * 86400))->fetchAll();
    $out = [];

    foreach ($rows as $r) {
        $req = open_storage_request((int)$r["project_id"]);

        if ($req === null) {
            continue;
        }

        $stmt = db()->prepare("SELECT title, storage_limit_mb FROM projects WHERE id = ?");
        $stmt->execute([(int)$r["project_id"]]);
        $p = $stmt->fetch();

        if (is_array($p)) {
            $req["title"] = (string)$p["title"];
            $req["storage_limit_mb"] = $p["storage_limit_mb"];
            $req["used"] = project_storage_bytes((int)$r["project_id"]);
            $out[] = $req;
        }
    }

    usort($out, static fn(array $a, array $b): int => (int)$b["created_at"] <=> (int)$a["created_at"]);

    return $out;
}

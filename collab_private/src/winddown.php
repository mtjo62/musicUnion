<?php declare(strict_types=1);
/**
 * FILE: src/winddown.php  --  INACTIVE PROJECTS, STAGE BY STAGE (nothing happens by itself)
 *
 * PURPOSE
 *   This app is for documenting how songs were made, not for storing abandoned projects. When a project has had no
 *   activity for a long time, the site's OWNERS can move it through four steps, each one a button press (there is no
 *   cron job and nothing is ever deleted automatically):
 *     1. "inactive"  : no activity for inactive_notice_days (default 60). The owner may email the members a notice.
 *     2. "notice"    : notice sent. After inactive_lock_days (30) more days with no activity the owner may lock the project
 *                      (uploads and lyrics) and email the members.
 *     3. "locked"    : locked. From now on EVERY member can download the whole project as a zip. After inactive_final_days (30)
 *                      the owner may send a final warning.
 *     4. "final"     : final warning sent. After inactive_delete_days (30) the owner may delete the project (the existing
 *                      delete page, which asks them to type the title).
 *   "Activity" means what touch_activity() records: new versions, lyrics revisions, approvals, tasks, members added, locks
 *   and unlocks done by people. Logging in and looking do not count. Any activity after a stage was recorded ends the
 *   wind-down (the project is simply active again). Paused projects are exempt. inactive_notice_days = 0 switches the whole
 *   feature off. The lock made by this feature does NOT count as activity (otherwise locking would restart the clock).
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Loaded by app.php. Used by index.php (the owner's banners), project.php (the notice every member sees), winddown.php
 *   (the owner's buttons), project_archive.php (member downloads while locked) and history.php/archive.php (the records).
 *
 * WHAT IT CONNECTS TO
 *   projects.last_activity_at / status, project_locks (approvals.php), mail.php (send_email), config() settings, and the
 *   winddown_events table (migration 16).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

const WINDDOWN_STAGES = ["notice", "locked", "final"];

/**
 * The four timing settings, in days (config.php). inactive_notice_days = 0 means the feature is off.
 *
 * @return array{notice: int, lock: int, final: int, delete: int}
 */
function winddown_settings(): array
{
    $clamp = static fn(string $key, int $default): int => max(1, min(3650, (int)config($key, $default)));

    return [
        "notice" => max(0, min(3650, (int)config("inactive_notice_days", 60))),
        "lock" => $clamp("inactive_lock_days", 30),
        "final" => $clamp("inactive_final_days", 30),
        "delete" => $clamp("inactive_delete_days", 30),
    ];
}

/**
 * The newest VALID row of each stage for a project: only rows made after the project's last activity count.
 *
 * @return array<string, array<string, mixed>> keyed by stage
 */
function winddown_events(int $project_id, int $last_activity_at): array
{
    $stmt = db()->prepare(
        "SELECT e.*, u.display_name AS by_name FROM winddown_events e JOIN users u ON u.id = e.created_by
         WHERE e.project_id = ? AND e.created_at >= ? ORDER BY e.id"
    );
    $stmt->execute([$project_id, $last_activity_at]);
    $out = [];

    foreach ($stmt->fetchAll() as $row) {
        $out[(string)$row["stage"]] = $row;   // later rows replace earlier ones
    }

    return $out;
}

/**
 * Where a project is in the wind-down. $project needs id, status and last_activity_at.
 * state: off | active | inactive | notice | locked | final.
 * next: the button the owner may press next (notice, lock, final, delete) or null. available_at: when that button
 * becomes available; due: true when it is available right now.
 *
 * @param array<string, mixed> $project
 * @return array{state: string, inactive_days: int, next: ?string, available_at: ?int, due: bool, last_activity_at: int, events: array<string, array<string, mixed>>}
 */
function winddown_status(array $project, ?int $now = null): array
{
    $now = $now ?? time();
    $set = winddown_settings();
    $last = (int)$project["last_activity_at"];
    $base = ["state" => "off", "inactive_days" => max(0, intdiv($now - $last, 86400)), "next" => null, "available_at" => null,
             "due" => false, "last_activity_at" => $last, "events" => []];

    // Feature off, or the project is paused: nothing to do.
    if ($set["notice"] === 0 || (string)$project["status"] === "paused") {
        return $base;
    }

    $events = winddown_events((int)$project["id"], $last);
    $base["events"] = $events;

    // The furthest stage that is on record decides where we are; each next step has its own waiting time.
    if (isset($events["final"])) {
        $base["state"] = "final";
        $base["next"] = "delete";
        $base["available_at"] = (int)$events["final"]["created_at"] + $set["delete"] * 86400;
    } elseif (isset($events["locked"])) {
        $base["state"] = "locked";
        $base["next"] = "final";
        $base["available_at"] = (int)$events["locked"]["created_at"] + $set["final"] * 86400;
    } elseif (isset($events["notice"])) {
        $base["state"] = "notice";
        $base["next"] = "lock";
        $base["available_at"] = (int)$events["notice"]["created_at"] + $set["lock"] * 86400;
    } else {
        $base["state"] = $base["inactive_days"] >= $set["notice"] ? "inactive" : "active";
        $base["next"] = $base["state"] === "inactive" ? "notice" : null;
        $base["available_at"] = $last + $set["notice"] * 86400;
    }

    $base["due"] = $base["next"] !== null && $now >= (int)$base["available_at"];

    return $base;
}

/**
 * Every stage row of a project (valid or not), oldest first, with the owner's name. For the History page and the archive.
 *
 * @return array<int, array<string, mixed>>
 */
function winddown_records(int $project_id): array
{
    $stmt = db()->prepare(
        "SELECT e.*, u.display_name AS by_name FROM winddown_events e JOIN users u ON u.id = e.created_by WHERE e.project_id = ? ORDER BY e.id"
    );
    $stmt->execute([$project_id]);

    return $stmt->fetchAll();
}

/** Add one stage row (append-only). Returns nothing; $emailed is how many members were emailed. */
function winddown_record(int $project_id, string $stage, int $actor_id, int $emailed): void
{
    $stmt = db()->prepare("INSERT INTO winddown_events (project_id, stage, created_by, emailed, created_at) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$project_id, $stage, $actor_id, $emailed, time()]);
}

/**
 * Lock uploads and lyrics for an inactive project. Unlike set_project_lock() this does NOT touch the project's activity
 * time, so locking does not restart the inactivity clock. Areas that are already locked are left alone.
 */
function winddown_lock(int $project_id, int $actor_id, string $note): void
{
    foreach (array_keys(lock_areas()) as $area) {
        if (!area_is_locked($project_id, (string)$area)) {
            $stmt = db()->prepare(
                "INSERT INTO project_locks (project_id, area, action, note, created_by, created_at) VALUES (?, ?, 'lock', ?, ?, ?)"
            );
            $stmt->execute([$project_id, (string)$area, $note, $actor_id, time()]);
        }
    }
}

/**
 * The people to email about a project: members whose accounts are on and who have email alerts on.
 *
 * @return array<int, array<string, mixed>>
 */
function winddown_recipients(int $project_id): array
{
    $stmt = db()->prepare(
        "SELECT u.display_name, u.email FROM project_members m JOIN users u ON u.id = m.user_id
         WHERE m.project_id = ? AND u.disabled = 0 AND u.email_notify = 1 ORDER BY u.display_name COLLATE NOCASE"
    );
    $stmt->execute([$project_id]);

    return $stmt->fetchAll();
}

/**
 * The plain-text wording for one stage's email and the matching in-app notice. $status is the status AFTER the stage was recorded.
 * Dates use the site's timezone. Words are careful: "may be deleted", because only an owner pressing a button can delete.
 *
 * @param array<string, mixed> $project
 * @param array<string, mixed> $status
 */
function winddown_message(array $project, string $stage, array $status): string
{
    $set = winddown_settings();
    $title = (string)$project["title"];
    $last = date("Y-m-d", (int)$status["last_activity_at"]);
    $days = (int)$status["inactive_days"];

    if ($stage === "notice") {
        $when = date("Y-m-d", time() + $set["lock"] * 86400);

        return "\"" . $title . "\" has had no activity since " . $last . " (" . $days . " days). This site is for documenting how songs were made, "
            . "not for keeping projects nobody is working on. If the project is still in use, add a version, a lyrics revision, an approval or a task, "
            . "and nothing more will happen. If there is still no activity by about " . $when . ", the site owners may lock the project.";
    }

    if ($stage === "locked") {
        $when = date("Y-m-d", time() + ($set["final"] + $set["delete"]) * 86400);

        return "\"" . $title . "\" has been locked because it has had no activity since " . $last . ". Nothing has been deleted. "
            . "Every member can now download a copy of everything (audio, lyrics, history) from the project page. "
            . "A final notice will follow, and the project may be deleted after about " . $when . ". "
            . "To keep it, the project manager can unlock it from the project page and add something.";
    }

    $when = date("Y-m-d", time() + $set["delete"] * 86400);

    return "Final notice: \"" . $title . "\" may be deleted after about " . $when . ". It has had no activity since " . $last . ". "
        . "Download your copy from the project page before then. If the project is still wanted, unlock it and add something, and it will stay.";
}

/**
 * Do one stage for a project: (for 'locked') lock it, then email the members and record it. Returns a short message
 * for the owner. The caller has already checked that this stage is the next one and that it is due.
 *
 * @param array<string, mixed> $project needs id, title, last_activity_at, status
 */
function winddown_run(array $project, string $stage, array $owner): string
{
    $pid = (int)$project["id"];
    $status = winddown_status($project);
    $text = winddown_message($project, $stage, $status);

    if ($stage === "locked") {
        winddown_lock($pid, (int)$owner["id"], "Locked after " . (int)$status["inactive_days"] . " days without activity");
    }

    $sent = 0;
    $skipped = false;

    if (email_enabled()) {
        $base = rtrim((string)config("base_url", ""), "/");
        $app = (string)config("app_name", "Collab");
        $subject = $stage === "final"
            ? $app . ": final notice about \"" . $project["title"] . "\""
            : $app . ": \"" . $project["title"] . "\" has been inactive" . ($stage === "locked" ? " and is now locked" : "");

        foreach (winddown_recipients($pid) as $r) {
            $body = "Hi " . $r["display_name"] . ",\n\n" . $text
                . ($base !== "" ? "\n\n  " . $base . "/project.php?id=" . $pid : "") . "\n";
            $result = send_email((string)$r["email"], $subject, $body, $base !== "" ? $base . "/account.php" : "");

            if ($result["ok"]) {
                $sent++;
            } else {
                error_log("musicUnion wind-down email to " . $r["email"] . " failed: " . $result["error"]);
            }
        }
    } else {
        $skipped = true;
    }

    winddown_record($pid, $stage, (int)$owner["id"], $sent);

    $what = $stage === "notice" ? "Notice recorded" : ($stage === "locked" ? "Project locked" : "Final notice recorded");

    return $what . ($sent > 0 ? " and emailed to " . $sent . " member" . ($sent === 1 ? "" : "s") . "."
        : ($skipped ? ". Email isn't set up, so nobody was emailed: tell the members yourself (they also see a notice on the project page)."
                    : ". Nobody was emailed (no member has email alerts on, or sending failed; see the Email page). Members see a notice on the project page."));
}

/**
 * For the site's owners: every project where a stage button can be pressed right now (and projects ready to delete).
 *
 * @return array<int, array<string, mixed>> each: id, title, creator_name, status
 */
function owner_winddown_items(): array
{
    $rows = db()->query(
        "SELECT p.id, p.title, p.status, p.last_activity_at, u.display_name AS creator_name
         FROM projects p JOIN users u ON u.id = p.created_by ORDER BY p.last_activity_at, p.title COLLATE NOCASE"
    )->fetchAll();
    $out = [];

    foreach ($rows as $p) {
        $status = winddown_status($p);

        if ($status["due"]) {
            $p["status_info"] = $status;
            $out[] = $p;
        }
    }

    return $out;
}

/** True when every member may download this project's archive (locked or final stage). */
function winddown_member_download_ok(array $project): bool
{
    return in_array(winddown_status($project)["state"], ["locked", "final"], true);
}

/**
 * The line every member sees on the project page for the notice, locked and final stages ("" when there is nothing to say).
 *
 * @param array<string, mixed> $project
 */
function winddown_member_notice(array $project): string
{
    $status = winddown_status($project);
    $set = winddown_settings();

    if (!in_array($status["state"], ["notice", "locked", "final"], true)) {
        return "";
    }

    $at = (int)$status["events"][$status["state"] === "notice" ? "notice" : ($status["state"] === "locked" ? "locked" : "final")]["created_at"];

    if ($status["state"] === "notice") {
        return "Inactivity notice (" . date("Y-m-d", $at) . "): this project has had no activity since " . date("Y-m-d", (int)$status["last_activity_at"])
            . ". If it is still in use, add a version, a lyrics revision, an approval or a task. Otherwise the site owners may lock it after about "
            . date("Y-m-d", $at + $set["lock"] * 86400) . ".";
    }

    if ($status["state"] === "locked") {
        return "This project was locked on " . date("Y-m-d", $at) . " because it has had no activity. Nothing has been deleted. Everyone in the project can download a copy of it below. "
            . "It may be deleted after about " . date("Y-m-d", $at + ($set["final"] + $set["delete"]) * 86400) . ". The project manager can unlock it to keep it.";
    }

    return "Final notice (" . date("Y-m-d", $at) . "): this project may be deleted after about " . date("Y-m-d", $at + $set["delete"] * 86400)
        . ". Download your copy below. The project manager can unlock it and add something to keep it.";
}

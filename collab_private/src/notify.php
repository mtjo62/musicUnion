<?php declare(strict_types=1);
/**
 * FILE: src/notify.php  --  THE EMAIL DIGEST ENGINE
 *
 * PURPOSE
 *   Works out who should be told what, and emails each person ONE message listing
 *   what others did in their projects since they last looked. Nothing extra is
 *   stored about the news itself; it is derived from the same records as the History
 *   page. The only thing remembered is project_members.last_notified_at.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Two ways:
 *    1. cron:  notify_cron.php (command line) -> notify_run()
 *    2. (removed in step 13c) the owner's "Check for news and email people now" button on email.php
 *
 * WHAT IT CONNECTS TO
 *   email_enabled() and send_email() in mail.php; project_history() and
 *   events_since() in history.php; the users, projects and project_members tables.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

/**
 * Email digests. Run by cron (collab_private/notify_cron.php) or by the owner's button.
 * One email per person per run, listing what others did in their projects since they last
 * looked at the project or were last emailed about it. Same records as the history page,
 * nothing extra is stored except when each person was last emailed.
 */

/**
 * @return array{sent: int, failed: int, lines: array<int, string>, no_recipients: bool}
 *         no_recipients is true when nobody (other than $skip_user) is set up to receive email at all
 *         (everyone else has alerts off or is switched off), so callers can say WHY nothing was sent.
 */
// notify_run($min_age_seconds): do one full pass. $min_age_seconds is how old the newest
// news item must be before we mail (a "let the burst settle" delay; the owner's button passes 0).
// Returns how many were sent/failed plus human-readable lines for the page or cron log.
// Optional $only_project: look at that one project only (the project page's "Email them now" button).
// A person pressing that button on purpose is not held back by the pause or by the waiting time.
// Optional $skip_user: never email this person (the one who pressed the button).
function notify_run(int $min_age_seconds, ?int $only_project = null, ?int $skip_user = null): array
{
    $out = ["sent" => 0, "failed" => 0, "lines" => [], "no_recipients" => false];

    // If SMTP isn't configured there is nothing to do.
    if (!email_enabled()) {
        $out["lines"][] = "Email is not set up, so nothing was sent.";

        return $out;
    }

    // Lock file: only one pass may run at a time (two cron runs or a cron run plus a button
    // click would otherwise send duplicate emails). LOCK_NB = don't wait; just give up.
    $lock = @fopen((string)config("data_dir") . "/notify.lock", "c");

    if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
        $out["lines"][] = "Another check is already running.";

        return $out;
    }

    $now = time();
    $pdo = db();

    // Step 1: list every (person, project) pairing that could receive mail: the person's
    // account is enabled and opted in, and the project is active.
    // Only active projects: while a project is paused its news waits, and is sent after it resumes
    $stmt = $pdo->prepare(
        "SELECT m.project_id, m.user_id, m.last_viewed_at, m.last_notified_at, m.added_at,
                u.email, u.display_name
         FROM project_members m
         JOIN users u ON u.id = m.user_id
         JOIN projects p ON p.id = m.project_id
         WHERE u.disabled = 0 AND u.email_notify = 1 AND "
        . ($only_project !== null ? "p.id = ?" : "p.status = 'active'") . "
         ORDER BY m.user_id, p.title COLLATE NOCASE"
    );
    $stmt->execute($only_project !== null ? [$only_project] : []);
    $rows = $stmt->fetchAll();

    $projects = [];
    $events = [];
    $plan = [];
    // How many people could receive email at all (enabled, opted in, not the person who pressed the button).
    // If this stays 0, "Nothing to send" really means "nobody has email alerts on", and we say so.
    $eligible = 0;

    // Step 2: for each pairing, find the news for that person in that project.
    foreach ($rows as $r) {
        // The person who pressed the button already knows about the news.
        if ($skip_user !== null && (int)$r["user_id"] === $skip_user) {
            continue;
        }

        $eligible++;
        $pid = (int)$r["project_id"];

        // Each project's history is built once and reused for every member (the $events cache).
        if (!isset($projects[$pid])) {
            $stmt = $pdo->prepare(
                "SELECT p.*, u.display_name AS creator_name FROM projects p JOIN users u ON u.id = p.created_by WHERE p.id = ?"
            );
            $stmt->execute([$pid]);
            $projects[$pid] = $stmt->fetch();
            $events[$pid] = project_history($projects[$pid]);
        }

        // 'Since' = the latest of: when they last opened the project, when we last emailed them
        // about it, or when they joined. Anything newer than that, by someone else, is news.
        $since = max((int)$r["last_viewed_at"], (int)$r["last_notified_at"], (int)$r["added_at"]);
        $news = events_since($events[$pid], $since, (int)$r["user_id"]);

        // No news for this pairing: move on.
        if ($news === []) {
            continue;
        }

        // Newest item is still too fresh: skip for now; a later run will pick it up.
        // Let a burst of uploads settle: wait until the newest item is a few minutes old
        if ($min_age_seconds > 0 && max(array_column($news, "time")) > $now - $min_age_seconds) {
            continue;
        }

        // Add to the plan, grouped by person so each person gets just one email.
        $plan[(int)$r["user_id"]]["who"] = $r;
        $plan[(int)$r["user_id"]]["projects"][$pid] = $news;
    }

    // Step 3: write and send one email per person.
    $base = rtrim((string)config("base_url", ""), "/");
    $app = (string)config("app_name", "Collab");

    foreach ($plan as $uid => $item) {
        $who = $item["who"];
        $total = 0;
        // Compose the plain-text body: greeting, then each project (title + link) and its items.
        $text = "Hi " . $who["display_name"] . ",\n\nSince you last looked:\n";

        foreach ($item["projects"] as $pid => $news) {
            $total += count($news);
            $text .= "\n" . $projects[$pid]["title"] . ($base !== "" ? "\n  " . $base . "/project.php?id=" . $pid : "") . "\n";

            // At most the 20 newest items per project are listed, with a note about the rest.
            foreach (array_slice($news, -20) as $e) {
                $text .= "  - " . event_summary($e) . " (" . date("Y-m-d H:i", $e["time"]) . ")\n";
            }

            if (count($news) > 20) {
                $text .= "  ...and " . (count($news) - 20) . " earlier ones (see the project history)\n";
            }
        }

        // Footer explains why they got it and how to turn it off. Then the subject line.
        $text .= "\nYou get this because email notifications are on for your account."
            . ($base !== "" ? " You can turn them off here: " . $base . "/account.php" : " You can turn them off on the Account page.") . "\n";
        $n = count($item["projects"]);
        $subject = $app . ": " . $total . " new " . ($total === 1 ? "thing" : "things") . " in " . $n . ($n === 1 ? " project" : " projects");

        // Hand it to the SMTP sender (mail.php). The 4th argument becomes the List-Unsubscribe link.
        $result = send_email((string)$who["email"], $subject, $text, $base !== "" ? $base . "/account.php" : "");

        // Sent OK: stamp last_notified_at on exactly those projects so the same news is never
        // sent twice. Table/column names here are fixed text; the numbers come from intval().
        if ($result["ok"]) {
            $in = implode(",", array_map("intval", array_keys($item["projects"])));
            $pdo->prepare("UPDATE project_members SET last_notified_at = ? WHERE user_id = ? AND project_id IN (" . $in . ")")
                ->execute([$now, $uid]);
            $out["sent"]++;
            $out["lines"][] = "Emailed " . $who["email"] . " (" . $total . " item" . ($total === 1 ? "" : "s") . ").";
        // Sending failed: don't stamp anything, so the next run retries; log the reason.
        } else {
            // Nothing is marked as sent, so the next run tries again
            $out["failed"]++;
            $out["lines"][] = "Could not email " . $who["email"] . ": " . $result["error"];
            error_log("musicUnion email to " . $who["email"] . " failed: " . $result["error"]);
        }
    }

    // Nobody had news. Say WHY, because "Nothing to send" alone is easy to misread: the usual cause is that
    // the other member(s) have email alerts switched off on their Account page, so they are never counted.
    if ($plan === []) {
        $out["lines"][] = "Nothing to send.";
        $out["no_recipients"] = $eligible === 0;

        // Who is being left out, by name: people with email alerts turned off or a switched-off account, in the
        // projects this run looked at. They are never counted as having news, which is the usual real-world reason
        // for "Nothing to send" (the other member's alerts are off).
        $stmt = $pdo->prepare(
            "SELECT DISTINCT u.display_name
             FROM project_members m
             JOIN users u ON u.id = m.user_id
             JOIN projects p ON p.id = m.project_id
             WHERE (u.disabled = 1 OR u.email_notify = 0) AND "
            . ($only_project !== null ? "p.id = ?" : "p.status = 'active'") . "
             ORDER BY u.display_name COLLATE NOCASE"
        );
        $stmt->execute($only_project !== null ? [$only_project] : []);
        $names = array_map("strval", $stmt->fetchAll(PDO::FETCH_COLUMN));
        $left_out = $names !== [] ? " Not counted because their email alerts are off (or the account is switched off): "
            . implode(", ", $names) . ". Each person can turn alerts on under Account." : "";

        if ($eligible === 0) {
            $out["lines"][] = "Nobody is set up to receive email here." . $left_out;
        } else {
            $out["lines"][] = "Everyone who has email alerts on has already seen the latest changes or been emailed about them." . $left_out;
        }

        // Paused projects are skipped by the full check (they wait until they resume).
        if ($only_project === null) {
            $paused = (int)$pdo->query("SELECT COUNT(*) FROM projects WHERE status = 'paused'")->fetchColumn();

            if ($paused > 0) {
                $out["lines"][] = $paused . " paused project" . ($paused === 1 ? " is" : "s are") . " skipped until resumed.";
            }
        }
    }

    // Release the lock.
    flock($lock, LOCK_UN);
    fclose($lock);

    return $out;
}

/**
 * Who would get an email if the "Email them now" button were pressed for this project:
 * people (other than $skip_user) who are enabled, opted in, and have news they have not
 * seen and have not been emailed about. Used to decide whether to show the button.
 * Step 11b: only new versions, lyric revisions and tasks count here ($alert_kinds); the email itself still carries everything.
 *
 * @param array<string, mixed> $project a row from find_project_for_user()
 * @return array<int, array{name: string, count: int}>
 */
function pending_notifications(array $project, int $skip_user, array $alert_kinds = ["version", "lyrics", "task"]): array
{
    $stmt = db()->prepare(
        "SELECT m.user_id, m.last_viewed_at, m.last_notified_at, m.added_at, u.display_name
         FROM project_members m JOIN users u ON u.id = m.user_id
         WHERE m.project_id = ? AND m.user_id <> ? AND u.disabled = 0 AND u.email_notify = 1
         ORDER BY u.display_name COLLATE NOCASE"
    );
    $stmt->execute([(int)$project["id"], $skip_user]);
    $rows = $stmt->fetchAll();

    if ($rows === []) {
        return [];
    }

    // STEP 11b: only some kinds of change raise the "not told yet" banner and badge: new versions, new lyric
    // revisions and newly given tasks ($alert_kinds). Approvals, locks, task-done and edits still go out in the
    // email and show in "Since your last visit"; they just don't nag anyone to press the button.
    $events = array_values(array_filter(project_history($project), static fn(array $e): bool => in_array($e["kind"], $alert_kinds, true)));
    $out = [];

    foreach ($rows as $r) {
        $since = max((int)$r["last_viewed_at"], (int)$r["last_notified_at"], (int)$r["added_at"]);
        $news = events_since($events, $since, (int)$r["user_id"]);

        if ($news !== []) {
            $out[] = ["name" => (string)$r["display_name"], "count" => count($news)];
        }
    }

    return $out;
}

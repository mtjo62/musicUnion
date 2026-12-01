<?php declare(strict_types=1);
/**
 * FILE: index.php  --  THE START PAGE (YOUR PROJECT LIST)
 *
 * PURPOSE
 *   After login, shows every project you belong to, with "New" / "3 new" badges,
 *   a "Paused" badge, member count, creator and last activity.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Visit /collab/ or /collab/index.php, or be redirected here after login.
 *   _boot.php -> app.php loads all functions, then this page runs top to bottom.
 *
 * WHAT IT CONNECTS TO
 *   require_login() (auth.php), user_projects() (projects.php), flash_take()
 *   (helpers.php), page_start()/page_end() (layout.php). Links go to project_new.php
 *   and project.php?id=N.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

// Load the app (this defines every function used below).
require __DIR__ . "/_boot.php";

// Visitors who are not logged in are sent to login.php here, and the script stops.
$user = require_login();
$uid = (int)$user["id"];
// The list of this person's projects (with the new-item counts).
$projects = user_projects($uid);
// Take (and clear) any one-time message, such as 'Project deleted.'.
$flash = flash_take();

// Print the top of the page: <head>, header bar and navigation.
page_start("Projects", $user);
// STEP 11: storage warnings first. A project's manager sees warnings for projects they created; an owner of the
// site also sees the serious ones (at/over 95%, or very big with no limit) for everybody else's projects (see src/storage_alerts.php).
foreach (manager_storage_alerts($uid) as $row) {
    storage_alert_box("Storage is filling up in " . $row["title"] . ".", storage_alert_text($row["alert"]), "<a href=\"project.php?id=" . (int)$row["id"] . "\">Open the project</a>");
}

if ($user["role"] === "owner") {
    // STEP 13: audio files that are missing from the server (nobody removed them in the app)
    $missing_audio = missing_audio_versions();

    if ($missing_audio !== []) {
        storage_alert_box(
            count($missing_audio) === 1 ? "An audio file is missing from the server." : count($missing_audio) . " audio files are missing from the server.",
            "Nobody removed them in the app. See which ones, and who can put the originals back, on the Files page.",
            "<a href=\"files_check.php\">Open Files</a>"
        );
    }

    // STEP 11d: managers asking for more space
    $space_requests = open_storage_requests();

    if ($space_requests !== []) {
        storage_alert_box(
            count($space_requests) === 1 ? "A project manager is asking for more space." : count($space_requests) . " project managers are asking for more space.",
            "See who asked, and change the limit, on the Storage page.",
            "<a href=\"storage.php#requests\">Open Storage</a>"
        );
    }

    // STEP 12: inactive projects that are ready for their next step. One banner each, with a button (or, at the end, a link to the delete page).
    foreach (owner_winddown_items() as $row) {
        $info = $row["status_info"];
        $quiet = (int)$info["inactive_days"] . " days without activity. ";
        $texts = [
            "notice" => ["Inactive: \"" . $row["title"] . "\".", $quiet . "You can send the members an inactivity notice.", "Send notice"],
            "lock" => ["Still inactive: \"" . $row["title"] . "\".", $quiet . "The notice has been sent. You can now lock it (members can then download everything).", "Lock and email members"],
            "final" => ["Locked and inactive: \"" . $row["title"] . "\".", $quiet . "You can send the final notice.", "Send final notice"],
        ];

        if ($info["next"] === "delete") {
            storage_alert_box("Ready to delete: \"" . $row["title"] . "\".", $quiet . "The final notice was sent. Nothing is deleted until you do it yourself.",
                "<a href=\"project_delete.php?id=" . (int)$row["id"] . "\">Open the delete page</a>");
            continue;
        }

        [$t, $x, $label] = $texts[(string)$info["next"]];
        $dis = email_enabled() ? "" : " (email isn't set up: nobody will be emailed)";
        storage_alert_box($t, $x . $dis, "<form method=\"post\" action=\"winddown.php\" class=\"inline\">" . csrf_field()
            . "<input type=\"hidden\" name=\"id\" value=\"" . (int)$row["id"] . "\"><input type=\"hidden\" name=\"stage\" value=\"" . h((string)$info["next"]) . "\">"
            . "<button type=\"submit\">" . h($label) . "</button></form>");
    }

    foreach (owner_storage_alerts($uid) as $row) {
        $emailed = $row["storage_alert_at"] !== null ? " Manager emailed " . date("Y-m-d H:i", (int)$row["storage_alert_at"]) . "." : "";
        $button = email_enabled()
            ? "<form method=\"post\" action=\"storage_notify.php\" class=\"inline\">" . csrf_field() . "<input type=\"hidden\" name=\"id\" value=\"" . (int)$row["id"] . "\">"
                . "<button type=\"submit\">" . ($row["storage_alert_at"] !== null ? "Email " . h((string)$row["manager_name"]) . " again" : "Email " . h((string)$row["manager_name"])) . "</button></form>"
            : "";
        storage_alert_box(
            "Storage: \"" . $row["title"] . "\" (managed by " . $row["manager_name"] . ").",
            str_replace("This project", "It", storage_alert_text($row["alert"], (string)$row["manager_name"])) . $emailed,
            $button
        );
    }
}

// Show the one-time message, escaped with h().
if ($flash !== "") {
    echo "<p class=\"notice\">" . h($flash) . "</p>\n";
}
?>
<?php /*
   STEP 10: your open tasks across all projects (assigned to you by anyone, or by yourself), soonest due first.
*/ ?>
<?php $open_tasks = my_open_tasks((int)$user["id"]); $today = date("Y-m-d"); ?>
<?php if ($open_tasks !== []) : ?>
<div class="notice tasks">
    <strong>Your open tasks</strong>
    <ul>
        <?php foreach ($open_tasks as $t) : ?>
        <li><?= h((string)$t["title"]) ?>
            <span class="hint">in <a href="project.php?id=<?= (int)$t["project_id"] ?>#tasks"><?= h((string)$t["project_title"]) ?></a>,
                from <?= (int)$t["created_by"] === (int)$user["id"] ? "you" : h((string)$t["creator_name"]) ?></span>
            <?php if ($t["due_date"] !== null) : ?><span class="badge<?= (string)$t["due_date"] < $today ? " overdue" : " muted" ?>"><?= (string)$t["due_date"] < $today ? "Overdue " : "Due " ?><?= h((string)$t["due_date"]) ?></span><?php endif; ?>
            <?= task_button((int)$t["project_id"], (int)$t["id"], "done", "Done", "index") ?>
        </li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>
<?php /*
   'New project' button -> project_new.php.
*/ ?>
<p><a class="button" href="project_new.php">New project</a></p>

<?php /*
   No projects: friendly hint. Otherwise: the list.
*/ ?>
<?php if ($projects === []) : ?>
<p class="hint">No projects yet. Create one to start sharing versions and lyrics.</p>
<?php else : ?>
<ul class="projects">
    <?php foreach ($projects as $p) : ?>
    <?php /*
       One list item per project.
    */ ?>
    <li>
        <a href="project.php?id=<?= (int)$p["id"] ?>"><?= h((string)$p["title"]) ?></a>
        <?php /*
           Badges. last_viewed_at = 0 means you have never opened it: 'New'. Otherwise show how many things others added since your last visit.
        */ ?>
        <?php if ((int)$p["last_viewed_at"] === 0) : ?><span class="badge">New</span>
        <?php elseif ((int)$p["new_count"] > 0) : ?><span class="badge"><?= (int)$p["new_count"] ?> new</span><?php endif; ?>
        <?php if ($p["status"] === "paused") : ?><span class="badge muted">Paused</span><?php endif; ?>
        <?php /*
           STEP 11b: a small "Not emailed yet" badge replaces the old full-width banner. It shows when email is set up and someone
           in this project hasn't seen (or been emailed about) a new version, lyric revision or task. The button is on the project page.
        */ ?>
        <?php if (email_enabled()) : $full = find_project_for_user((int)$p["id"], $uid); ?>
        <?php if ($full !== null && pending_notifications($full, $uid) !== []) : ?><span class="badge muted" title="Someone in this project hasn't seen the latest changes and hasn't been emailed about them. Open the project to send an update.">Not emailed yet</span><?php endif; ?>
        <?php endif; ?>
        <div class="hint">
            <?= (int)$p["member_count"] ?> member<?= (int)$p["member_count"] === 1 ? "" : "s" ?>
            &middot; started by <?= h((string)$p["creator_name"]) ?>
            &middot; last activity <?= h(date("Y-m-d H:i", (int)$p["last_activity_at"])) ?>
        </div>
    </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>
<?php /*
   STEP 19: a quiet pointer to the how-to page (plain text, no layout change).
*/ ?>
<p class="hint">New here? <a href="howto.php">How to use musicUnion</a></p>
<?php
// Print the bottom of the page.
page_end();

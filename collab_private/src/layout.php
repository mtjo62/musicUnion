<?php declare(strict_types=1);
/**
 * FILE: src/layout.php  --  THE SHARED PAGE FRAME (header, navigation, footer)
 *
 * PURPOSE
 *   Prints the HTML that wraps every page, so each page file only has to print its
 *   own content: page_start() opens the page and prints the title and navigation;
 *   page_end() closes it; show_error() prints a red message box.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Loaded by app.php. Every page in public_html/collab calls page_start(...)
 *   before its content and page_end() after it.
 *
 * WHAT IT CONNECTS TO
 *   config() (app name), h() (escaping), csrf_field() (the Log out button is a
 *   small POST form), style.css (linked in the <head>).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

/**
 * @param array<string, mixed>|null $user
 */
/**
 * STEP 11i: the "Logged in as NAME" line and the owner's Admin drop-down, as one block of HTML. Used in the header (every page)
 * and, on the project page it is printed at the top of the side column instead (page_start() then leaves it out of the header).
 * $class adds an optional CSS class.
 *
 * @param array<string, mixed> $user
 */
function subnav_html(array $user, string $class = ""): string
{
    $out = "<div class=\"subnav" . ($class !== "" ? " " . $class : "") . "\"><span class=\"whoami\">Logged in as " . h((string)$user["display_name"]) . "</span>";

    // These links are only for the owner account (admin pages). Members see no menu at all.
    if ($user["role"] === "owner") {
        $out .= "<details class=\"menu\"><summary>Admin settings</summary>"
            . "<div class=\"menu-list\"><a href=\"people.php\">People</a><a href=\"invites.php\">Invites</a><a href=\"storage.php\">Storage</a><a href=\"files_check.php\">Files</a><a href=\"email.php\">Email</a></div></details>";
    }

    return $out . "</div>";
}

/**
 * @param array<string, mixed>|null $user
 */
function page_start(string $title, ?array $user = null): void
{
    // App name from config.php; escaped with h() because it is printed into HTML.
    $app = h((string)config("app_name", "Collab"));

    // <head>: noindex asks search engines to ignore the site; the viewport tag makes
    // it usable on phones; style.css is the only stylesheet (the strict CSP forbids inline styles).
    echo "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n<meta charset=\"utf-8\">\n";
    echo "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n";
    echo "<meta name=\"robots\" content=\"noindex, nofollow\">\n";
    echo "<title>" . h($title) . " - " . $app . "</title>\n";
    echo "<link rel=\"stylesheet\" href=\"style.css\">\n</head>\n<body>\n";
    // STEP 13f: header, main and footer sit in a 3-row grid (see .module-3-row-layout in style.css): the header and footer take only the
    // room their content needs and main gets the rest, so the footer rests at the bottom of the screen even on a short page.
    echo "<div class=\"module-3-row-layout\">\n";
    echo "<header class=\"top\"><a class=\"brand\" href=\"index.php\">" . $app . "</a>";

    // Show the navigation only to logged-in people ($user is null on the login page).
    if ($user !== null) {
        // STEP 11e/11g: the navigation holds only what people use all the time (Projects, Account, Log out). The owner's
        // admin pages live in an "Admin" drop-down (a native <details>: no JavaScript, keyboard friendly, opens in place
        // and pushes the page down instead of floating over it). The "Logged in as NAME" line shares the row under the navigation.
        echo "<div class=\"top-right\"><nav aria-label=\"Main\"><a href=\"index.php\">Projects</a>";
        echo "<a href=\"account.php\">Account</a>";
        // Logging out is a POST form with a CSRF token rather than a plain link, so another
        // site cannot log someone out just by embedding a link.
        echo "<form method=\"post\" action=\"logout.php\" class=\"inline\">" . csrf_field()
            . "<button type=\"submit\">Log out</button></form></nav>";
        // The subnav (who is logged in, Admin menu) lives in the header on every page.
        echo subnav_html($user) . "</div>";
    }

    echo "</header>\n<main>\n<h1>" . h($title) . "</h1>\n";
}

/**
 * STEP 13d: opens a table inside a sideways-scrolling box, so a wide table (names, emails, dates, buttons) scrolls left and right on a phone
 * instead of squeezing its text into tall narrow columns. The first column stays pinned while you scroll (see style.css). The box is a
 * labelled region and can be focused, so keyboard users can scroll it with the arrow keys. $wide = true adds the small "Swipe sideways"
 * line, shown only on narrow screens; leave it false for tables that always fit. $class (for example "noprint") goes on the box and the hint.
 * Close with table_end().
 */
function table_start(string $label, bool $wide = false, string $class = ""): void
{
    $c = $class !== "" ? " " . h($class) : "";

    if ($wide) {
        echo "<p class=\"swipe-hint hint" . $c . "\">Swipe sideways to see more.</p>\n";
    }

    echo "<div class=\"table-wrapper" . $c . "\" role=\"region\" aria-label=\"" . h($label) . "\" tabindex=\"0\"><table>\n";
}

function table_end(): void
{
    echo "</table></div>\n";
}

/**
 * STEP 13e: true when the site owner has published a Terms page. The owner makes it by copying terms.example.html (in the private
 * folder) to terms.html there and editing it from the host's File Manager or FTP; no file means no Terms link and no page.
 */
function terms_available(): bool
{
    return is_file(PRIVATE_DIR . "/terms.html");
}

// STEP 13f: the page footer: one line about the app, then two links (About is always there; Terms only if the owner published it).
// Centered by style.css. No logo (removed at the owner's request).
function page_end(): void
{
    echo "</main>\n<footer class=\"site-footer\">";
    echo "<p>musicUnion - A private, invite-only space for music collaboration and documentation.</p>";
    echo "<div class=\"footer-links\">";

    if (terms_available()) {
        echo "<a href=\"terms.php\">Terms of Service</a>";
    }

    echo "<a href=\"about.php\">About musicUnion</a></div>";
    echo "</footer>\n</div>\n</body>\n</html>\n";
}

// Prints an error message (if there is one). h() escapes it so it can't inject HTML.
function show_error(string $message): void
{
    if ($message !== "") {
        echo "<p class=\"error\" role=\"alert\">" . h($message) . "</p>\n";
    }
}

// pending_text(): "Bob (14 changes), Carol (1 change)" for the reminder boxes, every name escaped.
//
// @param array<int, array{name: string, count: int}> $pending from pending_notifications()
function pending_text(array $pending): string
{
    $parts = [];

    foreach ($pending as $p) {
        $parts[] = h($p["name"]) . " (" . (int)$p["count"] . ((int)$p["count"] === 1 ? " change" : " changes") . ")";
    }

    return implode(", ", $parts);
}

// notify_button(): the small form with the "Email an update now" button for ONE project.
// It posts to project.php (action=notify), which sends the email right away; no cron job needed.
function notify_button(int $project_id): string
{
    return "<form method=\"post\" action=\"project.php\" class=\"inline\">" . csrf_field()
        . "<input type=\"hidden\" name=\"action\" value=\"notify\">"
        . "<input type=\"hidden\" name=\"id\" value=\"" . $project_id . "\">"
        . "<button type=\"submit\">Email an update now</button></form>";
}

// notify_box(): the reminder at the top of every project page. It shows whenever email is set up AND
// someone in this project has changes they have not seen and have not been emailed about. It stays
// until they have been emailed (there is no dismiss button on purpose), and one press covers every
// change, however many there were. The person looking at the page is never listed.
//
// @param array<string, mixed> $project a row from find_project_for_user()
function notify_box(array $project, int $user_id): void
{
    if (!email_enabled()) {
        return;
    }

    $pending = pending_notifications($project, $user_id);

    if ($pending === []) {
        return;
    }

    echo "<div class=\"notice pending\"><strong>Others haven't been told yet.</strong> "
        . pending_text($pending) . " " . (count($pending) === 1 ? "hasn't" : "haven't")
        . " seen the latest changes and " . (count($pending) === 1 ? "hasn't" : "haven't")
        . " been emailed about them. " . notify_button((int)$project["id"]) . "</div>\n";
}

// (Step 11b: the start page no longer has its own "Others haven't been told yet" banner. It shows a small
// "Not emailed yet" badge next to the project's title instead, and the full banner stays on the project page.)

// storage_alert_box(): one storage warning banner. $text is plain text (escaped here); $extra_html is trusted markup
// built by the caller from escaped pieces (a link or a button). The words "Storage" and the text carry the meaning,
// never colour alone.
function storage_alert_box(string $title, string $text, string $extra_html = ""): void
{
    echo "<div class=\"notice storage-alert\"><strong>" . h($title) . "</strong> " . h($text) . ($extra_html !== "" ? " " . $extra_html : "") . "</div>\n";
}

// STEP 8 helpers: the pieces of page shared by project.php and lyrics.php for approvals and locks.
// Everything printed is escaped with h(); the forms post to approve.php (creator only, CSRF-checked there).

// approval_line(): "Approved by Alice on 2026-11-13 15:40: good to master" for an approved item, "" otherwise.
// $approval is the row from approval_map() (it carries by_name, created_at and note).
//
// @param array<string, mixed>|null $approval
function approval_line(?array $approval): string
{
    if ($approval === null) {
        return "";
    }

    return "Approved by " . h((string)$approval["by_name"]) . " on " . h(date("Y-m-d H:i", (int)$approval["created_at"]))
        . ((string)$approval["note"] !== "" ? ": " . h((string)$approval["note"]) : "");
}

// approval_form(): the small form the creator sees under a version or a lyric revision: a note box and buttons.
// Not approved yet -> "Approve", plus "Approve and lock uploads" (or "the lyrics") when that area is still open.
// Approved -> "Withdraw approval", plus "Withdraw and unlock uploads" (or "the lyrics") when that area is locked.
// The second button is the same action with one extra instruction (also_lock / also_unlock) that approve.php
// reads, so the whole job is ONE click instead of a tick-box and a button. Only the button that was pressed
// sends its name and value, which is how approve.php tells the two apart.
// $back is 'project' or 'lyrics' (where approve.php sends the person afterwards).
// $lock is the current lock row for the matching area (from lock_state()), or null if it is open.
//
// @param array<string, mixed>|null $approval
// @param array<string, mixed>|null $lock
function approval_form(int $project_id, string $type, int $number, ?array $approval, string $back, ?array $lock): string
{
    $area_locked = $lock !== null;
    $area_name = $type === "version" ? "uploads" : "the lyrics";
    $html = "<form method=\"post\" action=\"approve.php\" class=\"inline approval\">" . csrf_field()
        . "<input type=\"hidden\" name=\"id\" value=\"" . $project_id . "\">"
        . "<input type=\"hidden\" name=\"type\" value=\"" . h($type) . "\">"
        . "<input type=\"hidden\" name=\"number\" value=\"" . $number . "\">"
        . "<input type=\"hidden\" name=\"back\" value=\"" . h($back) . "\">"
        . "<input type=\"hidden\" name=\"action\" value=\"" . ($approval === null ? "approve" : "withdraw") . "\">"
        . "<input type=\"text\" name=\"note\" maxlength=\"200\" placeholder=\"Note (optional)\" aria-label=\"Note (optional)\"> ";

    if ($approval === null) {
        $html .= "<button type=\"submit\">Approve</button>";

        if (!$area_locked) {
            $html .= " <button type=\"submit\" name=\"also_lock\" value=\"1\">Approve and lock " . $area_name . "</button>";
        }
    } else {
        $html .= "<button type=\"submit\">Withdraw approval</button>";

        if ($area_locked) {
            $html .= " <button type=\"submit\" name=\"also_unlock\" value=\"1\">Withdraw and unlock " . $area_name . "</button>";
        }
    }

    return $html . "</form>";
}

// lock_controls(): the "Locks" section for the creator on project.php: one small form per area, showing
// the current state and a Lock / Unlock button with an optional note. $locks comes from lock_state().
//
// @param array<string, array<string, mixed>> $locks
function lock_controls(int $project_id, array $locks): void
{
    foreach (lock_areas() as $area => $label) {
        $is_locked = isset($locks[$area]);
        echo "<form method=\"post\" action=\"approve.php\" class=\"approval\">" . csrf_field()
            . "<input type=\"hidden\" name=\"id\" value=\"" . $project_id . "\">"
            . "<input type=\"hidden\" name=\"area\" value=\"" . h($area) . "\">"
            . "<input type=\"hidden\" name=\"action\" value=\"" . ($is_locked ? "unlock" : "lock") . "\">"
            . "<strong>" . h(ucfirst($label)) . ":</strong> " . ($is_locked ? "locked" : "open") . " "
            . "<input type=\"text\" name=\"note\" maxlength=\"200\" placeholder=\"Note (optional)\" aria-label=\"Note (optional)\"> "
            . "<button type=\"submit\">" . ($is_locked ? "Unlock" : "Lock") . " " . h($label) . "</button></form>\n";
    }
}

// STEP 10 helper: task_button(): a one-button form that posts to task.php (done / reopen). $back is 'project' or 'index'
// (where task.php sends the person afterwards). Escaped like every other form; task.php checks who may press it.
function task_button(int $project_id, int $task_id, string $action, string $label, string $back): string
{
    return "<form method=\"post\" action=\"task.php\" class=\"inline\">" . csrf_field()
        . "<input type=\"hidden\" name=\"id\" value=\"" . $project_id . "\">"
        . "<input type=\"hidden\" name=\"task\" value=\"" . $task_id . "\">"
        . "<input type=\"hidden\" name=\"action\" value=\"" . h($action) . "\">"
        . "<input type=\"hidden\" name=\"back\" value=\"" . h($back) . "\">"
        . "<button type=\"submit\">" . h($label) . "</button></form>";
}

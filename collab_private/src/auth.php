<?php declare(strict_types=1);
/**
 * FILE: src/auth.php  --  LOGIN, LOGOUT AND "WHO IS THIS VISITOR?"
 *
 * PURPOSE
 *   Everything about proving identity: finding the logged-in user for the current
 *   request, forcing pages to require a login (or the owner role), logging in and
 *   out, checking a password, and slowing down password-guessing attacks.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Loaded by app.php. Nearly every page starts with require_login() or
 *   require_owner(). login.php, setup.php and invite.php call login_user(); the
 *   Log out button (logout.php) calls logout_user().
 *
 * WHAT IT CONNECTS TO
 *   $_SESSION (kept by PHP's session system, set up in app.php), the users table
 *   and login_attempts table via db(), config() for the idle timeout, redirect().
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

/**
 // Who is logged in right now? Returns that user's row, or null for a visitor.
 // The session only stores the user's numeric id; everything else is re-read from the
 // database on each request, so disabling or demoting someone takes effect immediately.
 * The signed-in user, or null. Also enforces the idle timeout and disabled accounts.
 *
 * @return array<string, mixed>|null
 */
function current_user(): ?array
{
    $id = $_SESSION["user_id"] ?? null;

    // No user id in the session = not logged in.
    if (!is_int($id)) {
        return null;
    }

    // IDLE TIMEOUT: last_seen is refreshed on every click. If more than
    // session_idle_seconds (default 8 hours) passed since the last click, log out.
    $last = $_SESSION["last_seen"] ?? 0;

    if (!is_int($last) || time() - $last > (int)config("session_idle_seconds", 28800)) {
        logout_user();

        return null;
    }

    // Re-read the account from the database (also proves it still exists).
    $stmt = db()->prepare("SELECT id, email, display_name, role, disabled, password_changed_at FROM users WHERE id = ?");
    $stmt->execute([$id]);
    $user = $stmt->fetch();

    // Account deleted or switched off by the owner: end the session now.
    if (!is_array($user) || (int)$user["disabled"] === 1) {
        logout_user();

        return null;
    }

    // A password change ends logins that started before it (the browser that changed it is kept)
    // STEP 14: compared to the fraction of a second (microtime), so a login that started in the SAME second as a password change is still ended.
    if ((float)($_SESSION["login_at"] ?? 0) < (float)$user["password_changed_at"]) {
        logout_user();

        return null;
    }

    // Still valid: record the time of this click and hand the user row back to the caller.
    $_SESSION["last_seen"] = time();

    return $user;
}

/**
 * @return array<string, mixed>
 */
// For pages that need a login: send visitors to login.php, otherwise return the user.
// (redirect() stops the script, so code after a failed check never runs.)
function require_login(): array
{
    $user = current_user();

    if ($user === null) {
        redirect("login.php");
    }

    return $user;
}

/**
 * @return array<string, mixed>
 */
// For owner-only pages (People, Invites, Storage, Email): same as above, then insist on role owner.
function require_owner(): array
{
    $user = require_login();

    if ($user["role"] !== "owner") {
        http_response_code(403);
        exit("Owners only.");
    }

    return $user;
}

// Called after a correct password. A brand-new session id is issued, the old session
// contents are discarded, and the login time is recorded (login_at is compared with
// password_changed_at in current_user).
function login_user(int $user_id): void
{
    // New session ID on every login prevents session fixation
    session_regenerate_id(true);
    $_SESSION = ["user_id" => $user_id, "last_seen" => time(), "login_at" => microtime(true)];

    $stmt = db()->prepare("UPDATE users SET last_login_at = ? WHERE id = ?");
    $stmt->execute([time(), $user_id]);
}

// Forget everything in the session and issue a new session id.
function logout_user(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}

/**
 * Check credentials. Does the same amount of hashing work whether or not the
 * email exists, so response time doesn't reveal which emails have accounts.
 *
 * @param array<string, mixed>|null $user
 */
// Is this password right for this account? For an unknown/disabled account we still
// do a hash calculation so the response takes about as long; otherwise an attacker could
// measure the delay to learn which emails have accounts. Returns true/false.
function verify_login(?array $user, string $password): bool
{
    if ($user === null || (int)$user["disabled"] === 1) {
        password_hash($password, PASSWORD_DEFAULT);

        return false;
    }

    // password_verify() compares the typed password with the stored hash.
    if (!password_verify($password, (string)$user["password_hash"])) {
        return false;
    }

    // If PHP's preferred hashing settings have improved since the hash was made, quietly upgrade the stored hash now.
    if (password_needs_rehash((string)$user["password_hash"], PASSWORD_DEFAULT)) {
        $stmt = db()->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
        $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $user["id"]]);
    }

    return true;
}

/**
 * Login throttling: failed attempts in the last 15 minutes, counted per email and per address.
 * Note: a stranger can lock out a known email for 15 minutes; fine for a tiny private tool.
 *
 * @return array{0: string, 1: string}
 */
// Throttle "buckets": one counts failures from this network address, the other
// from this email (stored as a SHA-256 fingerprint so the email isn't kept in the table).
function throttle_buckets(string $email): array
{
    return ["ip:" . (string)($_SERVER["REMOTE_ADDR"] ?? "unknown"), "email:" . hash("sha256", $email)];
}

// How many failed logins this bucket has had in the last 900 seconds (15 minutes).
function count_failures(string $bucket): int
{
    $stmt = db()->prepare("SELECT COUNT(*) FROM login_attempts WHERE bucket = ? AND attempted_at > ?");
    $stmt->execute([$bucket, time() - 900]);

    return (int)$stmt->fetchColumn();
}

// Locked out if the address failed 30+ times or the email failed 8+ times in 15 minutes.
function login_blocked(string $email): bool
{
    [$ip_bucket, $email_bucket] = throttle_buckets($email);

    return count_failures($ip_bucket) >= 30 || count_failures($email_bucket) >= 8;
}

// Write one failure row for each bucket. The rows are what count_failures counts.
function record_failure(string $email): void
{
    $stmt = db()->prepare("INSERT INTO login_attempts (bucket, attempted_at) VALUES (?, ?)");

    foreach (throttle_buckets($email) as $bucket) {
        $stmt->execute([$bucket, time()]);
    }

    // One time in 50, delete records older than a day so the table never grows without limit.
    // Occasional housekeeping: drop records older than a day
    if (random_int(1, 50) === 1) {
        $stmt = db()->prepare("DELETE FROM login_attempts WHERE attempted_at < ?");
        $stmt->execute([time() - 86400]);
    }
}

// After a successful login, wipe this email's failure count so earlier typos don't count against the person.
function clear_failures(string $email): void
{
    $stmt = db()->prepare("DELETE FROM login_attempts WHERE bucket = ?");
    $stmt->execute([throttle_buckets($email)[1]]);
}

<?php declare(strict_types=1);
/**
 * FILE: src/passwords.php  --  COMMON-PASSWORD CHECK AND PASSWORD-RESET LINKS (step 14)
 *
 * PURPOSE
 *   1. password_common(): refuses passwords that are on a built-in list of very common ones, or are trivially built from one (the common
 *      word with digits or symbols added, "p@ssw0rd" style spellings, 1234567890, keyboard rows, one short chunk repeated, the person's own
 *      email or name). The list is inside this file on purpose: no download, no outside service, nothing sent anywhere.
 *   2. The reset-link helpers used by forgot.php (a person asks by email), reset.php (the page the link opens) and people.php (an owner
 *      makes a link for someone). Links are random 64-hex-character secrets; only their SHA-256 hash is stored (table password_resets).
 *
 * WHAT IT CONNECTS TO
 *   helpers.php (password_problem calls password_common), users.php (change_password), auth.php (clear_failures), mail.php (send_email).
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

/**
 * Is this password too common or too predictable? Case and obvious letter swaps are ignored (0=o, 1=i, 3=e, 4=a, 5=s, 7=t, @=a, $=s).
 */
function password_common(string $password, string $email = "", string $name = ""): bool
{
    $p = strtolower($password);

    // Two readings of the password, both reduced to letters only: (a) every digit and symbol thrown away ("password123" -> "password");
    // (b) trailing digits/symbols cut off, THEN the usual look-alikes swapped back (0=o 1=i 3=e 4=a 5=s 7=t @=a $=s) ("P@ssw0rd2024!" -> "password").
    $swap = ["0" => "o", "1" => "i", "3" => "e", "4" => "a", "5" => "s", "7" => "t", "@" => "a", "\$" => "s"];
    $core_a = preg_replace('/[^a-z]/', "", $p) ?? "";
    $core = preg_replace('/[^a-z]/', "", strtr(preg_replace('/[^a-z]+$/', "", $p) ?? "", $swap)) ?? "";

    // Exact words (or a word plus digits/symbols) from the common list.
    static $words = [
        "password", "passphrase", "letmein", "welcome", "iloveyou", "qwerty", "qwertyuiop", "asdfghjkl", "zxcvbnm", "administrator", "admin",
        "login", "monkey", "dragon", "football", "baseball", "basketball", "superman", "batman", "trustno", "princess", "sunshine", "master",
        "shadow", "michael", "jennifer", "jordan", "hunter", "ranger", "buster", "soccer", "hockey", "killer", "george", "charlie", "andrew",
        "thomas", "matthew", "jessica", "ashley", "daniel", "secret", "changeme", "default", "hello", "hellohello", "whatever", "freedom",
        "starwars", "computer", "internet", "mustang", "harley", "cheese", "flower", "summer", "winter", "spring", "autumn", "music", "guitar",
        "bassguitar", "musicunion", "shadetreecoder", "collab", "letmeinplease", "pleaseletmein", "correcthorsebatterystaple", "abcdefghij",
        "abcdefghijk", "abcdefghijkl", "mypassword", "thepassword", "yourpassword", "newpassword", "testtest", "testing", "iloveyoutoo",
        "monkeymonkey", "superman", "pokemon", "liverpool", "manchester", "chelsea", "arsenal", "barcelona", "yankees", "cowboys", "lakers",
        "pepper", "ginger", "cookie", "chocolate", "butterfly", "rainbow", "purple", "orange", "banana", "samsung", "iphone", "android",
        "google", "facebook", "twitter", "youtube", "amazon", "microsoft", "windows", "ubuntu", "linux", "hotmail", "gmail", "yahoo",
        "mercedes", "ferrari", "porsche", "corvette", "nascar", "gators", "steelers", "packers", "eagles", "patriots", "redskins",
        "bigdaddy", "babygirl", "lovelove", "sweetheart", "fuckyou", "pass", "passwd", "pwd", "root", "toor", "temp", "temporary", "guest",
    ];

    if (($core !== "" && in_array($core, $words, true)) || ($core_a !== "" && in_array($core_a, $words, true))) {
        return true;
    }

    // Number runs and keyboard patterns.
    static $runs = [
        "1234567890", "0123456789", "9876543210", "0987654321", "12345678901", "123456789012", "1234567891", "1111111111", "0000000000",
        "1q2w3e4r5t", "1qaz2wsx3e", "qwertyuiop", "qwertyuiopasdf", "asdfghjkl", "asdfghjklqwerty", "zxcvbnmasdf", "qazwsxedc", "qazwsxedcrfv",
        "1qazxsw2", "qwerty1234", "qwerty12345", "qwertyuiop1", "abcd123456", "abcdefg123", "abc1234567", "a1b2c3d4e5", "q1w2e3r4t5", "zaq12wsx",
    ];

    $digits = preg_replace('/\D/', "", $p) ?? "";
    $same = count(array_unique(str_split($p))) === 1;

    if ($same || in_array($p, $runs, true) || ($digits === $p && strlen($digits) >= 10 && (strpos("01234567890123456789", $digits) !== false || strpos("98765432109876543210", $digits) !== false))) {
        return true;
    }

    // One short chunk repeated ("abcabcabcabc", "12341234").
    $len = strlen($p);

    for ($unit = 1; $unit <= 4; $unit++) {
        if ($len >= $unit * 3 && $len % $unit === 0 && str_repeat(substr($p, 0, $unit), intdiv($len, $unit)) === $p) {
            return true;
        }
    }

    // Built from the person's own email address or name.
    $local = preg_replace('/[^a-z0-9]/', "", strtolower(strstr($email, "@", true) ?: $email)) ?? "";
    $who = preg_replace('/[^a-z]/', "", strtolower($name)) ?? "";
    $flat = preg_replace('/[^a-z0-9]/', "", $p) ?? "";

    if (strlen($local) >= 4 && str_contains($flat, $local)) {
        return true;
    }

    return strlen($who) >= 4 && $core === $who;
}

/**
 * Full web address for a page of this app, for use in an emailed link. Uses base_url from config.php when set; otherwise the address in
 * the current request (host checked against a safe pattern, because it comes from the visitor).
 */
function public_link(string $page): string
{
    $base = rtrim((string)config("base_url", ""), "/");

    if ($base !== "") {
        return $base . "/" . $page;
    }

    $host = (string)($_SERVER["HTTP_HOST"] ?? "");

    if (preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host) !== 1) {
        $host = (string)($_SERVER["SERVER_NAME"] ?? "localhost");
    }

    $dir = rtrim(str_replace("\\", "/", dirname((string)($_SERVER["SCRIPT_NAME"] ?? ""))), "/");

    return (is_https() ? "https" : "http") . "://" . $host . $dir . "/" . $page;
}

/**
 * STEP 15 (security review): can reset links be EMAILED? Needs working email AND base_url in config.php. An emailed link must never be built
 * from the visitor's Host header (an attacker could submit someone else's address with a forged Host and get a link to their own server mailed to the victim).
 * The link the owner copies from the People page may still use the current address, because only the owner sees it.
 */
function reset_email_ready(): bool
{
    return email_enabled() && rtrim((string)config("base_url", ""), "/") !== "";
}

/** Address for an EMAILED link: base_url only, never the request's Host header. */
function emailed_link(string $page): string
{
    return rtrim((string)config("base_url", ""), "/") . "/" . $page;
}

// Make a new reset link for one account. Older unused links for the same person stop working (replaced_at). $by is the owner's id,
// or null when the person asked for it themselves. Returns the secret to put in the link; only its hash is kept.
function reset_create(int $user_id, ?int $by, int $seconds): string
{
    $token = bin2hex(random_bytes(32));
    $now = time();

    db()->exec("BEGIN IMMEDIATE");

    try {
        $stmt = db()->prepare("UPDATE password_resets SET replaced_at = ? WHERE user_id = ? AND used_at IS NULL AND replaced_at IS NULL");
        $stmt->execute([$now, $user_id]);
        $stmt = db()->prepare("INSERT INTO password_resets (user_id, token_hash, created_by, created_at, expires_at) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$user_id, hash("sha256", $token), $by, $now, $now + max(60, $seconds)]);
        db()->exec("COMMIT");
    } catch (Throwable $e) {
        db()->exec("ROLLBACK");

        throw $e;
    }

    return $token;
}

/**
 * A usable link: right shape, not used, not replaced, not expired, and the account is still switched on. Returns the row with the
 * person's email and name, or null.
 *
 * @return array<string, mixed>|null
 */
function reset_find(string $token): ?array
{
    if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
        return null;
    }

    $stmt = db()->prepare(
        "SELECT r.*, u.email, u.display_name FROM password_resets r JOIN users u ON u.id = r.user_id
         WHERE r.token_hash = ? AND r.used_at IS NULL AND r.replaced_at IS NULL AND r.expires_at > ? AND u.disabled = 0"
    );
    $stmt->execute([hash("sha256", $token), time()]);
    $row = $stmt->fetch();

    return is_array($row) ? $row : null;
}

// Set the new password and spend the link, in one locked step so a link can't be used twice. change_password() also ends every
// login of that person. Returns false if the link was already spent by someone else a moment ago.
function reset_complete(string $token, string $new_password): bool
{
    db()->exec("BEGIN IMMEDIATE");

    try {
        $row = reset_find($token);

        if ($row === null) {
            db()->exec("ROLLBACK");

            return false;
        }

        change_password((int)$row["user_id"], $new_password);
        $stmt = db()->prepare("UPDATE password_resets SET used_at = ? WHERE id = ?");
        $stmt->execute([time(), $row["id"]]);
        db()->exec("COMMIT");
    } catch (Throwable $e) {
        db()->exec("ROLLBACK");

        throw $e;
    }

    clear_failures((string)$row["email"]);

    return true;
}

// Asking for a link is limited: 3 per email and 10 per network address per hour (counted in the same table as failed logins, with their own
// bucket names). Returns true when this request is over the limit.
function reset_throttled(string $email): bool
{
    $stmt = db()->prepare("SELECT COUNT(*) FROM login_attempts WHERE bucket = ? AND attempted_at > ?");
    $ip = "reset-ip:" . (string)($_SERVER["REMOTE_ADDR"] ?? "unknown");
    $em = "reset-email:" . hash("sha256", $email);
    $since = time() - 3600;
    $stmt->execute([$ip, $since]);
    $ip_count = (int)$stmt->fetchColumn();
    $stmt->execute([$em, $since]);

    return $ip_count >= 10 || (int)$stmt->fetchColumn() >= 3;
}

// Count one request against both limits.
function reset_note_request(string $email): void
{
    $stmt = db()->prepare("INSERT INTO login_attempts (bucket, attempted_at) VALUES (?, ?)");
    $stmt->execute(["reset-ip:" . (string)($_SERVER["REMOTE_ADDR"] ?? "unknown"), time()]);
    $stmt->execute(["reset-email:" . hash("sha256", $email), time()]);
}

/**
 * Newest reset links with who asked and whether they were used (shown to owners on the People page).
 *
 * @return array<int, array<string, mixed>>
 */
function recent_resets(int $limit = 15): array
{
    $stmt = db()->prepare(
        "SELECT r.created_at, r.expires_at, r.used_at, r.replaced_at, p.display_name AS person, b.display_name AS by_name
         FROM password_resets r JOIN users p ON p.id = r.user_id LEFT JOIN users b ON b.id = r.created_by
         ORDER BY r.id DESC LIMIT ?"
    );
    $stmt->execute([$limit]);

    return $stmt->fetchAll();
}

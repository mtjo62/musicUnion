<?php declare(strict_types=1);
/**
 * FILE: src/users.php  --  ACCOUNT RECORDS (the "users" table)
 *
 * PURPOSE
 *   Small, single-purpose functions that read and change user accounts. No page
 *   output here; it only talks to the database.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Loaded by app.php. Called from auth.php (login), setup.php (first owner),
 *   invite.php (join by invite), account.php (change password), people.php
 *   (list/disable people) and notify.php (who gets email).
 *
 * WHAT IT CONNECTS TO
 *   db() and the tables users, project_members and versions.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

// How many accounts exist. setup.php uses 0 to mean 'nobody has set up the site yet'.
function user_count(): int
{
    return (int)db()->query("SELECT COUNT(*) FROM users")->fetchColumn();
}

/**
 * @return array<string, mixed>|null
 */
// Look up one account by email address. The column is case-insensitive, so
// Bob@x.com matches bob@x.com. The "?" is a placeholder filled in by execute() safely.
function find_user_by_email(string $email): ?array
{
    $stmt = db()->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    return is_array($user) ? $user : null;
}

/**
 * Caller must already have validated the inputs. Throws if the email exists.
 */
// Create an account. Only a HASH of the password is stored (password_hash uses
// a modern slow algorithm with a random salt), never the password itself. Returns the new id.
function create_user(string $email, string $name, string $password, string $role): int
{
    $stmt = db()->prepare(
        "INSERT INTO users (email, display_name, password_hash, role, created_at) VALUES (?, ?, ?, ?, ?)"
    );
    $stmt->execute([$email, $name, password_hash($password, PASSWORD_DEFAULT), $role, time()]);

    return (int)db()->lastInsertId();
}

/**
 * Everyone with an account, for the owner's People page
 *
 * @return array<int, array<string, mixed>>
 */
// The People page list. The two sub-selects count each person's projects and add
// up the size of their still-present audio files (removed audio is excluded).
function all_users(): array
{
    return db()->query(
        "SELECT u.id, u.email, u.display_name, u.role, u.disabled, u.created_at, u.last_login_at,
                (SELECT COUNT(*) FROM project_members m WHERE m.user_id = u.id) AS project_count,
                (SELECT COALESCE(SUM(v.size_bytes), 0) FROM versions v
                   WHERE v.uploaded_by = u.id AND v.audio_removed_at IS NULL) AS bytes
         FROM users u
         ORDER BY u.disabled, u.display_name COLLATE NOCASE"
    )->fetchAll();
}

/**
 * Turn an account off or on. Off means they can't log in and any open login stops working at
 * their next click. Nothing they made is removed. The owner can't be switched off.
 */
// Disable/enable an account. The "role <> 'owner'" part means the owner can never be
// switched off by mistake. Returns true only if exactly one row changed.
function set_user_disabled(int $user_id, bool $disabled): bool
{
    $stmt = db()->prepare("UPDATE users SET disabled = ? WHERE id = ? AND role <> 'owner'");
    $stmt->execute([$disabled ? 1 : 0, $user_id]);

    return $stmt->rowCount() === 1;
}

/**
 * STEP 10b: make a person an owner, or take owner rights away. Only an owner may call this (people.php checks).
 * The rules, all checked inside one database lock so two owners clicking at once can't break them:
 *   - the person must exist; a switched-off account can't be made an owner;
 *   - there must ALWAYS be at least one active (not switched off) owner left, so nobody can lock the group out;
 *   - changing to the role someone already has does nothing.
 * Each real change is written to role_changes. The role is read from the database on every click
 * (auth.php), so it takes effect immediately, with no need to log out and in.
 *
 * @return string "granted", "revoked", "nochange", "missing", "disabled" (can't grant to an off account) or "last_owner"
 */
function set_user_role(int $user_id, bool $make_owner, int $by): string
{
    $pdo = db();
    $pdo->exec("BEGIN IMMEDIATE");

    try {
        $stmt = $pdo->prepare("SELECT role, disabled FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $row = $stmt->fetch();

        if (!is_array($row)) {
            $pdo->exec("ROLLBACK");

            return "missing";
        }

        if (($row["role"] === "owner") === $make_owner) {
            $pdo->exec("ROLLBACK");

            return "nochange";
        }

        if ($make_owner && (int)$row["disabled"] === 1) {
            $pdo->exec("ROLLBACK");

            return "disabled";
        }

        if (!$make_owner) {
            // How many OTHER active owners are there? If none, this is the last one and must stay.
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'owner' AND disabled = 0 AND id <> ?");
            $stmt->execute([$user_id]);

            if ((int)$stmt->fetchColumn() < 1) {
                $pdo->exec("ROLLBACK");

                return "last_owner";
            }
        }

        $stmt = $pdo->prepare("UPDATE users SET role = ? WHERE id = ?");
        $stmt->execute([$make_owner ? "owner" : "member", $user_id]);
        $stmt = $pdo->prepare("INSERT INTO role_changes (user_id, action, changed_by, created_at) VALUES (?, ?, ?, ?)");
        $stmt->execute([$user_id, $make_owner ? "grant" : "revoke", $by, time()]);
        $pdo->exec("COMMIT");
    } catch (Throwable $e) {
        $pdo->exec("ROLLBACK");

        throw $e;
    }

    return $make_owner ? "granted" : "revoked";
}

/**
 * The most recent owner changes (newest first) with names, for the list under the People table.
 *
 * @return array<int, array<string, mixed>>
 */
function recent_role_changes(int $limit = 20): array
{
    $stmt = db()->prepare(
        "SELECT r.action, r.created_at, u.display_name AS person, b.display_name AS by_name
         FROM role_changes r JOIN users u ON u.id = r.user_id JOIN users b ON b.id = r.changed_by
         ORDER BY r.id DESC LIMIT " . (int)$limit
    );
    $stmt->execute();

    return $stmt->fetchAll();
}

/**
 * Save a new password and end every other login for this person
 */
// Saves the new hash and stamps password_changed_at; auth.php refuses any session
// that logged in before that moment, which logs out other devices.
function change_password(int $user_id, string $new_password): void
{
    $stmt = db()->prepare("UPDATE users SET password_hash = ?, password_changed_at = ? WHERE id = ?");
    $stmt->execute([password_hash($new_password, PASSWORD_DEFAULT), microtime(true), $user_id]);   // STEP 14: microtime, see current_user()
}

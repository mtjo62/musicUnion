<?php declare(strict_types=1);
/**
 * FILE: setup.php  --  FIRST-TIME SETUP (creates the owner account)
 *
 * PURPOSE
 *   Used exactly once, right after installing: creates the first account, who
 *   becomes the 'owner' (the admin). To stop a stranger from claiming the site first
 *   they must type the secret setup_code from config.php. As soon as any account exists
 *   this page answers 404 forever.
 *
 * HOW A REQUEST REACHES THIS FILE
 *   You open /collab/setup.php in your browser during installation.
 *
 * WHAT IT CONNECTS TO
 *   user_count()/create_user() (users.php), login_user() (auth.php), password rules in
 *   helpers.php, setup_code in config.php.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

/**
 * One-time setup: creates the first (owner) account.
 * It refuses to run once any user exists. Delete this file after use.
 */

require __DIR__ . "/_boot.php";

// An account already exists: pretend this page isn't here.
if (user_count() > 0) {
    http_response_code(404);
    exit("Not found.");
}

// The code must be set to something other than the placeholder 'CHANGE-ME...' before setup can proceed.
$setup_code = (string)config("setup_code", "");
$code_unset = $setup_code === "" || str_starts_with($setup_code, "CHANGE-ME");
$error = "";
$name = "";
$email = "";

// Form submitted (and the code is set).
if (!$code_unset && ($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    csrf_check();

    // Tidy and validate each field; password_problem() returns '' when the password is acceptable.
    $name = clean_name(post_string("display_name"));
    $email = normalize_email(post_string("email"));
    $password = post_string("password");
    $problem = password_problem($password, post_string("confirm"), $email, $name);

    // hash_equals compares the typed code with config.php in constant time. Then check each field in order, stopping at the first problem.
    if (!hash_equals($setup_code, post_string("setup_code"))) {
        $error = "The setup code is not correct.";
    } elseif ($name === "") {
        $error = "Enter a name (up to 60 characters).";
    } elseif ($email === "") {
        $error = "Enter a valid email address.";
    } elseif ($problem !== "") {
        $error = $problem;
    // All good: create the account. The lock + the second user_count() check make sure two simultaneous submissions cannot create two owners.
    } else {
        $new_id = null;

        // Take the write lock first, so two simultaneous requests can't both create an owner
        db()->exec("BEGIN IMMEDIATE");

        try {
            if (user_count() === 0) {
                $new_id = create_user($email, $name, $password, "owner");
            }

            db()->exec("COMMIT");
        } catch (Throwable $e) {
            db()->exec("ROLLBACK");

            throw $e;
        }

        // Created: log them in and go to the project list.
        if ($new_id !== null) {
            login_user($new_id);
            // STEP 11e: make the upload limit impossible to miss on day one.
            flash_set("Welcome. Before you invite anyone, check the upload limit: files are limited to " . format_bytes(max_upload_bytes())
                . " each (max_upload_mb in config.php). Many hosts refuse uploads over about 12 MB with a plain error page, so raise it only after testing. "
                . "Delete setup.php now, too.");
            redirect("index.php");
        }

        $error = "Setup has already been completed.";
    }
}

// Show the form (or a hint to set the setup code first).
page_start("First-time setup");

if ($code_unset) {
    echo "<p class=\"error\">Set a long random <code>setup_code</code> in config.php first, then reload this page.</p>\n";
    page_end();
    exit;
}

show_error($error);
?>
<?php /*
   STEP 11e: the upload limit is the one setting most installs trip over, so say it here, before the account exists.
*/ ?>
<p class="notice"><strong>Before you invite anyone:</strong> uploads are limited to <?= h(format_bytes(max_upload_bytes())) ?> per file
    (<code>max_upload_mb</code> in <code>config.php</code>, default 12). Many shared hosts refuse uploads over about 12 MB with a plain "500" error page.
    Raise the number only after testing a file of that size on your host. MP3 and FLAC fit comfortably.</p>
<?php /*
   The setup form: setup code, name, email, password twice.
*/ ?>
<form method="post" action="setup.php">
    <?= csrf_field() ?>
    <label>Setup code (from config.php)
        <input type="password" name="setup_code" autocomplete="off" required>
    </label>
    <label>Your name
        <input type="text" name="display_name" value="<?= h($name) ?>" maxlength="60" required>
    </label>
    <label>Email
        <input type="email" name="email" value="<?= h($email) ?>" autocomplete="username" required>
    </label>
    <label>Password (10 to 72 characters)
        <input type="password" name="password" autocomplete="new-password" minlength="10" required>
    </label>
    <label>Confirm password
        <input type="password" name="confirm" autocomplete="new-password" minlength="10" required>
    </label>
    <button type="submit">Create owner account</button>
</form>
<?php
page_end();

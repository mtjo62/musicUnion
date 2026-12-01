<?php declare(strict_types=1);
/**
 * FILE: src/mail.php  --  THE HAND-WRITTEN EMAIL (SMTP) SENDER
 *
 * PURPOSE
 *   Sends plain-text email by talking SMTP directly to a mail server (your host's, or a
 *   relay such as SMTP2GO). No libraries: it opens a network connection and speaks the
 *   protocol itself, step by step. SMTP is a text conversation: we send a command, the
 *   server answers with a 3-digit code (2xx = fine, 3xx = go on, 4xx/5xx = problem).
 *
 *   The conversation, in order (all inside send_email below):
 *     connect -> server greets (220) -> EHLO (say hello, learn abilities)
 *     -> STARTTLS (switch to an encrypted connection) -> EHLO again
 *     -> AUTH (log in) -> MAIL FROM -> RCPT TO -> DATA (the message itself) -> QUIT
 *
 * HOW A REQUEST REACHES THIS FILE
 *   Loaded by app.php. send_email() is called by notify.php (digests) and email.php
 *   (the owner's test-email button). email_enabled() is also used by the Email and
 *   Account pages to decide what to show.
 *
 * WHAT IT CONNECTS TO
 *   config.php (smtp_* and mail_* settings) and the outside mail server on the network.
 *   With no smtp_host or mail_from set, email is simply switched off.
 *
 * LICENCE: musicUnion, Copyright (C) 2026 Mike Jordan.
 * Free software under the GNU Affero General Public License, version 3 or (at your option) any later version.
 * It comes with NO WARRANTY. See the LICENSE file at the top of the project.
 */

/**
 * A small SMTP sender: no libraries. Plain text only, one recipient per message.
 * Settings (config.php): smtp_host, smtp_port, smtp_encryption ("starttls", "ssl" or "none"),
 * smtp_user, smtp_password, smtp_verify_cert (true), smtp_timeout (15), mail_from, mail_from_name,
 * mail_reply_to (optional: where replies should go; ignored if it isn't a valid address).
 * With no smtp_host or mail_from, email is simply off.
 */

// Email counts as 'on' only when a mail server is named AND a valid From address is set.
function email_enabled(): bool
{
    return trim((string)config("smtp_host", "")) !== "" && mail_address_ok((string)config("mail_from", ""));
}

// Strict check of one address. Rejects spaces, angle brackets, quotes, commas, semicolons
// and backslashes (characters that could be used to inject extra headers or recipients).
function mail_address_ok(string $address): bool
{
    return $address !== ""
        && strlen($address) <= 254
        && preg_match('/[\s<>",;\\\\]/', $address) !== 1
        && filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Header text with no line breaks; non-ASCII is encoded so any name or subject survives
 */
// Make a safe header value (Subject, From name): strip line breaks (they would let someone
// inject extra header lines), and if there are non-English characters, encode them in the
// standard =?UTF-8?B?...?= form so they survive the trip.
function mail_header_text(string $text, int $used = 0): string
{
    $text = trim(preg_replace('/[\x00-\x1f\x7f]+/', ' ', $text) ?? "");

    if (preg_match('/^[\x20-\x7e]*$/', $text) === 1) {
        return $text;
    }

    return mb_encode_mimeheader($text, "UTF-8", "B", "\r\n", $used);
}

/**
 * Read one (possibly multi-line) reply: [code, text]
 *
 * @param resource $fp
 * @return array{0: int, 1: string}
 */
// Read the server's answer. A multi-line reply has a dash after the code (250-...) on all
// but the last line; we keep reading until a line without the dash. Returns [code, full text].
function smtp_read($fp): array
{
    $text = "";

    while (true) {
        $line = fgets($fp, 1024);

        if ($line === false) {
            throw new RuntimeException("The mail server stopped responding or closed the connection.");
        }

        $text .= $line;

        if (strlen($line) < 4 || $line[3] !== "-") {
            return [(int)substr($line, 0, 3), trim($text)];
        }
    }
}

/**
 * Send one command and require one of the expected reply codes
 *
 * @param resource $fp
 * @param array<int, int> $expect
 */
// Send one command, read the answer, and insist the code is one we expected. If not, throw
// an error that names what was refused. $shown hides secrets: for logins we print 'the login'
// rather than echoing the encoded username/password command.
function smtp_cmd($fp, string $command, array $expect, string $shown = ""): string
{
    if (fwrite($fp, $command . "\r\n") === false) {
        throw new RuntimeException("Could not write to the mail server.");
    }

    [$code, $text] = smtp_read($fp);

    if (!in_array($code, $expect, true)) {
        $what = $shown !== "" ? $shown : strtok($command, " ");

        throw new RuntimeException("The mail server refused " . $what . ": " . mb_substr($text, 0, 200));
    }

    return $text;
}

/**
 * @return array{ok: bool, error: string}
 */
// The one public function: send one email. Returns ["ok" => true/false, "error" => text].
// Everything is inside try/catch so a problem becomes a readable message instead of a crash.
function send_email(string $to, string $subject, string $body, string $unsubscribe_url = ""): array
{
    $fp = null;

    try {
        // Pre-flight checks: email must be configured, and the recipient address must look valid.
        if (!email_enabled()) {
            throw new RuntimeException("Email is not set up (smtp_host and mail_from in config.php).");
        }

        if (!mail_address_ok($to)) {
            throw new RuntimeException("That recipient address isn't valid.");
        }

        // Read the connection settings from config.php, with sensible defaults (STARTTLS on port 587, 15 second timeout kept between 3 and 60).
        $from = (string)config("mail_from");
        $host = trim((string)config("smtp_host"));
        $enc = strtolower(trim((string)config("smtp_encryption", "starttls")));
        $enc = in_array($enc, ["ssl", "starttls", "none"], true) ? $enc : "starttls";
        $port = (int)config("smtp_port", $enc === "ssl" ? 465 : 587);
        $user = (string)config("smtp_user", "");
        $pass = (string)config("smtp_password", "");
        $verify = (bool)config("smtp_verify_cert", true);
        $timeout = max(3, min(60, (int)config("smtp_timeout", 15)));
        $loopback = in_array(strtolower($host), ["localhost", "127.0.0.1", "::1"], true);

        // SAFETY: never send the mailbox password over an unencrypted connection to a remote server.
        if ($enc === "none" && $user !== "" && !$loopback) {
            throw new RuntimeException("Refusing to send the mailbox password without encryption. Set smtp_encryption to starttls or ssl.");
        }

        // TLS settings. With smtp_verify_cert on (the default) the server's certificate must be valid
        // and match the host name. Turning it off still encrypts but doesn't check who we're talking to.
        $context = stream_context_create(["ssl" => [
            "verify_peer" => $verify, "verify_peer_name" => $verify, "allow_self_signed" => !$verify, "peer_name" => $host,
        ]]);
        // Open the network connection (plain tcp, or ssl:// for port-465 style servers). @ hides PHP's own warning; we report our own message.
        $fp = @stream_socket_client(
            ($enc === "ssl" ? "ssl://" : "tcp://") . $host . ":" . $port,
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT,
            $context
        );

        if ($fp === false) {
            throw new RuntimeException("Could not connect to " . $host . ":" . $port . " (" . trim($errstr) . "). "
                . "Check the host name, port and encryption; some hosts block outgoing mail from scripts.");
        }

        // Wait for the server's 220 greeting.
        stream_set_timeout($fp, $timeout);
        [$code, $text] = smtp_read($fp);

        if ($code !== 220) {
            throw new RuntimeException("Unexpected greeting from the mail server: " . mb_substr($text, 0, 200));
        }

        // Our own machine name for the EHLO greeting, stripped to safe characters.
        $me = preg_replace('/[^A-Za-z0-9.\-]/', "", (string)gethostname());
        $me = $me !== null && $me !== "" ? $me : "localhost";
        $caps = smtp_cmd($fp, "EHLO " . $me, [250]);

        // STARTTLS: ask the server to upgrade this same connection to an encrypted one, then greet again (the server forgets everything before encryption).
        if ($enc === "starttls") {
            if (stripos($caps, "STARTTLS") === false) {
                throw new RuntimeException("The mail server doesn't offer STARTTLS. Try smtp_encryption \"ssl\" (usually port 465).");
            }

            smtp_cmd($fp, "STARTTLS", [220]);

            if (@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                throw new RuntimeException("Could not start an encrypted connection. If the server's certificate name doesn't match "
                    . "smtp_host, use the name on the certificate, or set smtp_verify_cert to false as a last resort.");
            }

            $caps = smtp_cmd($fp, "EHLO " . $me, [250]);
        }

        // LOGIN: look at which AUTH methods the server advertised and use PLAIN if available, otherwise LOGIN. Credentials are base64-encoded (that is encoding, not encryption, which is why encryption above matters).
        if ($user !== "") {
            $mechs = preg_match('/^(?:250[- ])?AUTH[ =](.*)$/mi', $caps, $m) === 1 ? strtoupper($m[1]) : "";

            if (strpos($mechs, "PLAIN") !== false) {
                smtp_cmd($fp, "AUTH PLAIN " . base64_encode("\0" . $user . "\0" . $pass), [235], "the login");
            } elseif (strpos($mechs, "LOGIN") !== false) {
                smtp_cmd($fp, "AUTH LOGIN", [334]);
                smtp_cmd($fp, base64_encode($user), [334], "the login");
                smtp_cmd($fp, base64_encode($pass), [235], "the login");
            } else {
                throw new RuntimeException("The mail server offers no login method this sender supports (PLAIN or LOGIN).");
            }
        }

        // Envelope: who it is from and who it is to. This is for delivery and is separate from the From/To lines inside the message.
        smtp_cmd($fp, "MAIL FROM:<" . $from . ">", [250]);
        smtp_cmd($fp, "RCPT TO:<" . $to . ">", [250, 251], "the recipient");
        // DATA: the server now expects the message text, ending with a line containing only a dot.
        smtp_cmd($fp, "DATA", [354]);

        // Build the message headers. Domain is the part after @ in the From address (used in the Message-ID).
        $domain = substr($from, (int)strrpos($from, "@") + 1);
        $name = trim((string)config("mail_from_name", (string)config("app_name", "")));
        // From header: 'Display Name' <address>, quoted if plain ASCII, encoded if not.
        $from_header = $name !== ""
            ? (preg_match('/^[\x20-\x7e]*$/', $name) === 1
                ? '"' . str_replace(["\\", '"'], ["\\\\", '\\"'], preg_replace('/[\x00-\x1f\x7f]+/', " ", $name)) . '"'
                : mail_header_text($name)) . " <" . $from . ">"
            : $from;
        // Optional Reply-To (config mail_reply_to) so replies go somewhere you actually read.
        $reply_to = trim((string)config("mail_reply_to", ""));
        $extra = "";

        if ($reply_to !== "" && mail_address_ok($reply_to)) {
            $extra .= "Reply-To: " . $reply_to . "\r\n";
        }

        // List-Unsubscribe: mail apps show an Unsubscribe link, so people use it instead of reporting spam. Only accepted if it is a plain http(s) link.
        // Lets mail apps show an "unsubscribe" link, so people don't have to mark the message as spam
        if (preg_match('~^https?://[^\s<>"]+$~', $unsubscribe_url) === 1) {
            $extra .= "List-Unsubscribe: <" . $unsubscribe_url . ">\r\n";
        }

        // Normalise the body's line endings to CRLF, as SMTP requires.
        $text_body = str_replace("\n", "\r\n", str_replace(["\r\n", "\r"], "\n", $body));
        // The full message: headers, a blank line, then the body base64-encoded in 76-character lines.
        // Auto-Submitted tells other mail systems this is an automatic message (so auto-replies don't fire).
        $message = "From: " . $from_header . "\r\n"
            . "To: " . $to . "\r\n"
            . "Subject: " . mail_header_text(mb_substr($subject, 0, 150), 9) . "\r\n"
            . "Date: " . date("r") . "\r\n"
            . "Message-ID: <" . bin2hex(random_bytes(12)) . "@" . $domain . ">\r\n"
            . "MIME-Version: 1.0\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n"
            . "Auto-Submitted: auto-generated\r\n"
            . $extra
            . "\r\n"
            . chunk_split(base64_encode($text_body), 76, "\r\n");

        // Dot-stuffing: a body line starting with '.' would be mistaken for the end-of-message marker, so each gets an extra dot (the receiver removes it).
        // Dot-stuffing: a line starting with "." would otherwise end the message early
        $message = preg_replace('/^\./m', "..", $message) ?? $message;
        // Send the message plus the final '.' line, expect 250 (accepted for delivery), then say QUIT.
        smtp_cmd($fp, $message . ".", [250], "the message");
        @fwrite($fp, "QUIT\r\n");

        return ["ok" => true, "error" => ""];
    // Any problem above lands here and is returned as an error message.
    } catch (Throwable $e) {
        return ["ok" => false, "error" => $e->getMessage()];
    // finally: always close the connection, success or not.
    } finally {
        if (is_resource($fp)) {
            @fclose($fp);
        }
    }
}

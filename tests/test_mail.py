import re, os, sys, time, subprocess, requests, sqlite3, base64, html
sys.path.insert(0, os.path.dirname(__file__))
import fake_smtp
fake_smtp.start()
BASE = "http://127.0.0.1:8099"; SITE = os.environ["SITE"]; PRIV = SITE + "/collab_private"
DB = PRIV + "/data/app.sqlite"
res = []
def check(n, c, extra=""):
    res.append(bool(c)); print(("PASS  " if c else "FAIL  ") + n + (("  -> " + str(extra)) if (extra and not c) else ""))
def csrf(s, u):
    r = s.get(BASE + u); m = re.search(r'name="csrf" value="([a-f0-9]+)"', r.text); return (m.group(1) if m else None), r

def set_cfg(lines):
    p = PRIV + "/config.php"; s = open(p).read()
    s = re.sub(r"\n    // MAILTEST.*?// /MAILTEST", "", s, flags=re.S)
    s = s.replace("];", "    // MAILTEST\n" + lines + "\n    // /MAILTEST\n];") if lines else s
    open(p, "w").write(s)

def php(code):
    open(SITE + "/_t.php", "w").write('<?php define("PRIVATE_DIR", "%s"); require PRIVATE_DIR . "/src/app.php"; %s' % (PRIV, code))
    return subprocess.run(["php", SITE + "/_t.php"], capture_output=True, text=True).stdout.strip()

def cron():
    r = subprocess.run(["php", PRIV + "/notify_cron.php"], capture_output=True, text=True)
    return r.returncode, r.stdout

def body(m):
    return m["msg"].get_body(preferencelist=("plain",)).get_content()

BASECFG = '''    "smtp_host" => "127.0.0.1", "smtp_port" => %d, "smtp_encryption" => "%s", "smtp_user" => "mailer@example.com",
    "smtp_password" => "%s", "mail_from" => "app@example.com", "mail_from_name" => "music\\"Union\\" é", "smtp_verify_cert" => false,
    "notify_delay_minutes" => 0, "base_url" => "https://example.test/collab",'''
def cfg(port=2525, enc="none", pw="s3cret-pw", extra=""):
    set_cfg(BASECFG % (port, enc, pw) + extra)

# ---------------- sender ----------------
set_cfg("")
check("email off when not configured", php('echo email_enabled() ? "on" : "off";') == "off")
check("send refused cleanly when off", "not set up" in php('echo send_email("a@b.co","s","b")["error"];'))
cfg(2525, "none")
check("email on when configured", php('echo email_enabled() ? "on" : "off";') == "on")
fake_smtp.MSGS.clear()
out = php('$r = send_email("bob@example.com", "Héllo wörld ✓", "Line one\n.leading dot line\n\nünïcode ✓\nlast"); echo $r["ok"] ? "OK" : $r["error"];')
check("AUTH PLAIN over plain connection (loopback) sends", out == "OK", out)
m = fake_smtp.MSGS[-1] if fake_smtp.MSGS else None
check("server saw login and envelope", m and m["authed"] and m["from"] == "<app@example.com>" and m["rcpt"] == ["<bob@example.com>"])
check("subject decoded with accents", m and m["msg"]["Subject"] == "Héllo wörld ✓", m and m["msg"]["Subject"])
check("body survives dot-line and unicode", m and body(m).replace("\r\n", "\n").strip() == "Line one\n.leading dot line\n\nünïcode ✓\nlast", m and repr(body(m)))
check("from header has display name quoted", m and "app@example.com" in str(m["msg"]["From"]) and "Union" in str(m["msg"]["From"]), m and str(m["msg"]["From"]))
check("message has Date, Message-ID, auto-submitted", m and m["msg"]["Date"] and m["msg"]["Message-ID"].endswith("@example.com>") and m["msg"]["Auto-Submitted"] == "auto-generated")
out = php('$r = send_email("bob@example.com\r\nBcc: evil@x.com", "s", "b"); echo $r["ok"] ? "OK" : $r["error"];')
check("address with line break rejected (no header injection)", out != "OK" and "valid" in out, out)
n = len(fake_smtp.MSGS)
php('send_email("bob@example.com", "Sub\r\nBcc: evil@x.com", "b");')
m = fake_smtp.MSGS[-1]
check("line break in subject can't add a header", len(fake_smtp.MSGS) == n + 1 and m["msg"]["Bcc"] is None and "Bcc" in m["msg"]["Subject"] and "\n" not in str(m["msg"]["Subject"]).strip())
cfg(2525, "none", pw="wrong-password")
out = php('$r = send_email("bob@example.com", "s", "b"); echo $r["ok"] ? "OK" : $r["error"];')
check("wrong password reported clearly, password not leaked", "refused the login" in out and "wrong-password" not in out, out)
check("password never appears in protocol log", not any("wrong-password" in l or "s3cret" in l for l in fake_smtp.LOG))
fake_smtp.STATE["reject_rcpt"] = True; cfg(2525, "none")
out = php('$r = send_email("bob@example.com", "s", "b"); echo $r["error"];')
check("recipient refusal reported", "refused the recipient" in out and "550" in out, out)
fake_smtp.STATE["reject_rcpt"] = False
fake_smtp.STATE["fail_data"] = True
out = php('$r = send_email("bob@example.com", "s", "b"); echo $r["error"];')
check("rejection after DATA reported", "refused the message" in out, out)
fake_smtp.STATE["fail_data"] = False

cfg(2526, "starttls")
fake_smtp.MSGS.clear()
out = php('$r = send_email("bob@example.com", "tls", "b"); echo $r["ok"] ? "OK" : $r["error"];')
check("STARTTLS with self-signed cert works when verification is off", out == "OK" and fake_smtp.MSGS and fake_smtp.MSGS[-1]["tls"] and fake_smtp.MSGS[-1]["authed"], out)
set_cfg((BASECFG % (2526, "starttls", "s3cret-pw")).replace('"smtp_verify_cert" => false', '"smtp_verify_cert" => true'))
out = php('$r = send_email("bob@example.com", "tls", "b"); echo $r["ok"] ? "OK" : $r["error"];')
check("self-signed cert refused when verification is on, with advice", out != "OK" and "encrypted connection" in out, out)
cfg(2527, "ssl")
fake_smtp.MSGS.clear()
out = php('$r = send_email("bob@example.com", "ssl", "b"); echo $r["ok"] ? "OK" : $r["error"];')
check("implicit SSL (port 465 style) works", out == "OK" and fake_smtp.MSGS and fake_smtp.MSGS[-1]["tls"], out)
cfg(2525, "starttls")
out = php('$r = send_email("bob@example.com", "x", "b"); echo $r["ok"] ? "OK" : $r["error"];')
check("starttls requested but not offered -> clear error", "doesn't offer STARTTLS" in out, out)
cfg(1, "none")
out = php('$r = send_email("bob@example.com", "x", "b"); echo $r["ok"] ? "OK" : $r["error"];')
check("connection refused -> helpful error", "Could not connect" in out and "block outgoing mail" in out, out)
set_cfg((BASECFG % (2525, "none", "s3cret-pw")).replace('"127.0.0.1"', '"192.0.2.7"'))
t0 = time.time()
out = php('$r = send_email("bob@example.com", "x", "b"); echo $r["ok"] ? "OK" : $r["error"];')
check("password never sent unencrypted to a non-local host", "without encryption" in out and time.time() - t0 < 3, out)


# ---------------- Reply-To, List-Unsubscribe ----------------
cfg(2525, "none")
fake_smtp.MSGS.clear()
php('send_email("bob@example.com", "plain", "b");')
m = fake_smtp.MSGS[-1]
check("no Reply-To or List-Unsubscribe by default (test email)", m["msg"]["Reply-To"] is None and m["msg"]["List-Unsubscribe"] is None)
cfg(2525, "none", extra='\n    "mail_reply_to" => "help@example.com",')
php('send_email("bob@example.com", "rt", "b");')
check("Reply-To header when mail_reply_to is set", fake_smtp.MSGS[-1]["msg"]["Reply-To"] == "help@example.com")
cfg(2525, "none", extra='\n    "mail_reply_to" => "bad address\\r\\nBcc: x@y.z",')
php('send_email("bob@example.com", "rt2", "b");')
m = fake_smtp.MSGS[-1]
check("invalid mail_reply_to is ignored, no header injection", m["msg"]["Reply-To"] is None and m["msg"]["Bcc"] is None)
cfg(2525, "none")
php('send_email("bob@example.com", "u", "b", "https://example.test/collab/account.php");')
check("List-Unsubscribe header carries the link", fake_smtp.MSGS[-1]["msg"]["List-Unsubscribe"] == "<https://example.test/collab/account.php>")
php('send_email("bob@example.com", "u2", "b", "javascript:alert(1) <x>");')
check("unsafe unsubscribe value is dropped", fake_smtp.MSGS[-1]["msg"]["List-Unsubscribe"] is None)
php('send_email("bob@example.com", "u3", "b", "https://x.test/a\r\nBcc: z@z.z");')
check("unsubscribe value with line break is dropped", fake_smtp.MSGS[-1]["msg"]["List-Unsubscribe"] is None and fake_smtp.MSGS[-1]["msg"]["Bcc"] is None)
check("Auto-Submitted is still sent, Precedence is not", fake_smtp.MSGS[-1]["msg"]["Auto-Submitted"] == "auto-generated" and fake_smtp.MSGS[-1]["msg"]["Precedence"] is None)

# ---------------- accounts + digest ----------------
A, B = requests.Session(), requests.Session()
t, _ = csrf(A, "/setup.php")
A.post(BASE + "/setup.php", data={"csrf": t, "setup_code": "test-setup-code-1234567890", "display_name": "Alice", "email": "alice@example.com", "password": "correct horse 1", "confirm": "correct horse 1"})
t, _ = csrf(A, "/invites.php"); r = A.post(BASE + "/invites.php", data={"csrf": t, "action": "create", "email": "bob@example.com"})
link = re.search(r'value="(http[^"]+invite\.php\?token=[a-f0-9]+)"', r.text).group(1).replace("localhost", "127.0.0.1")
path = link[link.index("/invite.php"):]; t, _ = csrf(B, path)
B.post(BASE + "/invite.php", data={"csrf": t, "token": path.split("=")[1], "display_name": "Bob", "password": "correct horse 2", "confirm": "correct horse 2"})
t, _ = csrf(A, "/project_new.php"); r = A.post(BASE + "/project_new.php", data={"csrf": t, "title": "Mail Song", "note": ""})
pid = re.search(r"id=(\d+)", r.url).group(1)
t, r = csrf(A, f"/project.php?id={pid}"); bid = re.search(r'<option value="(\d+)">Bob', r.text).group(1)
A.post(BASE + f"/project.php?id={pid}", data={"csrf": t, "action": "add_member", "id": pid, "user_id": bid})
mp3 = b"ID3" + b"\x03\x00" + b"\x00" * 2000
def up(s, title):
    t, _ = csrf(s, f"/version_new.php?id={pid}")
    return s.post(BASE + f"/version_new.php?id={pid}", data={"csrf": t, "stage": "Demo", "title": title}, files={"audio": ("a.mp3", mp3)})
def lyr(s, text, base):
    t, _ = csrf(s, f"/lyrics_edit.php?id={pid}")
    s.post(BASE + f"/lyrics_edit.php?id={pid}", data={"csrf": t, "id": pid, "base": base, "body": text, "summary": "words"})
def digest():
    """run the digest the way cron does (the owner-page button was removed in 13c); returns the text it prints"""
    import subprocess
    return subprocess.run(["php", SITE + "/collab_private/notify_cron.php"], capture_output=True, text=True).stdout
def to(addr): return [x for x in fake_smtp.MSGS if x["rcpt"] == ["<%s>" % addr]]

cfg(2525, "none")
fake_smtp.MSGS.clear()
time.sleep(1.2)
up(A, "First take"); lyr(A, "Hello", 0)
code, outp = cron()
check("cron runs and exits 0", code == 0, outp)
check("Bob got exactly one email, Alice none", len(to("bob@example.com")) == 1 and len(to("alice@example.com")) == 0, [x["rcpt"] for x in fake_smtp.MSGS])
bm = to("bob@example.com")[0] if to("bob@example.com") else None
bb = body(bm) if bm else ""
check("email lists Alice's version and lyrics", "Alice added v1" in bb and "saved lyrics revision 1" in bb and "Mail Song" in bb, bb)
check("email has project link and account link", "https://example.test/collab/project.php?id=%s" % pid in bb and "https://example.test/collab/account.php" in bb, bb)
check("digest has List-Unsubscribe to the Account page", bm and bm["msg"]["List-Unsubscribe"] == "<https://example.test/collab/account.php>", bm and bm["msg"]["List-Unsubscribe"])
check("subject counts items", bm and "2 new things in 1 project" in str(bm["msg"]["Subject"]), bm and bm["msg"]["Subject"])
check("running again sends nothing", cron()[1].count("Nothing to send") == 1 and len(fake_smtp.MSGS) == 1)
time.sleep(1.2)
up(A, "Second take")
B.get(BASE + f"/project.php?id={pid}")
fake_smtp.MSGS.clear(); cron()
check("no email when Bob already looked at the project", len(fake_smtp.MSGS) == 0)
time.sleep(1.2)
up(A, "Third take")
fake_smtp.MSGS.clear(); cron()
bb = body(to("bob@example.com")[0]) if to("bob@example.com") else ""
check("only the new item is in the next email", "Third take" in bb and "Second take" not in bb and "First take" not in bb, bb)
# delay: fresh news waits
time.sleep(1.2)
up(A, "Fourth take")
cfg(2525, "none", extra='\n    "notify_delay_minutes" => 10,')
fake_smtp.MSGS.clear(); code, o = cron()
check("fresh news waits for the delay", len(fake_smtp.MSGS) == 0 and "Nothing to send" in o, o)
cfg(2525, "none")
# opt out
t, _ = csrf(B, "/account.php"); r = B.post(BASE + "/account.php", data={"csrf": t})
check("Bob can opt out on the Account page", "Saved." in r.text and "checked" not in re.search(r'<input type="checkbox" name="email_notify"[^>]*>', r.text).group(0))
fake_smtp.MSGS.clear(); cron()
check("opted-out person gets nothing", len(fake_smtp.MSGS) == 0)
t, _ = csrf(B, "/account.php"); r = B.post(BASE + "/account.php", data={"csrf": t, "email_notify": "1"})
check("opting back in is remembered", 'name="email_notify" value="1" checked' in B.get(BASE + "/account.php").text)
# paused project waits
t, r = csrf(A, f"/project.php?id={pid}")
A.post(BASE + f"/project.php?id={pid}", data={"csrf": t, "action": "pause", "id": pid, "until": "", "note": "break"})
fake_smtp.MSGS.clear(); cron()
check("paused project sends nothing", len(fake_smtp.MSGS) == 0)
t, r = csrf(A, f"/project.php?id={pid}")
A.post(BASE + f"/project.php?id={pid}", data={"csrf": t, "action": "resume", "id": pid})
fake_smtp.MSGS.clear(); cron()
check("after resuming, the waiting news is sent", len(to("bob@example.com")) == 1 and "Fourth take" in body(to("bob@example.com")[0]))
# failure retries
time.sleep(1.2)
up(A, "Fifth take")
fake_smtp.STATE["fail_data"] = True; fake_smtp.MSGS.clear()
code, o = cron()
check("failed send: exit code 1 and reason shown", code == 1 and "Could not email bob@example.com" in o, o)
err = open(SITE + "/collab_private/data/error.log").read() if os.path.exists(SITE + "/collab_private/data/error.log") else ""
check("failure is written to the error log without the password", "bob@example.com failed" in err and "s3cret" not in err, err[-300:])
fake_smtp.STATE["fail_data"] = False
code, o = cron()
check("next run retries and succeeds", code == 0 and len(to("bob@example.com")) == 1 and "Fifth take" in body(to("bob@example.com")[0]), o)
# disabled user
sqlite3.connect(DB).execute("UPDATE users SET disabled=1 WHERE email='bob@example.com'").connection.commit()
time.sleep(1.2); up(A, "Sixth take"); fake_smtp.MSGS.clear(); cron()
check("disabled account is not emailed", len(fake_smtp.MSGS) == 0)
sqlite3.connect(DB).execute("UPDATE users SET disabled=0 WHERE email='bob@example.com'").connection.commit()

# ---------------- owner page ----------------
r = A.get(BASE + "/email.php")
check("owner sees email page, set up, no password shown", r.status_code == 200 and "set up" in r.text and "s3cret" not in r.text and "password set: yes" in r.text)
check("nav has Email for owner and Account for all", 'href="email.php"' in r.text and 'href="account.php"' in B.get(BASE + "/index.php").text and 'href="email.php"' not in B.get(BASE + "/index.php").text)
check("member gets 403 on email page", B.get(BASE + "/email.php").status_code == 403)
t, _ = csrf(A, "/email.php"); fake_smtp.MSGS.clear()
r = A.post(BASE + "/email.php", data={"csrf": t, "action": "test", "to": "alice@example.com"})
check("test button sends to the owner's own address", "Test email sent to alice@example.com" in r.text and len(to("alice@example.com")) == 1, r.text[:300])
t, _ = csrf(A, "/email.php"); fake_smtp.MSGS.clear()
r = A.post(BASE + "/email.php", data={"csrf": t, "action": "test", "to": "someone@else.example"})
check("test can go to a typed address", "Test email sent to someone@else.example" in r.text and len(to("someone@else.example")) == 1 and len(to("alice@example.com")) == 0, r.text[:200])
t, _ = csrf(A, "/email.php"); r = A.post(BASE + "/email.php", data={"csrf": t, "action": "test", "to": "not an address"})
check("a bad address sends nothing", "doesn't look like an email address" in __import__('html').unescape(r.text) and not fake_smtp.MSGS[1:] , r.text[:200])
pg = A.get(BASE + "/email.php").text
check("page: box prefilled with the owner's address, 'email people now' button gone, mail_from explained", 'name="to" value="alice@example.com"' in pg and "email people now" not in pg and "Check for news" not in pg and "verified address" in pg)
fake_smtp.STATE["reject_rcpt"] = True
t, _ = csrf(A, "/email.php"); r = A.post(BASE + "/email.php", data={"csrf": t, "action": "test", "to": "alice@example.com"})
fake_smtp.STATE["reject_rcpt"] = False
check("test failure shows the server's reason", "The test failed" in r.text and "550" in r.text)
fake_smtp.STATE["reject_rcpt"] = False
time.sleep(1.2); up(A, "Seventh take"); fake_smtp.MSGS.clear()
out = digest()
check("the digest (cron path) emails people and reports", "Emailed bob@example.com" in out and len(to("bob@example.com")) == 1, out)
r = requests.post(BASE + "/email.php", data={"action": "test"}, allow_redirects=False)
check("email page needs login", r.status_code in (302, 303))
r = A.post(BASE + "/email.php", data={"action": "test"})
check("email page POST without CSRF is refused", r.status_code in (400, 403))
set_cfg("")
check("email page with email off explains how to turn it on", "Email is <strong>off</strong>" in A.get(BASE + "/email.php").text)
r = subprocess.run(["php", "-r", 'echo "x";'], capture_output=True)
print(); print(sum(res), "/", len(res), "checks passed")

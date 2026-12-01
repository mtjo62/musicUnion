import socket, ssl, threading, base64, email
from email import policy
MSGS = []          # parsed messages
LOG = []           # protocol lines received (passwords masked)
STATE = {"reject_auth": False, "reject_rcpt": False, "fail_data": False}
USER, PASS = "mailer@example.com", "s3cret-pw"

def handle(conn, tls_ctx, implicit, offer_starttls):
    f = conn.makefile("rwb", buffering=0)
    def send(s): conn.sendall((s + "\r\n").encode())
    def readline():
        return conn.recv_line() if False else f.readline().decode(errors="replace").rstrip("\r\n")
    try:
        send("220 fake ESMTP")
        mail_from = None; rcpts = []; authed = False
        while True:
            line = f.readline()
            if not line: return
            line = line.decode(errors="replace").rstrip("\r\n")
            up = line.upper()
            LOG.append("AUTH ***" if up.startswith("AUTH") else line[:100])
            if up.startswith("EHLO"):
                caps = ["250-fake", "250-AUTH PLAIN LOGIN"]
                if offer_starttls and not isinstance(conn, ssl.SSLSocket): caps.append("250-STARTTLS")
                caps.append("250 8BITMIME")
                send("\r\n".join(caps))
            elif up == "STARTTLS":
                send("220 go ahead")
                conn = tls_ctx.wrap_socket(conn, server_side=True)
                f = conn.makefile("rwb", buffering=0)
                def send(s, conn=conn): conn.sendall((s + "\r\n").encode())
            elif up.startswith("AUTH PLAIN"):
                parts = base64.b64decode(line.split(" ", 2)[2]).split(b"\0")
                ok = parts[1].decode() == USER and parts[2].decode() == PASS and not STATE["reject_auth"]
                authed = ok
                send("235 ok" if ok else "535 5.7.8 bad credentials")
            elif up == "AUTH LOGIN":
                send("334 VXNlcm5hbWU6"); u = base64.b64decode(f.readline()).decode()
                send("334 UGFzc3dvcmQ6"); p = base64.b64decode(f.readline()).decode()
                ok = u == USER and p == PASS and not STATE["reject_auth"]; authed = ok
                send("235 ok" if ok else "535 bad")
            elif up.startswith("MAIL FROM:"):
                mail_from = line[10:]; send("250 ok")
            elif up.startswith("RCPT TO:"):
                if STATE["reject_rcpt"]: send("550 no such user")
                else: rcpts.append(line[8:]); send("250 ok")
            elif up == "DATA":
                send("354 end with .")
                data = b""
                while True:
                    l = f.readline()
                    if l == b".\r\n": break
                    if l.startswith(b".."): l = l[1:]
                    data += l
                if STATE["fail_data"]: send("554 rejected as spam"); continue
                m = email.message_from_bytes(data, policy=policy.default)
                MSGS.append({"from": mail_from, "rcpt": rcpts[:], "msg": m, "authed": authed, "tls": isinstance(conn, ssl.SSLSocket), "raw": data})
                rcpts = []
                send("250 queued")
            elif up == "QUIT":
                send("221 bye"); return
            else:
                send("250 ok")
    except Exception as e:
        LOG.append("ERR " + repr(e))
    finally:
        try: conn.close()
        except Exception: pass

def _cert():
    # A throwaway self-signed certificate for the TLS test ports, made once with openssl (needs the openssl command).
    import os, subprocess, tempfile
    d = os.path.join(os.environ.get("TMPD", tempfile.gettempdir()), "musicunion-test-cert")
    c, k = os.path.join(d, "c.pem"), os.path.join(d, "k.pem")
    if not (os.path.exists(c) and os.path.exists(k)):
        os.makedirs(d, exist_ok=True)
        subprocess.run(["openssl", "req", "-x509", "-newkey", "rsa:2048", "-nodes", "-keyout", k, "-out", c, "-days", "30", "-subj", "/CN=127.0.0.1"], check=True, capture_output=True)
    return c, k

def serve(port, implicit=False, starttls=False):
    ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER); ctx.load_cert_chain(*_cert())
    s = socket.socket(); s.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1); s.bind(("127.0.0.1", port)); s.listen(5)
    def loop():
        while True:
            c, _ = s.accept()
            if implicit: c = ctx.wrap_socket(c, server_side=True)
            threading.Thread(target=handle, args=(c, ctx, implicit, starttls), daemon=True).start()
    threading.Thread(target=loop, daemon=True).start()

def start():
    serve(2525); serve(2526, starttls=True); serve(2527, implicit=True)

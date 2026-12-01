import re, io, wave, os, struct, requests, html, time, sqlite3

BASE = "http://127.0.0.1:8099"
SITE = os.environ["SITE"]
CONF = os.path.join(SITE, "collab_private/config.php")
results = []
def check(name, cond, extra=""):
    results.append(cond)
    print(("PASS  " if cond else "FAIL  ") + name + (("  -> " + str(extra)) if (extra and not cond) else ""))

def csrf(sess, url):
    r = sess.get(BASE + url)
    m = re.search(r'name="csrf" value="([a-f0-9]+)"', r.text)
    return (m.group(1) if m else None), r

def make_wav(seconds):
    b = io.BytesIO()
    with wave.open(b, "wb") as w:
        w.setnchannels(1); w.setsampwidth(2); w.setframerate(44100)
        w.writeframes(struct.pack("<h", 1000) * (44100 * seconds))
    return b.getvalue()

def set_config(extra):
    src = open(CONF).read()
    src = re.sub(r'\n    // TEST-EXTRA-BEGIN.*?// TEST-EXTRA-END', "", src, flags=re.S)
    src = src.replace("\n];", "\n    // TEST-EXTRA-BEGIN\n" + extra + "\n    // TEST-EXTRA-END\n];")
    open(CONF, "w").write(src)

wav = make_wav(3); flac = b"fLaC" + b"\0" * 500; mp3 = b"ID3\x03\x00" + b"\0" * 500
A = requests.Session()
t, _ = csrf(A, "/setup.php")
A.post(BASE + "/setup.php", data={"csrf": t, "setup_code": "test-setup-code-1234567890", "display_name": "Alice", "email": "alice@example.com", "password": "correct horse 1", "confirm": "correct horse 1"})
t, _ = csrf(A, "/project_new.php")
r = A.post(BASE + "/project_new.php", data={"csrf": t, "title": "Fmt Song", "note": ""})
pid = re.search(r"project\.php\?id=(\d+)", r.url).group(1)

def up(name, content, **kw):
    t, _ = csrf(A, f"/version_new.php?id={pid}")
    d = {"csrf": t, "stage": "Demo"}; d.update(kw)
    return html.unescape(A.post(BASE + f"/version_new.php?id={pid}", data=d, files={"audio": (name, content)}).text)

# default: everything allowed, with the FLAC tip
r = A.get(BASE + f"/version_new.php?id={pid}").text
check("default: hint lists WAV, MP3 and FLAC", "WAV, MP3 and FLAC, up to" in r)
check("default: FLAC tip shown", "FLAC is lossless like WAV" in r)
check("default: accept attribute has all three", 'accept=".wav,.mp3,.flac"' in r)
check("default: WAV upload accepted", "Version uploaded." in up("old.wav", wav))
r = A.get(BASE + f"/project.php?id={pid}").text
wav_vid = re.search(r'audio\.php\?id=(\d+)"', r).group(1)

# restrict to MP3 and FLAC
set_config('    "allowed_formats" => ["mp3", "flac"],')
r = A.get(BASE + f"/version_new.php?id={pid}").text
check("restricted: hint lists MP3 and FLAC only", "MP3 and FLAC, up to" in r and "WAV, MP3" not in r)
check("restricted: says WAV isn't accepted and points to conversion", "WAV isn't accepted here" in r and "Convert to FLAC" in r)
check("restricted: FLAC tip hidden", "FLAC is lossless like WAV" not in r)
check("restricted: accept attribute narrowed", 'accept=".mp3,.flac"' in r)
t = up("new.wav", wav)
check("restricted: WAV refused with an export hint", "WAV files aren't accepted on this server" in t and "Convert to MP3 and FLAC first" in t and "about half the size" in t and "24-bit" in t, t[:400])
t = up("renamed.flac", wav)
check("restricted: WAV renamed .flac still refused (magic bytes)", "doesn't look like a real .flac" in t)
t = up("tool.php", wav)
check("restricted: other extensions get the short list", "Only MP3 and FLAC files are accepted here." in t)
check("restricted: FLAC accepted", "Version uploaded." in up("a.flac", flac))
check("restricted: MP3 accepted", "Version uploaded." in up("a.mp3", mp3))
r = A.get(BASE + f"/audio.php?id={wav_vid}")
check("restricted: the WAV uploaded earlier still plays", r.status_code == 200 and r.content == wav)
check("restricted: ...and downloads", A.get(BASE + f"/audio.php?id={wav_vid}&dl=1").status_code == 200)

# lossless only
set_config('    "allowed_formats" => ["flac"],')
r = A.get(BASE + f"/version_new.php?id={pid}").text
t = up("b.mp3", mp3)
check("flac-only: hint says FLAC", "FLAC, up to" in r)
check("flac-only: MP3 refused", "MP3 files aren't accepted on this server" in t and "Convert to FLAC first" in t, t[:300])
check("flac-only: FLAC accepted", "Version uploaded." in up("b.flac", flac))

# bad settings fall back to everything
for label, extra in (("unknown names", '    "allowed_formats" => ["ogg", "aac"],'),
                     ("empty list", '    "allowed_formats" => [],'),
                     ("mixed case", '    "allowed_formats" => ["WAV", "Flac"],')):
    set_config(extra)
    t = up("fall.wav", wav)
    if label == "mixed case":
        check("config: mixed case is understood (WAV and FLAC allowed, MP3 refused)", "Version uploaded." in t and "MP3 files aren't accepted" in up("m.mp3", mp3))
    else:
        check(f"config: {label} -> everything allowed", "Version uploaded." in t, t[:200])

# a plain comma-separated string works too
set_config('    "allowed_formats" => "mp3, FLAC",')
t = up("s.wav", wav)
check("config: a comma-separated string is understood (WAV refused, FLAC fine)", "WAV files aren't accepted on this server" in t and "Version uploaded." in up("s.flac", flac), t[:200])

# default project limit
set_config('    "default_project_limit_mb" => 250,')
t, _ = csrf(A, "/project_new.php")
r = A.post(BASE + "/project_new.php", data={"csrf": t, "title": "Defaulted", "note": ""})
check("default_project_limit_mb applies to new projects", 'name="storage_limit_mb" value="250"' in r.text and "of 250 MB" in r.text, re.sub(r"\s+", " ", r.text)[:300])
set_config('    "default_project_limit_mb" => 0,')
t, _ = csrf(A, "/project_new.php")
r = A.post(BASE + "/project_new.php", data={"csrf": t, "title": "Not defaulted", "note": ""})
check("default 0 means no limit", 'name="storage_limit_mb" value=""' in r.text)

# =====================  per-project formats  =====================
def invite_bob():
    t, _ = csrf(A, "/invites.php")
    r = A.post(BASE + "/invites.php", data={"csrf": t, "action": "create", "email": "bob@example.com"})
    link = re.search(r'value="(http[^"]+invite\.php\?token=[a-f0-9]+)"', r.text).group(1).replace("localhost", "127.0.0.1")
    path = link[link.index("/invite.php"):]
    B = requests.Session()
    t, _ = csrf(B, path)
    B.post(BASE + "/invite.php", data={"csrf": t, "token": path.split("=")[1], "display_name": "Bob", "password": "correct horse 2", "confirm": "correct horse 2"})
    return B

B = invite_bob()

def new_project(title):
    t, _ = csrf(A, "/project_new.php")
    r = A.post(BASE + "/project_new.php", data={"csrf": t, "title": title, "note": ""})
    return re.search(r"project\.php\?id=(\d+)", r.url).group(1)

def up_to(sess, p, name, content):
    t, _ = csrf(sess, f"/version_new.php?id={p}")
    return html.unescape(sess.post(BASE + f"/version_new.php?id={p}", data={"csrf": t, "stage": "Demo"}, files={"audio": (name, content)}).text)

def set_formats(sess, p, formats):
    t, _ = csrf(sess, f"/project.php?id={p}")
    return sess.post(BASE + f"/project.php?id={p}", data={"csrf": t, "action": "set_formats", "id": p, "formats[]": formats})

def boxes(page):
    return {m.group(1): bool(m.group(2)) for m in re.finditer(r'name="formats\[\]" value="(\w+)"( checked)?', page)}

# site allows everything; new projects start on MP3 + FLAC
set_config('    "default_project_formats" => ["mp3", "flac"],')
p1 = new_project("TikTok clips")
r = A.get(BASE + f"/project.php?id={p1}").text
check("per-project: new project starts on the default (MP3, FLAC)", "New uploads accepted here: MP3 and FLAC." in r)
check("per-project: creator form shows all site formats, WAV unticked", boxes(r) == {"wav": False, "mp3": True, "flac": True}, boxes(r))
t = up_to(A, p1, "clip.wav", wav)
check("per-project: WAV refused, message names the project creator's choice", "aren't accepted in this project" in t and "chose MP3 and FLAC" in t and "ask the creator to allow WAV" in t, t[:300])
check("per-project: ...and it is not the server-wide message", "on this server" not in t)
check("per-project: upload page lists the project's formats", "MP3 and FLAC, up to" in A.get(BASE + f"/version_new.php?id={p1}").text)

# the creator turns WAV on for this project only
rr = set_formats(A, p1, ["wav", "mp3", "flac"])
check("per-project: creator allows WAV", "now accepts WAV, MP3 and FLAC" in html.unescape(rr.text))
check("per-project: WAV upload now accepted", "Version uploaded." in up_to(A, p1, "clip.wav", wav))
check("per-project: ticked boxes reflect the saved choice", boxes(A.get(BASE + f"/project.php?id={p1}").text) == {"wav": True, "mp3": True, "flac": True})
r = A.get(BASE + f"/version_new.php?id={p1}").text
check("per-project: FLAC tip returns once WAV is allowed", "FLAC is lossless like WAV" in r)

# another project is unaffected
check("per-project: the earlier project still refuses WAV", "aren't accepted in this project" in up_to(A, pid, "z.wav", wav))

# members: Bob joins p1 but cannot change formats
t, r = csrf(A, f"/project.php?id={p1}")
bob_id = re.search(r'<option value="(\d+)">Bob', r.text).group(1)
A.post(BASE + f"/project.php?id={p1}", data={"csrf": t, "action": "add_member", "id": p1, "user_id": bob_id})
rb = B.get(BASE + f"/project.php?id={p1}")
check("per-project: member sees what's accepted but no format form", "New uploads accepted here: WAV, MP3 and FLAC." in rb.text and 'name="formats[]"' not in rb.text)
rr = set_formats(B, p1, ["flac"])
check("per-project: non-creator can't change formats (403)", rr.status_code == 403)
check("per-project: ...and nothing changed", boxes(A.get(BASE + f"/project.php?id={p1}").text) == {"wav": True, "mp3": True, "flac": True})
check("per-project: Bob can upload what the project accepts", "Version uploaded." in up_to(B, p1, "bob.wav", wav))

# validation
rr = A.post(BASE + f"/project.php?id={p1}", data={"csrf": csrf(A, f"/project.php?id={p1}")[0], "action": "set_formats", "id": p1})
check("per-project: no box ticked -> asked to choose one", "Choose at least one format" in rr.text)
rr = set_formats(A, p1, ["ogg", "exe"])
check("per-project: unknown names alone -> asked to choose one", "Choose at least one format" in rr.text)
rr = set_formats(A, p1, ["ogg", "flac", "../etc"])
check("per-project: unknown names are ignored, valid ones kept", "now accepts FLAC for new uploads" in html.unescape(rr.text))
rr = A.post(BASE + f"/project.php?id={p1}", data={"action": "set_formats", "id": p1, "formats[]": ["wav"]})
check("per-project: missing CSRF -> 403", rr.status_code == 403)
db = sqlite3.connect(os.path.join(SITE, "collab_private/data/app.sqlite"))
check("per-project: stored as a plain list", db.execute("SELECT allowed_formats FROM projects WHERE id=?", (p1,)).fetchone()[0] == "flac")
db.close()

# the default is followed by projects that never chose; explicit choices are not
set_config('    "default_project_formats" => ["flac"],')
t = up_to(A, pid, "never-chose.mp3", mp3)
check("per-project: an untouched project follows a changed default", "aren't accepted in this project" in t and "chose FLAC" in t, t[:300])
set_formats(A, p1, ["mp3"])
check("per-project: an explicit choice ignores the default", "Version uploaded." in up_to(A, p1, "m.mp3", mp3))

# the site list is the ceiling
set_config('    "allowed_formats" => ["mp3", "flac"],\n    "default_project_formats" => ["wav", "flac"],')
p2 = new_project("Strict host")
r = A.get(BASE + f"/project.php?id={p2}").text
check("ceiling: default is cut down to what the site allows (FLAC)", "New uploads accepted here: FLAC." in r)
check("ceiling: form offers only the site's formats and says why", boxes(r) == {"mp3": False, "flac": True} and "does not accept WAV at all" in r, boxes(r))
t = up_to(A, p2, "w.wav", wav)
check("ceiling: WAV gets the server-wide message, not the project one", "aren't accepted on this server" in t and "in this project" not in t)
rr = A.post(BASE + f"/project.php?id={p2}", data={"csrf": csrf(A, f"/project.php?id={p2}")[0], "action": "set_formats", "id": p2, "formats[]": ["wav"]})
check("ceiling: a creator can't tick WAV by posting it anyway", "Choose at least one format" in rr.text)
# project chose WAV-only while the site allowed it, then the host switched WAV off
set_config('    "allowed_formats" => ["wav", "mp3", "flac"],')
p3 = new_project("Wav only")
set_formats(A, p3, ["wav"])
check("ceiling: WAV-only project accepts WAV", "Version uploaded." in up_to(A, p3, "w.wav", wav))
set_config('    "allowed_formats" => ["mp3", "flac"],')
r = A.get(BASE + f"/project.php?id={p3}").text
check("ceiling: no overlap -> falls back to the site list so uploads aren't impossible", "New uploads accepted here: MP3 and FLAC." in r)
check("ceiling: ...and an MP3 upload works", "Version uploaded." in up_to(A, p3, "x.mp3", mp3))
check("ceiling: the WAV uploaded earlier still plays", A.get(BASE + f"/audio.php?id={re.findall(r'audio.php.id=(\d+)', A.get(BASE + f'/project.php?id={p3}').text)[-1]}").status_code == 200)

# a non-existent project can't be given formats
rr = A.post(BASE + "/project.php?id=9999", data={"csrf": csrf(A, f"/project.php?id={p3}")[0], "action": "set_formats", "id": "9999", "formats[]": ["flac"]})
check("per-project: unknown project -> 404", rr.status_code == 404)


print(); print(f"{sum(results)}/{len(results)} checks passed")

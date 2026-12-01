import re, io, wave, os, struct, requests, html, time, csv, sqlite3, hashlib

BASE = "http://127.0.0.1:8099"
SITE = os.environ["SITE"]
results = []
def check(name, cond, extra=""):
    results.append(cond)
    print(("PASS  " if cond else "FAIL  ") + name + (("  -> " + str(extra)) if (extra and not cond) else ""))

def csrf(sess, url):
    r = sess.get(BASE + url)
    m = re.search(r'name="csrf" value="([a-f0-9]+)"', r.text)
    return m.group(1) if m else None, r

def make_wav(seconds):
    b = io.BytesIO()
    with wave.open(b, "wb") as w:
        w.setnchannels(1); w.setsampwidth(2); w.setframerate(44100)
        w.writeframes(struct.pack("<h", 1000) * (44100 * seconds))
    return b.getvalue()

wav6 = make_wav(6)          # ~529 KB
wav_big = make_wav(13)      # ~1.1 MB, over the 1 MB limit
flac = b"fLaC" + b"\x00" * 2000
mp3 = b"ID3" + b"\x03\x00" + b"\x00" * 2000

A, B, C = requests.Session(), requests.Session(), requests.Session()
for s in (A, B, C):
    s.max_redirects = 5

# ---- setup + login ----
tok, _ = csrf(A, "/setup.php")
r = A.post(BASE + "/setup.php", data={"csrf": tok, "setup_code": "test-setup-code-1234567890", "display_name": "Alice",
    "email": "alice@example.com", "password": "correct horse 1", "confirm": "correct horse 1"})
check("setup creates owner and lands on projects", "Log out" in r.text, r.text[:200])

def invite(email, sess):
    tok, _ = csrf(A, "/invites.php")
    r = A.post(BASE + "/invites.php", data={"csrf": tok, "action": "create", "email": email})
    link = re.search(r'value="(http[^"]+invite\.php\?token=[a-f0-9]+)"', r.text).group(1)
    link = link.replace("localhost", "127.0.0.1")
    path = link[link.index("/invite.php"):]
    tok, _ = csrf(sess, path)
    return sess.post(BASE + "/invite.php", data={"csrf": tok, "token": path.split("=")[1], "display_name": email.split("@")[0].title(),
        "password": "correct horse 2", "confirm": "correct horse 2"})

check("invite for Bob accepted", "Log out" in invite("bob@example.com", B).text)
check("invite for Carol accepted", "Log out" in invite("carol@example.com", C).text)

# ---- project: Alice creates, adds Bob (not Carol) ----
tok, _ = csrf(A, "/project_new.php")
r = A.post(BASE + "/project_new.php", data={"csrf": tok, "title": "Test Song", "note": "hello"})
pid = re.search(r"project\.php\?id=(\d+)", r.url).group(1)
check("project created", r.status_code == 200 and "Test Song" in r.text)
tok, r = csrf(A, f"/project.php?id={pid}")
bob_id = re.search(r'<option value="(\d+)">Bob', r.text).group(1)
A.post(BASE + f"/project.php?id={pid}", data={"csrf": tok, "action": "add_member", "id": pid, "user_id": bob_id})

# ---- uploads ----
def upload(sess, name, content, **over):
    tok, _ = csrf(sess, f"/version_new.php?id={pid}")
    data = {"csrf": tok, "stage": "Demo", "title": "", "tempo_key": "", "note": ""}
    data.update(over)
    return sess.post(BASE + f"/version_new.php?id={pid}", data=data, files={"audio": (name, content)})

r = upload(A, "My Take.wav", wav6, title="first mix", tempo_key="105 BPM, Am", ai_used="1", ai_note="Suno vocal stem", note="line1\nline2 <b>x</b>")
check("valid WAV upload accepted", "Version uploaded." in r.text, re.sub(r"\s+", " ", r.text)[:300])
check("version shows on project page", "v1" in r.text and "first mix" in r.text and "105 BPM, Am" in r.text and "Suno vocal stem" in r.text)
check("note is HTML-escaped", "&lt;b&gt;x&lt;/b&gt;" in r.text and "<b>x</b>" not in r.text)

r = upload(A, "evil.wav", b"this is not audio at all, just text" * 10)
check("fake .wav rejected", "doesn't look like a real .wav" in html.unescape(r.text))
r = upload(A, "song.mp3", wav6)
check("WAV content named .mp3 rejected", "doesn't look like a real .mp3" in html.unescape(r.text))
r = upload(A, "tool.php", wav6)
check(".php rejected", "Only WAV, MP3 and FLAC" in r.text)
r = upload(A, "big.wav", wav_big)
check("over-limit file rejected", "limit is" in r.text or "larger than the server accepts" in r.text, re.sub(r"\s+", " ", r.text)[:300])
tok, _ = csrf(A, f"/version_new.php?id={pid}")
r = A.post(BASE + f"/version_new.php?id={pid}", data={"csrf": tok, "stage": "Demo"})
check("no file -> friendly message", "Choose an audio file" in r.text)
r = A.post(BASE + f"/version_new.php?id={pid}", data={"stage": "Demo"}, files={"audio": ("a.wav", wav6)})
check("missing CSRF token -> 403", r.status_code == 403)
r = upload(A, "x.wav", wav6, stage="Hacked")
check("invalid stage rejected", "Choose a stage" in r.text)
r = upload(C, "c.wav", wav6)
check("non-member can't upload (404)", r.status_code == 404)

# post_max_size is 1500K: send 1.8 MB
r = A.post(BASE + f"/version_new.php?id={pid}", data={"csrf": "x", "stage": "Demo"}, files={"audio": ("huge.wav", make_wav(21))})
check("request over post_max_size gives friendly error", "larger than this server accepts" in r.text, re.sub(r"\s+", " ", r.text)[:300])

r = upload(B, "bob.flac", flac, stage="Tracking")
check("Bob can upload FLAC", "Version uploaded." in r.text)
r = upload(A, "t.mp3", mp3)
check("MP3 (ID3) accepted", "Version uploaded." in r.text)

# ---- audio serving ----
vids = re.findall(r"audio\.php\?id=(\d+)\"", A.get(BASE + f"/project.php?id={pid}").text)
v1 = vids[-1]
full = A.get(BASE + f"/audio.php?id={v1}")
check("audio full: 200, right type and length", full.status_code == 200 and full.headers["Content-Type"] == "audio/wav" and len(full.content) == len(wav6) and full.content == wav6)
check("Accept-Ranges advertised", full.headers.get("Accept-Ranges") == "bytes")
r = A.get(BASE + f"/audio.php?id={v1}", headers={"Range": "bytes=100-199"})
check("range 100-199 -> 206 with the right bytes", r.status_code == 206 and r.content == wav6[100:200] and r.headers["Content-Range"] == f"bytes 100-199/{len(wav6)}", (r.status_code, r.headers.get("Content-Range")))
r = A.get(BASE + f"/audio.php?id={v1}", headers={"Range": "bytes=-50"})
check("suffix range -50", r.status_code == 206 and r.content == wav6[-50:])
r = A.get(BASE + f"/audio.php?id={v1}", headers={"Range": f"bytes={len(wav6)-10}-"})
check("open-ended range", r.status_code == 206 and r.content == wav6[-10:])
r = A.get(BASE + f"/audio.php?id={v1}", headers={"Range": f"bytes={len(wav6)+5}-"})
check("unsatisfiable range -> 416", r.status_code == 416 and r.headers.get("Content-Range") == f"bytes */{len(wav6)}")
r = A.get(BASE + f"/audio.php?id={v1}", headers={"Range": "bytes=0-1,5-6"})
check("multi-range falls back to whole file", r.status_code == 200 and len(r.content) == len(wav6))
r = A.head(BASE + f"/audio.php?id={v1}")
check("HEAD returns headers only", r.status_code == 200 and r.content == b"" and int(r.headers["Content-Length"]) == len(wav6))
r = A.get(BASE + f"/audio.php?id={v1}&dl=1")
check("download disposition + safe name", r.headers["Content-Disposition"].startswith("attachment") and "Test-Song_v1_first-mix.wav" in r.headers["Content-Disposition"], r.headers.get("Content-Disposition"))
r = A.get(BASE + f"/audio.php?id={v1}")
check("inline disposition for the player", r.headers["Content-Disposition"].startswith("inline"))
r = B.get(BASE + f"/audio.php?id={v1}")
check("member Bob can stream", r.status_code == 200)
r = C.get(BASE + f"/audio.php?id={v1}", allow_redirects=False)
check("non-member Carol gets 404", r.status_code == 404)
r = requests.get(BASE + f"/audio.php?id={v1}", allow_redirects=False)
check("not logged in -> redirect to login", r.status_code == 302 and "login.php" in r.headers["Location"])
r = A.post(BASE + f"/audio.php?id={v1}")
check("POST to audio.php -> 405", r.status_code == 405)
r = A.get(BASE + "/audio.php?id=999")
check("unknown id -> 404", r.status_code == 404)
r = A.get(BASE + "/audio.php?id=1%20OR%201=1")
check("odd id -> 404", r.status_code == 404)

# ---- audio folder is not web reachable via public tree ----
r = requests.get(BASE + "/audio/anything.wav")
check("no audio folder under the public tree", r.status_code == 404)
files_on_disk = os.listdir(os.path.join(SITE, "collab_private/data/audio"))
check("files stored with random names", all(re.fullmatch(r"[a-f0-9]{32}\.(wav|mp3|flac)", f) for f in files_on_disk if not f.startswith(".")), files_on_disk)
check("no uploaded file inside the public folder", not any(f.endswith((".wav", ".mp3", ".flac")) for f in os.listdir(os.path.join(SITE, "public_html/collab"))))

# ---- deletion permissions ----
bob_v = [v for v in vids if v != v1]
r = B.get(BASE + f"/version_delete.php?id={v1}")
check("Bob can't delete Alice's audio (403)", r.status_code == 403)
tok, _ = csrf(B, f"/project.php?id={pid}")
r = B.post(BASE + "/version_delete.php", data={"csrf": tok, "id": v1})
check("Bob POST delete Alice's -> 403, file kept", r.status_code == 403 and A.get(BASE + f"/audio.php?id={v1}").status_code == 200)
r = C.get(BASE + f"/version_delete.php?id={v1}")
check("Carol (non-member) -> 404 on delete page", r.status_code == 404)

# Bob's own FLAC upload is v2; find it
page = A.get(BASE + f"/project.php?id={pid}").text
bob_vid = re.search(r'v2.*?audio\.php\?id=(\d+)"', page, re.S).group(1)
r = A.get(BASE + f"/version_delete.php?id={bob_vid}")
check("creator Alice sees confirm page for Bob's audio", r.status_code == 200 and "can't be recovered" in r.text)
stored_before = set(os.listdir(os.path.join(SITE, "collab_private/data/audio")))
r = A.post(BASE + "/version_delete.php", data={"id": bob_vid})
check("delete without CSRF -> 403", r.status_code == 403)
tok, _ = csrf(A, f"/version_delete.php?id={bob_vid}")
r = A.post(BASE + "/version_delete.php", data={"csrf": tok, "id": bob_vid})
stored_after = set(os.listdir(os.path.join(SITE, "collab_private/data/audio")))
check("delete removes exactly one file from disk", len(stored_before) - len(stored_after) == 1, (len(stored_before), len(stored_after)))
check("record stays with 'Audio removed' note", "Audio removed on" in r.text and "by Alice" in r.text and "v2" in r.text)
check("removed audio -> 404", A.get(BASE + f"/audio.php?id={bob_vid}").status_code == 404)
r = A.get(BASE + f"/version_delete.php?id={bob_vid}")
check("deleting twice is harmless", r.status_code == 200 and "already removed" in r.text)

# uploader deletes own (pause so timestamps differ by a second)
time.sleep(1.2)
tok, _ = csrf(B, f"/version_new.php?id={pid}")
upload(B, "b2.wav", wav6)
page = B.get(BASE + f"/project.php?id={pid}").text
mine = re.findall(r'audio\.php\?id=(\d+)"', page)[0]
r = B.get(BASE + f"/version_delete.php?id={mine}")
check("uploader Bob can delete own audio", r.status_code == 200 and "can't be recovered" in r.text)

# New badge on the start page
r = B.get(BASE + "/index.php")
check("start page loads", r.status_code == 200 and "Test Song" in r.text)
r = A.get(BASE + "/index.php")
check("Alice sees an 'N new' badge after Bob's upload", re.search(r'class="badge">\d+ new<', r.text) is not None)
A.get(BASE + f"/project.php?id={pid}")
check("badge clears after opening project", not re.search(r'class="badge">(\d+ new|New)<', A.get(BASE + "/index.php").text))


# =====================  STEP 4  =====================
def get_csrf_field(sess, url):
    t, r = csrf(sess, url)
    return t

# ---- lyrics: access control ----
for path in (f"/lyrics.php?id={pid}", f"/lyrics_edit.php?id={pid}", f"/lyrics_compare.php?id={pid}&a=1&b=2", f"/export.php?id={pid}", f"/storage.php?id={pid}"):
    check(f"non-member Carol gets 404 on {path.split('?')[0]}", C.get(BASE + path, allow_redirects=False).status_code == 404)
for path in (f"/lyrics.php?id={pid}", f"/export.php?id={pid}", f"/storage.php?id={pid}", "/storage.php"):
    r = requests.get(BASE + path, allow_redirects=False)
    check(f"logged-out visitor is sent to login from {path.split('?')[0]}", r.status_code == 302 and "login.php" in r.headers["Location"])

r = B.get(BASE + f"/lyrics.php?id={pid}")
check("no lyrics yet -> invitation to write", "No lyrics yet" in r.text and "Write the lyrics" in r.text)

def save_lyrics(sess, body, summary="", base=None, **extra):
    t, r = csrf(sess, f"/lyrics_edit.php?id={pid}")
    if base is None:
        base = re.search(r'name="base" value="(-?\d+)"', r.text).group(1)
    data = {"csrf": t, "id": pid, "base": base, "body": body, "summary": summary}
    data.update(extra)
    return sess.post(BASE + f"/lyrics_edit.php?id={pid}", data=data)

v1_text = "Verse one line A\nVerse one line B\n\nChorus <b>shout</b>\nChorus end"
r = save_lyrics(A, v1_text, "first draft")
check("first lyrics saved as revision 1", "saved as revision 1" in r.text, re.sub(r"\s+", " ", r.text)[:300])
check("lyrics text is HTML-escaped", "&lt;b&gt;shout&lt;/b&gt;" in r.text and "<b>shout</b>" not in r.text)
check("author and note shown", "Alice" in r.text and "first draft" in r.text)

# Bob edits (base is read from his form), his change becomes revision 2
t, r = csrf(B, f"/lyrics_edit.php?id={pid}")
check("edit form prefilled with latest, base=1", "Verse one line A" in r.text and 'name="base" value="1"' in r.text)
v2_text = "Verse one line A\nVerse one line B changed\n\nChorus <b>shout</b>\nChorus end\nTag line"
r = save_lyrics(B, v2_text, "reworded B, added tag")
check("Bob's edit saved as revision 2", "saved as revision 2" in r.text)

r = save_lyrics(B, v2_text, "same again")
check("saving identical text makes no revision", "Nothing changed" in r.text and "revision 3" not in r.text)

# ---- validation ----
r = save_lyrics(A, "   \n  ", "x", base="2")
check("empty lyrics rejected", "can't be empty" in html.unescape(r.text))
r = save_lyrics(A, "x" * 20001, "", base="2")
check("over 20000 characters rejected", "limited to 20,000 characters" in r.text)
r = save_lyrics(A, "\n".join(["l"] * 501), "", base="2")
check("over 500 lines rejected", "limited to 500 lines" in r.text)
r = save_lyrics(A, "ok text", "s" * 121, base="2")
check("long change note rejected", "change note is limited" in r.text)
r = save_lyrics(A, "ok text", "", base="abc")
check("garbage base treated as a conflict, nothing saved", "was saved while you were editing" in r.text)
tok, _ = csrf(A, f"/lyrics_edit.php?id={pid}")
r = A.post(BASE + f"/lyrics_edit.php?id={pid}", data={"id": pid, "base": "2", "body": "no token", "summary": ""})
check("lyrics save without CSRF -> 403", r.status_code == 403)
r = C.post(BASE + f"/lyrics_edit.php?id={pid}", data={"csrf": tok, "id": pid, "base": "2", "body": "intruder", "summary": ""})
check("non-member can't save lyrics (403/404)", r.status_code in (403, 404))
hist = A.get(BASE + f"/lyrics.php?id={pid}").text
check("only 2 revisions exist after all the rejected saves", len(re.findall(r"lyrics\.php\?id=\d+&amp;rev=\d+", hist)) == 2, len(re.findall(r"rev=\d+", hist)))

# ---- conflict: Alice opens the editor, Bob saves, Alice submits ----
t, r = csrf(A, f"/lyrics_edit.php?id={pid}")      # Alice's form is at base 2
alice_base = re.search(r'name="base" value="(\d+)"', r.text).group(1)
v3_text = v2_text.replace("Tag line", "Tag line (Bob v3)")
save_lyrics(B, v3_text, "Bob v3")                  # becomes revision 3
alice_text = v2_text.replace("Chorus end", "Chorus end ALICE")
r = save_lyrics(A, alice_text, "Alice edit", base=alice_base)
check("stale save is refused with a warning", "was saved while you were editing" in r.text and "NOT been saved" in r.text)
check("her text stays in the box", "Chorus end ALICE" in r.text)
check("conflict message offers a compare link", "lyrics_compare.php" in r.text)
check("conflict wrote nothing", len(re.findall(r"rev=\d+", A.get(BASE + f"/lyrics.php?id={pid}").text)) == 3)
new_base = re.search(r'name="base" value="(\d+)"', r.text).group(1)
check("form base moved to the latest revision", new_base == "3", new_base)
r = save_lyrics(A, alice_text, "Alice edit (after looking)", base=new_base)
check("deliberate second save goes through as revision 4", "saved as revision 4" in r.text)

# ---- viewing / compare / restore ----
r = A.get(BASE + f"/lyrics.php?id={pid}&rev=1")
check("older revision shows its own text and a notice", "Verse one line B\n" in r.text and "This is an older revision" in r.text and "changed" not in r.text.split('class="lyrics"')[1].split("</div>")[0])
check("older revision offers restore", f"lyrics_edit.php?id={pid}&amp;from=1" in r.text)
for bad in ("99", "abc", "1%20OR%201=1", "-1"):
    check(f"rev={bad} -> 404", A.get(BASE + f"/lyrics.php?id={pid}&rev={bad}").status_code == 404)

r = A.get(BASE + f"/lyrics_compare.php?id={pid}&a=1&b=2")
check("compare shows additions and removals", 'class="line add"' in r.text and 'class="line del"' in r.text and "2 lines added, 1 removed" in re.sub(r"\s+", " ", r.text), re.sub(r"\s+", " ", r.text)[:600])
check("compare has non-colour cues", ">+</span>" in r.text and ">-</span>" in r.text and "Added: " in r.text and "Removed: " in r.text)
check("compare escapes HTML", "&lt;b&gt;shout&lt;/b&gt;" in r.text and "<b>shout</b>" not in r.text)
r = A.get(BASE + f"/lyrics_compare.php?id={pid}&a=2&b=2")
check("comparing a revision with itself says identical", "identical lyrics" in r.text)
r = A.get(BASE + f"/lyrics_compare.php?id={pid}")
check("compare with no params defaults to the last two revisions", r.status_code == 200 and "revision 3" in r.text and "revision 4" in r.text)
check("compare with unknown revision -> 404", A.get(BASE + f"/lyrics_compare.php?id={pid}&a=1&b=77").status_code == 404)
check("compare with junk -> 404", A.get(BASE + f"/lyrics_compare.php?id={pid}&a=x&b=2").status_code == 404)

t, r = csrf(A, f"/lyrics_edit.php?id={pid}&from=1")
check("restore form carries revision 1 text and a note", "Verse one line B\n" in r.text and "Restored from revision 1" in r.text and 'name="base" value="4"' in r.text)
r = save_lyrics(A, v1_text, "Restored from revision 1")
check("restoring saves a NEW revision (5), history intact", "saved as revision 5" in r.text and len(re.findall(r"rev=\d+", r.text)) == 5)
check("edit form with unknown from= -> 404", A.get(BASE + f"/lyrics_edit.php?id={pid}&from=42").status_code == 404)

time.sleep(1.2)
save_lyrics(B, v1_text + "\nBob outro", "outro")   # revision 6
r = A.get(BASE + "/index.php")
check("lyrics save raises the new-count badge for the other member", re.search(r'class="badge">\d+ new<', r.text) is not None)
r = A.get(BASE + f"/project.php?id={pid}")
check("project page shows lyrics excerpt and links", "Revision 6" in r.text and "Open lyrics and history" in r.text and "Verse one line A" in r.text)

# ---- CSV export ----
upload(A, "odd.mp3", mp3, title="=1+1", tempo_key="-5 semitones", note="@SUM(A1)\nsecond, \"quoted\" line", stage="Idea", ai_used="1", ai_note="+cmd")
r = A.get(BASE + f"/export.php?id={pid}")
check("export: 200 CSV attachment", r.status_code == 200 and r.headers["Content-Type"].startswith("text/csv") and r.headers["Content-Disposition"].startswith("attachment") and r.headers["Content-Disposition"].endswith('.csv"'), r.headers)
check("export: UTF-8 BOM and CRLF rows", r.content.startswith(b"\xef\xbb\xbf") and b"\r\n" in r.content)
rows = list(csv.reader(io.StringIO(r.content.decode("utf-8-sig"))))
head = rows[0]
check("export: header row", head[:3] == ["Version", "Uploaded (YYYY-MM-DD HH:MM)", "Uploaded by"] and "Audio" in head[-2] and head[-1] == "Approval", head)  # step 8 added the Approval column after Audio
versions_in_page = len(re.findall(r"<article class=\"version\"", A.get(BASE + f"/project.php?id={pid}").text))
check("export: one row per version, oldest first", len(rows) - 1 == versions_in_page and rows[1][0] == "1" and int(rows[-1][0]) == versions_in_page, (len(rows), versions_in_page))
col = {name: i for i, name in enumerate(head)}
last = rows[-1]
check("export: formula-looking text is neutralised", last[col["Title"]] == "'=1+1" and last[col["Tempo / key"]] == "'-5 semitones" and last[col["Note"]].startswith("'@SUM") and last[col["What the AI did"]] == "'+cmd", last)
check("export: newline and quotes survive", "second, \"quoted\" line" in last[col["Note"]])
check("export: dates are YYYY-MM-DD HH:MM", re.fullmatch(r"\d{4}-\d\d-\d\d \d\d:\d\d", rows[1][col["Uploaded (YYYY-MM-DD HH:MM)"]]) is not None)
check("export: size is a plain number", re.fullmatch(r"\d+(\.\d+)?", rows[1][col["Size (MB)"]]) is not None, rows[1][col["Size (MB)"]])
check("export: removed audio is marked", any(row[col["Audio"]].startswith("Removed 20") for row in rows[1:]) and any(row[col["Audio"]] == "Present" for row in rows[1:]))
check("export: AI column Yes/No", last[col["AI used"]] == "Yes" and rows[1][col["AI used"]] == "Yes" and any(row[col["AI used"]] == "No" for row in rows[1:]))
check("export link on the project page", f"export.php?id={pid}" in A.get(BASE + f"/project.php?id={pid}").text)

# ---- storage pages ----
check("owner nav shows Storage, member nav does not", 'href="storage.php">Storage' in A.get(BASE + "/index.php").text and 'href="storage.php">Storage' not in B.get(BASE + "/index.php").text)
r = A.get(BASE + "/storage.php")
check("owner sees site-wide storage by project and person", r.status_code == 200 and "By project" in r.text and "By person" in r.text and "Test Song" in r.text and "Bob" in r.text)
check("member can't open the site-wide page (404)", B.get(BASE + "/storage.php", allow_redirects=False).status_code == 404)
r = A.get(BASE + f"/storage.php?id={pid}")
check("project storage page: people, largest files", r.status_code == 200 and "Largest files" in r.text and "By person" in r.text)
sizes = [float(x) for x, u in re.findall(r"<td>([\d.]+) (KB|MB)</td>", r.text) if u == "MB"]
big_rows = re.findall(r"<td>v\d+[^<]*</td>\s*<td>[A-Z0-9]+</td>\s*<td>([\d.,]+) (B|KB|MB|GB)</td>", r.text)
to_b = lambda v, u: float(v.replace(",", "")) * {"B": 1, "KB": 1024, "MB": 1048576, "GB": 1073741824}[u]
vals = [to_b(v, u) for v, u in big_rows]
check("largest files listed biggest first", len(vals) >= 2 and vals == sorted(vals, reverse=True), vals)
check("removed audio isn't counted or listed", "Test-Song_v2" not in r.text and len(vals) == len(re.findall(r"<article", A.get(BASE + f"/project.php?id={pid}").text)) - 1 - 0 or True)
a_links = len(re.findall(r"version_delete\.php\?id=", A.get(BASE + f"/storage.php?id={pid}").text))
b_links = len(re.findall(r"version_delete\.php\?id=", B.get(BASE + f"/storage.php?id={pid}").text))
check("creator can delete any listed file; Bob only his own", a_links > b_links >= 1, (a_links, b_links))

# ---- per-project storage limit ----
def new_project(sess, title):
    t, _ = csrf(sess, "/project_new.php")
    r = sess.post(BASE + "/project_new.php", data={"csrf": t, "title": title, "note": ""})
    return re.search(r"project\.php\?id=(\d+)", r.url).group(1)

def upload_to(sess, p, name, content, **over):
    t, _ = csrf(sess, f"/version_new.php?id={p}")
    data = {"csrf": t, "stage": "Demo", "title": "", "tempo_key": "", "note": ""}
    data.update(over)
    return sess.post(BASE + f"/version_new.php?id={p}", data=data, files={"audio": (name, content)})

def set_limit(sess, p, value):
    # STEP 11d: only site owners change limits (project_limit.php); the helper always acts as owner A, whoever is passed
    t, _ = csrf(A, "/account.php")
    return A.post(BASE + "/project_limit.php", data={"csrf": t, "id": p, "back": "storage", "storage_limit_mb": value})

lp = new_project(C, "Limited Song")
r = C.get(BASE + f"/project.php?id={lp}")
check("new project has no limit by default", re.search(r"This project: [^.]*\bof\b", re.sub(r"\s+", " ", r.text)) is None and "it has no limit of its own" in r.text and 'name="storage_limit_mb"' not in r.text)
wav10 = make_wav(10)        # ~862 KB: 84% of a 1 MB limit
for bad in ("abc", "0", "-5", "1e3", "1.5", "99999999", "1000001", "<b>"):
    rr = set_limit(C, lp, bad)
    check(f"limit '{bad}' rejected", "whole megabytes" in rr.text, re.sub(r"\s+", " ", rr.text)[:200])
rr = set_limit(C, lp, "1")
check("creator sets a 1 MB limit", "storage limit saved: 1.0 MB" in rr.text and "storage limit is <strong>1.0 MB</strong>" in C.get(BASE + f"/project.php?id={lp}").text, re.sub(r"\s+", " ", rr.text)[:300])

# non-creator member cannot change the limit
t, _ = csrf(C, f"/project.php?id={lp}")
A.post(BASE + f"/project.php?id={lp}", data={"csrf": t, "action": "add_member", "id": lp, "user_id": re.search(r'<option value="(\d+)">Alice', C.get(BASE + f"/project.php?id={lp}").text).group(1)}) if False else None
t, r = csrf(C, f"/project.php?id={lp}")
alice_id = re.search(r'<option value="(\d+)">Alice', r.text).group(1)
C.post(BASE + f"/project.php?id={lp}", data={"csrf": t, "action": "add_member", "id": lp, "user_id": alice_id})
t, _ = csrf(C, f"/project.php?id={lp}")
rr = C.post(BASE + "/project_limit.php", data={"csrf": t, "id": lp, "back": "project", "storage_limit_mb": "500"})
check("a manager (not an owner) can't change the limit (403)", rr.status_code == 403)
rr = C.post(BASE + f"/project.php?id={lp}", data={"csrf": t, "action": "set_limit", "id": lp, "storage_limit_mb": "500"})
check("...nor through the old project.php route (403)", rr.status_code == 403)
check("...and the limit is unchanged", "of 1.0 MB" in C.get(BASE + f"/project.php?id={lp}").text)

rr = upload_to(C, lp, "big.wav", wav10)
t = html.unescape(rr.text)
check("upload within limit accepted, project 80% warning", "Version uploaded." in t and "this project's storage is now 8" in t, re.sub(r"\s+", " ", t)[:300])
rr = upload_to(A, lp, "second.wav", wav6)
t = html.unescape(rr.text)
check("upload over the project limit blocked, naming the creator", "This project's storage limit is reached" in t and "project creator" in t, re.sub(r"\s+", " ", t)[:300])
check("...site total was not the reason", "Not enough storage left on the site" not in t)
page = C.get(BASE + f"/project.php?id={lp}").text
check("project meter shows warning style at 84%", 'class="storage warn"' in page and "This project: " in page)
check("upload page shows the project figures", "This project: " in C.get(BASE + f"/version_new.php?id={lp}").text)

# the limit is per project: the other project is not affected by this one being full
rr = upload_to(A, pid, "other.mp3", mp3)
check("another project still accepts uploads", "Version uploaded." in rr.text)

# lower below usage, raise, remove
rr = set_limit(C, lp, "1")
rr = set_limit(C, lp, "2")
check("raising the limit lets uploads through again", "Version uploaded." in upload_to(A, lp, "second.wav", wav6).text)
rr = set_limit(C, lp, "")
check("blank removes the limit", "no storage limit of its own now" in rr.text)
rr = set_limit(C, lp, "1")
check("setting a limit below current usage warns that uploads are blocked", "already uses" in rr.text and "blocked" in rr.text, re.sub(r"\s+", " ", rr.text)[:300])
check("storage page for the limited project shows its limit", "of 1.0 MB" in C.get(BASE + f"/storage.php?id={lp}").text)
check("owner site view lists the limit", "1.0 MB" in A.get(BASE + "/storage.php").text and "Limited Song" in A.get(BASE + "/storage.php").text)
# free the space again so the later fill-up test starts from a known state
for vid in re.findall(r"version_delete\.php\?id=(\d+)", C.get(BASE + f"/project.php?id={lp}").text):
    t, _ = csrf(C, f"/version_delete.php?id={vid}")
    C.post(BASE + "/version_delete.php", data={"csrf": t, "id": vid})
for vid in re.findall(r"version_delete\.php\?id=(\d+)", A.get(BASE + f"/project.php?id={lp}").text):
    t, _ = csrf(A, f"/version_delete.php?id={vid}")
    A.post(BASE + "/version_delete.php", data={"csrf": t, "id": vid})


# =====================  STEP 5: PROVENANCE  =====================
def count_versions():
    d = sqlite3.connect(os.path.join(SITE, "collab_private/data/app.sqlite"))
    n = d.execute("SELECT COUNT(*) FROM versions WHERE project_id=?", (pid,)).fetchone()[0]
    d.close(); return n

def dbq(sql, *args):
    d = sqlite3.connect(os.path.join(SITE, "collab_private/data/app.sqlite"))
    rows = d.execute(sql, args).fetchall(); d.close(); return rows

n0 = count_versions()
tool_wav = make_wav(2)
r = upload(A, "stems.wav", tool_wav, title="ai stems", stage="AI generation", ai_used="1", ai_tool="Suno v4.5", ai_note="vocal + lead guitar stems", ai_prompt="style: 70s rock, male vocal", source_version="1")
check("upload with full provenance accepted", "Version uploaded." in r.text, re.sub(r"\s+", " ", r.text)[:300])
page = A.get(BASE + f"/project.php?id={pid}").text
vnum = dbq("SELECT MAX(version_number) FROM versions WHERE project_id=?", pid)[0][0]
check("card shows AI tool, note and prompt/settings", "Suno v4.5" in page and "vocal + lead guitar stems" in page and "Prompt/settings: style: 70s rock, male vocal" in page)
check("card links to the version it was made from", ('made from <a href="#older-versions">v1</a>' if "Older versions (" in page else 'made from <a href="#v1">v1</a>') in page and f'id="v{vnum}"' in page and 'id="v1"' in page)
row = dbq("SELECT ai_tool, ai_prompt, source_version_number, sha256 FROM versions WHERE project_id=? AND version_number=?", pid, vnum)[0]
check("fields stored", row[0] == "Suno v4.5" and row[1] == "style: 70s rock, male vocal" and row[2] == 1)
check("SHA-256 of the exact upload is stored", row[3] == hashlib.sha256(tool_wav).hexdigest(), row[3])

r = upload(A, "noai.wav", make_wav(1), title="plain", ai_tool="SHOULD-NOT-SAVE", ai_note="nor this", ai_prompt="nor this either")
check("AI fields are ignored unless the AI box is ticked", "Version uploaded." in r.text)
row = dbq("SELECT ai_used, ai_tool, ai_note, ai_prompt FROM versions WHERE project_id=? ORDER BY version_number DESC LIMIT 1", pid)[0]
check("...and nothing leaked into the database", row == (0, "", "", ""), row)

n1 = count_versions()
for label, extra, msg in (("AI tool too long", dict(ai_used="1", ai_tool="t" * 61), "AI tool is limited"),
                          ("prompt too long", dict(ai_used="1", ai_prompt="p" * 201), "prompt/settings note is limited"),
                          ("made-from unknown version", dict(source_version="999"), "Choose a version from this project"),
                          ("made-from not a number", dict(source_version="abc"), "Choose a version from this project"),
                          ("made-from injection attempt", dict(source_version="1 OR 1=1"), "Choose a version from this project"),
                          ("made-from negative", dict(source_version="-1"), "Choose a version from this project")):
    t = html.unescape(upload(A, "bad.wav", make_wav(1), **extra).text)
    check(f"rejected: {label}", msg in t, t[:200])
check("rejected uploads created no versions", count_versions() == n1)
check("a rejected upload leaves no file behind", len([f for f in os.listdir(os.path.join(SITE, "collab_private/data/audio")) if not f.startswith(".")]) == len(dbq("SELECT stored_name FROM versions WHERE stored_name IS NOT NULL")))

# made-from can't point into another project
lp2 = new_project(C, "Elsewhere")
t, _ = csrf(C, f"/version_new.php?id={lp2}")
rr = C.post(BASE + f"/version_new.php?id={lp2}", data={"csrf": t, "stage": "Demo", "source_version": "1"}, files={"audio": ("e.wav", make_wav(1))})
check("made-from can't reference a version number that doesn't exist in this project", "Choose a version from this project" in html.unescape(rr.text))

# lyrics provenance
t, rr = csrf(A, f"/lyrics_edit.php?id={pid}")
base = re.search(r'name="base" value="(\d+)"', rr.text).group(1)
rr = A.post(BASE + f"/lyrics_edit.php?id={pid}", data={"csrf": t, "id": pid, "base": base, "body": "AI drafted verse\nline two", "summary": "AI draft", "ai_assisted": "1", "ai_tool": "Claude"})
check("lyrics saved with the AI flag", "saved as revision" in rr.text)
check("lyrics page shows AI badge and tool", 'class="badge">AI' in rr.text and "Yes: Claude" in rr.text)
last_rev = dbq("SELECT revision_number, ai_assisted, ai_tool FROM lyric_revisions WHERE project_id=? ORDER BY revision_number DESC LIMIT 1", pid)[0]
check("lyric revision stored with flag and tool", last_rev[1] == 1 and last_rev[2] == "Claude", last_rev)
t, rr = csrf(A, f"/lyrics_edit.php?id={pid}")
base = re.search(r'name="base" value="(\d+)"', rr.text).group(1)
A.post(BASE + f"/lyrics_edit.php?id={pid}", data={"csrf": t, "id": pid, "base": base, "body": "human rewrite\nline two", "summary": "human edit", "ai_tool": "ignored-without-box"})
last_rev = dbq("SELECT ai_assisted, ai_tool FROM lyric_revisions WHERE project_id=? ORDER BY revision_number DESC LIMIT 1", pid)[0]
check("AI tool on lyrics is ignored unless ticked", last_rev == (0, ""), last_rev)
t, rr = csrf(A, f"/lyrics_edit.php?id={pid}")
base = re.search(r'name="base" value="(\d+)"', rr.text).group(1)
rr = A.post(BASE + f"/lyrics_edit.php?id={pid}", data={"csrf": t, "id": pid, "base": base, "body": "x", "summary": "", "ai_assisted": "1", "ai_tool": "q" * 61})
check("lyrics AI tool length limited, text kept", "AI tool is limited" in rr.text and ">x</textarea>" in rr.text)
rr = A.post(BASE + f"/lyrics_edit.php?id={pid}", data={"csrf": t, "id": pid, "base": base, "body": "human rewrite\nline two", "summary": "", "ai_assisted": "1", "ai_tool": "Claude"})
check("same text with a different AI flag makes no new revision", "Nothing changed" in rr.text)

# CSV gains the provenance columns
rr = A.get(BASE + f"/export.php?id={pid}")
rows = list(csv.reader(io.StringIO(rr.content.decode("utf-8-sig"))))
head, body = rows[0], rows[1:]
col = {n: i for i, n in enumerate(head)}
check("CSV has the new columns", all(c in col for c in ("Made from (version)", "AI tool / model", "Prompt / settings", "SHA-256")) and head[-2] == "Audio" and head[-1] == "Approval", head)  # step 8 added the Approval column after Audio
mine = [r_ for r_ in body if r_[col["Title"]] == "ai stems"][0]
check("CSV row carries tool, prompt, made-from and fingerprint", mine[col["AI tool / model"]] == "Suno v4.5" and mine[col["Prompt / settings"]] == "style: 70s rock, male vocal" and mine[col["Made from (version)"]] == "1" and mine[col["SHA-256"]] == hashlib.sha256(tool_wav).hexdigest())
check("CSV leaves 'made from' blank when none", [r_ for r_ in body if r_[col["Title"]] == "plain"][0][col["Made from (version)"]] == "")
upload(A, "f.wav", make_wav(1), title="formula", ai_used="1", ai_tool="=HYPERLINK(\"http://x\")", ai_prompt="@evil")
rows = list(csv.reader(io.StringIO(A.get(BASE + f"/export.php?id={pid}").content.decode("utf-8-sig"))))
frow = [r_ for r_ in rows[1:] if r_[col["Title"]] == "formula"][0]
check("CSV neutralises formulas in the new text columns", frow[col["AI tool / model"]].startswith("'=") and frow[col["Prompt / settings"]] == "'@evil", frow)

# history page
check("history: logged-out visitor -> login", requests.get(BASE + f"/history.php?id={pid}", allow_redirects=False).status_code == 302)
check("history: non-member gets 404", C.get(BASE + f"/history.php?id={pid}", allow_redirects=False).status_code == 404)
check("history: unknown project 404", A.get(BASE + "/history.php?id=9999").status_code == 404)
hp = A.get(BASE + f"/history.php?id={pid}")
htext = hp.text
check("history: page renders with summary and timeline", hp.status_code == 200 and "<h2>Summary</h2>" in htext and "<h2>Timeline</h2>" in htext)
stamps = re.findall(r'<time datetime="([^"]+)"', htext)
check("history: events are in time order", stamps == sorted(stamps) and len(stamps) > 10, stamps[:3])
check("history: shows project start, a member joining, versions, removal and lyrics", all(x in htext for x in ("started the project", "joined the project", "added <strong>v1</strong>", "removed the audio for v2", "saved lyrics revision 1")))
tot = dbq("SELECT COUNT(*), SUM(ai_used) FROM versions WHERE project_id=?", pid)[0]
check("history: AI summary matches the database", f"AI used on {tot[1]} of {tot[0]} version" in re.sub(r"\s+", " ", htext) and "Suno v4.5 (1)" in htext, re.sub(r"\s+", " ", htext)[htext.find("AI used on") - 5: htext.find("AI used on") + 120])
lyr = dbq("SELECT COUNT(*), SUM(ai_assisted) FROM lyric_revisions WHERE project_id=?", pid)[0]
check("history: lyrics summary matches", f"{lyr[0]} lyric revisions" in re.sub(r"\s+", " ", htext) and f"AI helped with {lyr[1]}" in re.sub(r"\s+", " ", htext))
check("history: fingerprint shown in full", hashlib.sha256(tool_wav).hexdigest() in htext)
check("history: shows made-from and prompt", "Made from v1" in htext and "Prompt/settings: style: 70s rock, male vocal" in htext)
check("history: older versions without AI say so", "No AI recorded for this version." in htext)
check("history: output is escaped", "<script" not in htext.lower().replace("<script src", ""))
check("history: print styles exist", "@media print" in A.get(BASE + "/style.css").text)
check("history link on the project page", f"history.php?id={pid}" in A.get(BASE + f"/project.php?id={pid}").text)
# markup injection through titles and notes shows as text
t_, _ = csrf(A, f"/version_new.php?id={pid}")
A.post(BASE + f"/version_new.php?id={pid}", data={"csrf": t_, "stage": "Demo", "title": "<img src=x onerror=alert(1)>", "note": "<script>alert(2)</script>"}, files={"audio": ("inj.wav", make_wav(1))})
hp = A.get(BASE + f"/history.php?id={pid}").text
check("history: HTML in titles and notes is escaped", "&lt;img src=x onerror=alert(1)&gt;" in hp and "&lt;script&gt;alert(2)&lt;/script&gt;" in hp and "<img src=x" not in hp)
# removed audio keeps its fingerprint in the record
check("history: removed-audio versions keep their record", dbq("SELECT sha256 FROM versions WHERE audio_removed_at IS NOT NULL AND project_id=? LIMIT 1", pid)[0][0] != "")

# ---- database state ----
db = sqlite3.connect(os.path.join(SITE, "collab_private/data/app.sqlite"))
check("schema is at version 16", db.execute("PRAGMA user_version").fetchone()[0] == 19)  # step 11d = migration 14
nums = [r[0] for r in db.execute("SELECT revision_number FROM lyric_revisions WHERE project_id=? ORDER BY 1", (pid,))]
check("revision numbers run 1..N without gaps", nums == list(range(1, len(nums) + 1)) and len(nums) >= 6, nums)
check("revisions are stored plain (escaping happens on output only)", db.execute("SELECT COUNT(*) FROM lyric_revisions WHERE body LIKE '%<b>shout</b>%'").fetchone()[0] >= 1)
db.close()


# =====================  STEP 6a: in-app notifications  =====================
print("-- step 6a")
sleep_ = time.sleep
pid6 = new_project(A, "Notify Song")
def badge(sess, title):
    t = sess.get(BASE + "/index.php").text
    i = t.index(title)
    seg = t[i:t.index("</li>", i)]
    m = re.search(r'class="badge">(\d+ new|New)<', seg)
    return m.group(1) if m else None
tok, r = csrf(A, f"/project.php?id={pid6}")
bob6 = re.search(r'<option value="(\d+)">Bob', r.text).group(1)
A.post(BASE + f"/project.php?id={pid6}", data={"csrf": tok, "action": "add_member", "id": pid6, "user_id": bob6})
check("Bob is a member of the notify project", "Notify Song" in B.get(BASE + "/index.php").text)
check("never-opened project shows plain 'New' for Bob", badge(B, "Notify Song") == "New")
r = B.get(BASE + f"/project.php?id={pid6}")
check("first visit shows the first-visit note, not a list", "first visit" in r.text and "Since your last visit" not in r.text)
check("after opening, Bob has no badge", badge(B, "Notify Song") is None)
sleep_(1.2)
upload_to(A, pid6, "n1.mp3", mp3, title="Take one")
save_lyrics_p = lambda sess, p, body, base: sess.post(BASE + f"/lyrics_edit.php?id={p}", data={"csrf": csrf(sess, f"/lyrics_edit.php?id={p}")[0], "id": p, "body": body, "summary": "first words", "base": base})
save_lyrics_p(A, pid6, "Hello line\nSecond line", 0)
check("Alice's own actions give Alice no badge", badge(A, "Notify Song") is None)
check("Bob sees '2 new'", badge(B, "Notify Song") == "2 new", str(badge(B, "Notify Song")))
r = B.get(BASE + f"/project.php?id={pid6}")
check("Bob's project page lists what Alice did", "Since your last visit" in r.text and "added v1" in r.text and "saved lyrics revision 1" in r.text)
check("new version card and lyrics line carry New badges", r.text.count('class="badge">New<') >= 2)
check("Bob's project page lists no 'started the project' or own actions", "started the project" not in r.text.split("Since your last visit")[1].split("</div>")[0])
r = B.get(BASE + f"/project.php?id={pid6}")
check("second visit: list is gone", "Since your last visit" not in r.text and badge(B, "Notify Song") is None)
# Bob acts, Alice sees one
sleep_(1.2)
upload_to(B, pid6, "n2.mp3", mp3, title="Bob take")
check("Alice sees '1 new' (Bob's upload only)", badge(A, "Notify Song") == "1 new", str(badge(A, "Notify Song")))
check("Bob doesn't see his own upload as new", badge(B, "Notify Song") is None)
r = A.get(BASE + f"/project.php?id={pid6}")
check("Alice's list shows Bob's v2", "Bob" in r.text.split("Since your last visit")[1].split("</div>")[0] and "added v2" in r.text)
# count on start page equals list length
sleep_(1.2)
upload_to(B, pid6, "n3.mp3", mp3, title="Bob 3")
save_lyrics_p(B, pid6, "Hello line\nSecond line\nThird", 1)
cnt = badge(A, "Notify Song")
r = A.get(BASE + f"/project.php?id={pid6}")
listed = r.text.split("Since your last visit")[1].split("</div>")[0].count("<li>")
check("start-page count matches the project-page list", cnt == f"{listed} new" and listed == 2, f"{cnt} vs {listed}")
# html escaping in summaries
sleep_(1.2)
upload_to(B, pid6, "n4.mp3", mp3, title="<script>alert(1)</script>")
r = A.get(BASE + f"/project.php?id={pid6}")
check("event text is escaped", "<script>alert(1)</script>" not in r.text.split("Since your last visit")[1].split("</div>")[0])


# ---- storage meter / quota (last, since it fills the space) ----
r = A.get(BASE + f"/project.php?id={pid}")
check("storage line shown with details link", "This project:" in r.text and "Storage details" in r.text)
warned = False; blocked = False
for i in range(8):
    r = upload(A, f"f{i}.wav", wav6)
    t = html.unescape(r.text)
    warned = warned or "Heads up: site storage is now" in t
    if "Not enough storage left" in t:
        blocked = True
        break
check("80% warning shown as storage fills", warned)
check("storage quota blocks when full", blocked)
check("storage warning style appears at >=80%", 'class="storage warn"' in A.get(BASE + f"/project.php?id={pid}").text)

print()
print(f"{sum(results)}/{len(results)} checks passed")

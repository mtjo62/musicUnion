import time, re, os, sys, sqlite3, subprocess, requests, html, hashlib
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import fake_smtp
fake_smtp.start()
BASE="http://127.0.0.1:8099"; SITE=os.environ["SITE"]; PRIV=SITE+"/collab_private"; DB=PRIV+"/data/app.sqlite"
SP=os.path.dirname(os.path.abspath(__file__))
res=[]
def check(n,c,extra=""):
    res.append(bool(c)); print(("PASS  " if c else "FAIL  ")+n+(("  -> "+str(extra)) if (extra and not c) else ""))
def q(sql,*a):
    c=sqlite3.connect(DB); r=c.execute(sql,a).fetchall(); c.close(); return r
def qw(sql,*a):
    c=sqlite3.connect(DB); c.execute(sql,a); c.commit(); c.close()
def digest():
    import subprocess
    return subprocess.run(["php", SITE + "/collab_private/notify_cron.php"], capture_output=True, text=True).stdout
def csrf(s,u):
    r=s.get(BASE+u); m=re.search(r'name="csrf" value="([a-f0-9]+)"',r.text); return (m.group(1) if m else None), r
def page(s,u): return html.unescape(s.get(BASE+u).text)
def set_cfg(lines):
    p=PRIV+"/config.php"; s=open(p).read()
    s=re.sub(r"\n    // T8.*?// /T8","",s,flags=re.S)
    if lines: s=s.replace("];","    // T8\n"+lines+"\n    // /T8\n];")
    open(p,"w").write(s)
CFG='    "smtp_host"=>"127.0.0.1","smtp_port"=>2525,"smtp_encryption"=>"none","smtp_user"=>"mailer@example.com","smtp_password"=>"s3cret-pw","mail_from"=>"app@example.com","smtp_verify_cert"=>false,"notify_delay_minutes"=>0,"base_url"=>"https://example.test/collab",'
mp3=b"ID3"+b"\x03\x00"+b"\x00"*3000
def upload(s,pid,title):
    time.sleep(1.1); t,_=csrf(s,f"/version_new.php?id={pid}")
    return s.post(BASE+f"/version_new.php?id={pid}",data={"csrf":t,"stage":"Demo","title":title},files={"audio":("a.mp3",mp3)})
def lyrics(s,pid,body,base):
    time.sleep(1.1); t,_=csrf(s,f"/lyrics_edit.php?id={pid}")
    return s.post(BASE+f"/lyrics_edit.php?id={pid}",data={"csrf":t,"id":pid,"body":body,"summary":"x","base":str(base)})
def join(admin,email,name):
    c=requests.Session(); t,_=csrf(admin,"/invites.php"); r=admin.post(BASE+"/invites.php",data={"csrf":t,"action":"create","email":email})
    link=re.search(r'value="(http[^"]+invite\.php\?token=[a-f0-9]+)"',r.text).group(1).replace("localhost","127.0.0.1"); path=link[link.index("/invite.php"):]
    t,_=csrf(c,path); c.post(BASE+"/invite.php",data={"csrf":t,"token":path.split("=")[1],"display_name":name,"password":"correct horse 2","confirm":"correct horse 2"}); return c
def act(s,pid,**d):
    t,_=csrf(s,"/account.php"); d.update({"csrf":t,"id":pid}); return s.post(BASE+"/approve.php",data=d)
def approve(s,pid,typ,n,note="",also=False,back="project"):
    d=dict(action="approve",type=typ,number=str(n),note=note,back=back)
    if also: d["also_lock"]="1"
    return act(s,pid,**d)
def withdraw(s,pid,typ,n,note="",back="project"): return act(s,pid,action="withdraw",type=typ,number=str(n),note=note,back=back)
def lock(s,pid,area,on=True,note=""): return act(s,pid,action="lock" if on else "unlock",area=area,note=note)

# ---------- setup: Alice (owner, creator), Bob (member)
A=requests.Session()
t,_=csrf(A,"/setup.php")
A.post(BASE+"/setup.php",data={"csrf":t,"setup_code":"test-setup-code-1234567890","display_name":"Alice","email":"alice@example.com","password":"correct horse 1","confirm":"correct horse 1"})
B=join(A,"bob@example.com","Bob")
t,_=csrf(A,"/project_new.php"); r=A.post(BASE+"/project_new.php",data={"csrf":t,"title":"Song One","note":""}); pid=int(re.search(r"id=(\d+)",r.url).group(1))
t,_=csrf(A,f"/project.php?id={pid}"); A.post(BASE+"/project.php",data={"csrf":t,"action":"add_member","id":pid,"user_id":"2"})
check("fresh database is at schema version 19", q("PRAGMA user_version")[0][0]==19)
check("approvals and project_locks tables exist", {r[0] for r in q("SELECT name FROM sqlite_master WHERE type='table'")} >= {"approvals","project_locks"})

upload(A,pid,"one"); upload(A,pid,"two"); upload(B,pid,"bob three")

# ---------- permissions
r=B.get(BASE+"/approve.php"); check("GET approve.php is refused (405)", r.status_code==405)
r=approve(B,pid,"version",1); check("a non-creator cannot approve (403)", r.status_code==403 and q("SELECT COUNT(*) FROM approvals")[0][0]==0, r.status_code)
r=lock(B,pid,"lyrics"); check("a non-creator cannot lock (403)", r.status_code==403 and q("SELECT COUNT(*) FROM project_locks")[0][0]==0)
r=A.post(BASE+"/approve.php",data={"id":pid,"action":"approve","type":"version","number":"1"}); check("no security token -> refused (403)", r.status_code==403 and q("SELECT COUNT(*) FROM approvals")[0][0]==0)
C=requests.Session(); r=C.post(BASE+"/approve.php",data={"id":pid,"action":"approve"}); check("logged-out visitor cannot reach it", "approvals" not in r.text.lower() and q("SELECT COUNT(*) FROM approvals")[0][0]==0)

# ---------- approving versions
r=approve(A,pid,"version",1,"good take"); txt=html.unescape(r.text)
check("approve v1: flash says approved", "V1 approved." in txt, re.findall(r'class="notice">([^<]*)',txt))
sha1=q("SELECT sha256 FROM versions WHERE project_id=? AND version_number=1",pid)[0][0]
row=q("SELECT action,note,fingerprint,created_by FROM approvals")[0]
check("approval row: note, fingerprint equals the file's SHA-256, by Alice", row==("approve","good take",sha1,1) and len(sha1)==64, row)
txt=page(B,f"/project.php?id={pid}")
check("Bob sees the Approved badge on v1 only", txt.count('badge approved')==1 and "Approved by Alice" in txt and "good take" in txt)
check("Bob sees no approve/withdraw buttons", ">Approve<" not in txt and "Withdraw approval" not in txt)
txt=page(A,f"/project.php?id={pid}")
check("Alice sees Withdraw on v1 and Approve on v2 and v3", txt.count("Withdraw approval")==1 and txt.count(">Approve<")==2, (txt.count("Withdraw approval"),txt.count(">Approve<")))
r=approve(A,pid,"version",1); check("approving twice records nothing new and says so", "already approved" in html.unescape(r.text) and q("SELECT COUNT(*) FROM approvals")[0][0]==1)
r=approve(A,pid,"version",99); check("approving a version that doesn't exist is refused", "doesn't exist" in html.unescape(r.text) and q("SELECT COUNT(*) FROM approvals")[0][0]==1)
r=approve(A,pid,"banana",1); check("an unknown item type is refused", "doesn't exist" in html.unescape(r.text) and q("SELECT COUNT(*) FROM approvals")[0][0]==1)
r=approve(A,pid,"version",2,"x"*201); check("a note over 200 characters is refused, nothing changed", "limited to 200" in html.unescape(r.text) and q("SELECT COUNT(*) FROM approvals")[0][0]==1)
approve(A,pid,"version",2)
check("several items can be approved at once (v1 and v2)", {r[0] for r in q("SELECT item_number FROM approvals WHERE action='approve'")}=={1,2})
withdraw(A,pid,"version",1,"wrong mix")
txt=page(A,f"/project.php?id={pid}")
check("withdrawing v1 removes its badge, v2 stays approved", txt.count('badge approved')==1 and "Approved by Alice" in txt)
check("append-only: 3 rows (approve, approve, withdraw); nothing deleted or edited", [r[0] for r in q("SELECT action FROM approvals ORDER BY id")]==["approve","approve","withdraw"] and q("SELECT note FROM approvals WHERE id=1")[0][0]=="good take")
r=withdraw(A,pid,"version",1); check("withdrawing something not approved says so", "isn't approved" in html.unescape(r.text) and q("SELECT COUNT(*) FROM approvals")[0][0]==3)
approve(A,pid,"version",1,"fixed mix"); check("re-approving after a withdrawal works (new row)", q("SELECT COUNT(*) FROM approvals")[0][0]==4 and "version:1" and "Approved by Alice" in page(A,f"/project.php?id={pid}"))
# approve then withdraw in the same second: the newest row (highest id) must win
approve(A,pid,"version",3); withdraw(A,pid,"version",3)
check("approve + withdraw in the same second ends as NOT approved", q("SELECT action FROM approvals WHERE item_number=3 ORDER BY id DESC LIMIT 1")[0][0]=="withdraw" and "v3" in page(A,f"/project.php?id={pid}") and page(A,f"/project.php?id={pid}").count("badge approved")==2)
# a version with its audio deleted can't be approved
t,_=csrf(A,f"/version_delete.php?id=3"); A.post(BASE+"/version_delete.php",data={"csrf":t,"id":"3"})
r=approve(A,pid,"version",3); check("a version whose audio was deleted can't be approved", "audio was deleted" in html.unescape(r.text))

# ---------- lyrics approvals
lyrics(A,pid,"Verse one\nla la",0); lyrics(A,pid,"Verse one\nla la\nVerse two",1)
body1=q("SELECT body FROM lyric_revisions WHERE revision_number=1")[0][0]
r=approve(A,pid,"lyrics",1,"keep this wording",back="lyrics"); txt=html.unescape(r.text)
check("approve lyrics revision 1 returns to the lyrics page", "Lyrics" in txt and "Lyrics revision 1 approved." in txt, re.findall(r'class="notice">([^<]*)',txt))
check("lyrics fingerprint is the SHA-256 of that revision's text", q("SELECT fingerprint FROM approvals WHERE item_type='lyrics'")[0][0]==hashlib.sha256(body1.encode()).hexdigest())
txt=page(B,f"/lyrics.php?id={pid}&rev=1"); check("revision 1 page shows Approved badge and approval line (also prints)", "badge approved" in txt and "Approved by Alice" in txt and "keep this wording" in txt)
txt=page(B,f"/lyrics.php?id={pid}"); check("latest revision 2 is not marked approved, history table marks only rev 1", txt.split("<table")[0].count("badge approved")==0 and txt.count("badge approved")==1)
txt=page(B,f"/project.php?id={pid}"); check("project page notes revision 1 is approved and newer ones aren't", "Approved: revision 1. Newer revisions have not been approved." in txt)
txt=page(A,f"/lyrics.php?id={pid}"); check("only the creator gets the lyrics Approve form", ">Approve<" in txt and ">Approve<" not in page(B,f"/lyrics.php?id={pid}"))

# ---------- lock lyrics
r=lock(A,pid,"lyrics",True,"final wording"); check("Alice locks the lyrics", "The lyrics are now locked." in html.unescape(r.text) and q("SELECT action FROM project_locks ORDER BY id DESC LIMIT 1")[0][0]=="lock")
for name,s in (("Bob",B),("Alice (the creator too)",A)):
    n0=q("SELECT COUNT(*) FROM lyric_revisions")[0][0]
    txt=page(s,f"/lyrics_edit.php?id={pid}")
    check(f"{name}: the editor shows the lock message and no text box", "lyrics are locked" in txt.lower() and "<textarea" not in txt and "final wording" in txt)
    lyrics(s,pid,"sneaky change",2)
    check(f"{name}: a forged save is refused, no revision added", q("SELECT COUNT(*) FROM lyric_revisions")[0][0]==n0)
txt=page(B,f"/lyrics.php?id={pid}"); check("lyrics page: banner shown, Edit button gone", "locked" in txt.lower() and "Edit (saves a new revision)" not in txt and "Locked: no new revisions." in txt)
txt=page(B,f"/lyrics.php?id={pid}&rev=1"); check("older revision: Restore button gone too", "Restore this wording" not in txt)
txt=page(B,f"/project.php?id={pid}"); check("project page: banner shown, lyrics Edit link gone", "notice locked" in txt and "lyrics_edit.php" not in txt)
check("lyrics lock leaves uploads open (Bob can still upload)", (upload(B,pid,"during lyrics lock"), q("SELECT COUNT(*) FROM versions")[0][0])[1]==4)
r=lock(A,pid,"lyrics",True); check("locking twice says already locked, no new row", "already locked" in html.unescape(r.text) and q("SELECT COUNT(*) FROM project_locks")[0][0]==1)
lock(A,pid,"lyrics",False,"reopened")
r=lyrics(B,pid,"Verse one\nla la\nVerse two\nBob's line",2); n=q("SELECT COUNT(*) FROM lyric_revisions")[0][0]
check("after unlock Bob can save again", n==3, n)

# ---------- lock uploads
lock(A,pid,"uploads",True,"track frozen")
nv=q("SELECT COUNT(*) FROM versions")[0][0]
txt=page(B,f"/version_new.php?id={pid}"); check("upload page shows the lock message and no file box", "Uploads are locked" in txt and 'type="file"' not in txt and "track frozen" in txt)
upload(B,pid,"should fail"); check("a forged upload is refused, no version added", q("SELECT COUNT(*) FROM versions")[0][0]==nv)
check("no stray audio file was left behind", len([f for f in os.listdir(PRIV+"/data/audio") if f!=".htaccess"])==q("SELECT COUNT(*) FROM versions WHERE stored_name IS NOT NULL")[0][0], (os.listdir(PRIV+"/data/audio"),))
txt=page(B,f"/project.php?id={pid}"); check("project page: Add a version and Delete audio are gone", "Add a version" not in txt and "Delete audio" not in txt and "Uploads are locked." in txt)
bob_vid=q("SELECT id FROM versions WHERE uploaded_by=2 AND audio_removed_at IS NULL")[0][0]
r=B.get(BASE+f"/version_delete.php?id={bob_vid}"); check("delete-audio page redirects with an explanation", "audio can't be deleted" in html.unescape(r.text) and "You are about to delete" not in r.text)
t,_=csrf(B,"/account.php"); B.post(BASE+"/version_delete.php",data={"csrf":t,"id":str(bob_vid)}); check("a forged delete (own upload) leaves the audio in place", q("SELECT audio_removed_at FROM versions WHERE id=?",bob_vid)[0][0] is None)
txt=page(A,f"/storage.php?id={pid}"); check("storage page: no Delete audio links while locked", "version_delete.php" not in txt)
lock(A,pid,"uploads",False)
upload(B,pid,"after unlock"); check("after unlock uploads work again", q("SELECT COUNT(*) FROM versions")[0][0]==nv+1)

# ---------- approve + lock in one click
txt=page(A,f"/project.php?id={pid}")
check("approve form (uploads open) has 'Approve' and 'Approve and lock uploads' buttons", ">Approve</button>" in txt and 'name="also_lock" value="1">Approve and lock uploads</button>' in txt)
check("withdraw form with nothing locked has only 'Withdraw approval'", "Withdraw and unlock" not in txt)
r=approve(A,pid,"version",4,"ship it",also=True); txt=html.unescape(r.text)
check("approve with 'also lock' locks uploads too, with a note", "Uploads are now locked." in txt and q("SELECT note FROM project_locks ORDER BY id DESC LIMIT 1")[0][0]=="Locked when v4 was approved", (re.findall(r'class="notice">([^<]*)',txt), q("SELECT note FROM project_locks ORDER BY id DESC LIMIT 1")))
# withdrawing that approval offers to release the lock that came with it (ticked by default); a separate lock stays unticked
txt=page(A,f"/project.php?id={pid}")
check("withdraw form on v4 (uploads locked) has both 'Withdraw approval' and 'Withdraw and unlock uploads' buttons", "Withdraw approval</button>" in txt and 'name="also_unlock" value="1">Withdraw and unlock uploads</button>' in txt, txt[txt.find("also_unlock")-200:txt.find("also_unlock")+120])
check("the lock banner gives the creator a link to the Locks section", 'href="#locks"' in txt and 'id="locks"' in txt)
r=withdraw(A,pid,"version",4)  # no tick sent: the lock must stay
check("plain 'Withdraw approval' leaves uploads locked", area_locked:=q("SELECT action FROM project_locks WHERE area='uploads' ORDER BY id DESC LIMIT 1")[0][0]=="lock")
approve(A,pid,"version",4,"again")
t,_=csrf(A,"/account.php"); r=A.post(BASE+"/approve.php",data={"csrf":t,"id":pid,"action":"withdraw","type":"version","number":"4","note":"","back":"project","also_unlock":"1"}); txt=html.unescape(r.text)
check("'Withdraw and unlock uploads' does both in one click, and says so", "Uploads are now unlocked." in txt and q("SELECT action,note FROM project_locks WHERE area='uploads' ORDER BY id DESC LIMIT 1")[0]==("unlock","Unlocked when the approval of v4 was withdrawn"), q("SELECT action,note FROM project_locks ORDER BY id DESC LIMIT 1"))
lock(A,pid,"uploads",True,"manual lock"); approve(A,pid,"version",4,"third")
txt=page(A,f"/project.php?id={pid}")
check("approve forms: 'Approve' only (no lock button) while uploads are already locked", re.search(r'v4 ',txt) is not None and "Approve and lock uploads" not in txt.split('id="v3"')[0].split('id="v4"')[-1])
withdraw(A,pid,"version",4); lock(A,pid,"uploads",False)

# ---------- history, export
def plain(t): return re.sub(r"\s+"," ",re.sub(r"<[^>]+>"," ",t))
txt=page(B,f"/history.php?id={pid}")
check("history shows approvals with fingerprints", "approved" in txt and "SHA-256 of what was approved" in txt and sha1 in txt)
pt=plain(txt)
check("history shows the withdrawal, lock and unlock", "withdrew the approval of v1" in pt and "locked the lyrics" in pt and "unlocked the lyrics" in pt and "locked uploads" in pt, [m for m in re.findall(r"(?:withdrew|locked|unlocked)[^.]{0,40}",pt)])
check("history summary line for approvals", re.search(r"\d+ items? (is|are) approved now \(\d+ approvals? recorded in all\)",txt) is not None, re.findall(r"[^\n]*approved now[^\n]*",txt))
r=B.get(BASE+f"/export.php?id={pid}"); csv=r.content.decode("utf-8-sig")
check("CSV has an Approval column showing who approved", csv.splitlines()[0].endswith("Approval") and "Approved by Alice on" in csv, csv.splitlines()[:2])
# a project with no approvals/locks looks the same as before
t,_=csrf(A,"/project_new.php"); r=A.post(BASE+"/project_new.php",data={"csrf":t,"title":"Plain","note":""}); p2=int(re.search(r"id=(\d+)",r.url).group(1))
txt=page(A,f"/history.php?id={p2}"); check("a project with no approvals or locks shows no approval lines in its summary", "approved now" not in txt and "Locked now" not in txt)

# ---------- locks enforced inside the save routines (no web server)
t,_=csrf(A,"/project_new.php"); r=A.post(BASE+"/project_new.php",data={"csrf":t,"title":"Race","note":""}); p3=int(re.search(r"id=(\d+)",r.url).group(1))
upload(A,p3,"race one"); vid=q("SELECT id FROM versions WHERE project_id=?",p3)[0][0]
out=subprocess.run(["php",SP+"/race.php",PRIV,str(p3),"1",str(vid)],capture_output=True,text=True).stdout.split()
check("create_version, add_lyric_revision and remove_version_audio all refuse inside their own code", out[:3]==["create:locked","lyrics:locked","remove:locked"] and out[3]=="lyrics-after-unlock:saved", out)
check("the refused attempts changed nothing", q("SELECT COUNT(*) FROM versions WHERE project_id=?",p3)[0][0]==1 and q("SELECT audio_removed_at FROM versions WHERE id=?",vid)[0][0] is None)

# ---------- news and notifications (email on)
set_cfg(CFG)
t,_=csrf(A,"/project_new.php"); r=A.post(BASE+"/project_new.php",data={"csrf":t,"title":"Song Two","note":""}); p4=int(re.search(r"id=(\d+)",r.url).group(1))
t,_=csrf(A,f"/project.php?id={p4}"); A.post(BASE+"/project.php",data={"csrf":t,"action":"add_member","id":p4,"user_id":"2"})
upload(A,p4,"first")
B.get(BASE+f"/project.php?id={p4}")                      # Bob catches up (clears the banner)
txt=page(B,"/index.php"); check("start page: no 'new' badge for Song Two right after Bob looked", re.search(r"Song Two</a>[^\n]*new",txt) is None)
time.sleep(1.1); approve(A,p4,"version",1,"great"); time.sleep(1.1); lock(A,p4,"lyrics",True,"done writing")
txt=page(B,"/index.php"); m=re.search(r"Song Two</a>.*?(\d+) new",txt,flags=re.S)
check("Bob's start page counts the approval and the lock as 2 new", m is not None and m.group(1)=="2", m and m.group(1))
txt=page(A,f"/history.php?id={p4}")
check("an approval and a lock don't raise the 'not told yet' banner any more (step 11b: only versions, lyrics, tasks do)", "Others haven't been told yet." not in txt, re.findall(r"Bob \(\d+ changes?\)",txt))
txt=page(B,f"/lyrics.php?id={p4}")  # (viewing the lyrics page doesn't clear it; project page does)
fake_smtp.MSGS.clear(); time.sleep(0.2)
t,_=csrf(A,"/account.php"); A.post(BASE+"/project.php",data={"csrf":t,"action":"notify","id":p4})
bm=[x for x in fake_smtp.MSGS if x["rcpt"]==["<bob@example.com>"]]
body=bm[0]["msg"].get_body(preferencelist=("plain",)).get_content() if bm else ""
check("pressing 'Email an update now' emails Bob about the approval and the lock", "Alice approved v1: great" in body and "Alice locked the lyrics: done writing" in body, body)
txt=page(A,f"/history.php?id={p4}"); check("banner gone afterwards", "Others haven't been told yet." not in txt)
# Bob viewing the project clears his 'since last visit' and shows the items there
B2=page(B,f"/project.php?id={p4}"); check("Bob's 'since your last visit' box lists them", "Alice approved v1: great" in B2 and "Alice locked the lyrics: done writing" in B2 and "Since your last visit" in B2)
# ---------- "Nothing to send": the other member has email alerts OFF (the usual real-world cause)
qw("UPDATE users SET email_notify=0 WHERE id=2")
time.sleep(1.1); upload(A,p4,"second"); time.sleep(1.1)
r=approve(A,p4,"version",2,"after opt-out"); txt=html.unescape(r.text)
check("approve message does NOT point at an email button nobody can use", "when they next open the project" in txt and 'press "Email an update now"' not in txt, re.findall(r'class="notice">([^<]*)',txt))
txt=page(A,f"/history.php?id={p4}"); check("no 'not told yet' banner when the only other member has alerts off (by design)", "Others haven't been told yet." not in txt)
t,_=csrf(A,"/account.php"); r=A.post(BASE+"/project.php",data={"csrf":t,"action":"notify","id":p4}); txt=html.unescape(r.text)
check("project 'Email an update now' says nobody else has alerts on", "nobody else in this project has email alerts turned on" in txt, re.findall(r'class="notice">([^<]*)',txt))
txt=html.unescape(digest())
check("Email page 'Check for news' explains WHY and names Bob", "Nothing to send." in txt and "Not counted because their email alerts are off" in txt and "Bob" in txt and "turn alerts on under Account" in txt, txt)
qw("UPDATE users SET email_notify=1 WHERE id=2")
txt=page(A,f"/history.php?id={p4}"); check("alerts back on: the banner returns with Bob waiting", "Others haven't been told yet." in txt and "Bob (" in txt)
txt=html.unescape(digest())
check("alerts on and news waiting: the Email page sends it", "Emailed bob@example.com" in txt, txt)
txt=html.unescape(digest())
check("run again with everything sent: says everyone has already been told", "already seen the latest changes or been emailed" in txt, txt)
set_cfg("")
print(f"\n{sum(res)} / {len(res)} checks passed")

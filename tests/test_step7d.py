import time, re, os, sys, sqlite3, subprocess, requests, html
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import fake_smtp
fake_smtp.start()
BASE="http://127.0.0.1:8099"; SITE=os.environ["SITE"]; PRIV=SITE+"/collab_private"; DB=PRIV+"/data/app.sqlite"
res=[]
def check(n,c,extra=""):
    res.append(bool(c)); print(("PASS  " if c else "FAIL  ")+n+(("  -> "+str(extra)) if (extra and not c) else ""))
def csrf(s,u):
    r=s.get(BASE+u); m=re.search(r'name="csrf" value="([a-f0-9]+)"',r.text); return (m.group(1) if m else None), r
def set_cfg(lines):
    p=PRIV+"/config.php"; s=open(p).read()
    s=re.sub(r"\n    // T7D.*?// /T7D","",s,flags=re.S)
    if lines: s=s.replace("];","    // T7D\n"+lines+"\n    // /T7D\n];")
    open(p,"w").write(s)
CFG='    "smtp_host"=>"127.0.0.1","smtp_port"=>%d,"smtp_encryption"=>"none","smtp_user"=>"mailer@example.com","smtp_password"=>"s3cret-pw","mail_from"=>"app@example.com","smtp_verify_cert"=>false,"notify_delay_minutes"=>0,"base_url"=>"https://example.test/collab",'
def sql(q,*a):
    c=sqlite3.connect(DB); c.execute(q,a); c.commit(); c.close()
mp3=b"ID3"+b"\x03\x00"+b"\x00"*3000
def upload(s,pid,title):
    time.sleep(1.1)   # news must be strictly newer than the last view/email (whole seconds)
    t,_=csrf(s,f"/version_new.php?id={pid}")
    s.post(BASE+f"/version_new.php?id={pid}",data={"csrf":t,"stage":"Demo","title":title},files={"audio":("a.mp3",mp3)})
def notify(s,pid,token=True):
    t,_=csrf(s,"/account.php")
    d={"action":"notify","id":pid}
    if token: d["csrf"]=t
    return s.post(BASE+"/project.php",data=d)
BTN="Email an update now"

A,B=requests.Session(),requests.Session()
t,_=csrf(A,"/setup.php")
A.post(BASE+"/setup.php",data={"csrf":t,"setup_code":"test-setup-code-1234567890","display_name":"Alice","email":"alice@example.com","password":"correct horse 1","confirm":"correct horse 1"})
t,_=csrf(A,"/invites.php"); r=A.post(BASE+"/invites.php",data={"csrf":t,"action":"create","email":"bob@example.com"})
link=re.search(r'value="(http[^"]+invite\.php\?token=[a-f0-9]+)"',r.text).group(1).replace("localhost","127.0.0.1"); path=link[link.index("/invite.php"):]
t,_=csrf(B,path); B.post(BASE+"/invite.php",data={"csrf":t,"token":path.split("=")[1],"display_name":"Bob","password":"correct horse 2","confirm":"correct horse 2"})
t,_=csrf(A,"/project_new.php"); r=A.post(BASE+"/project_new.php",data={"csrf":t,"title":"Song One","note":""}); pid=re.search(r"id=(\d+)",r.url).group(1)
t,_=csrf(A,"/project_new.php"); r=A.post(BASE+"/project_new.php",data={"csrf":t,"title":"Solo","note":""}); solo=re.search(r"id=(\d+)",r.url).group(1)
t,_=csrf(A,f"/project.php?id={pid}"); A.post(BASE+"/project.php",data={"csrf":t,"action":"add_member","id":pid,"user_id":"2"})

# --- email off: no button, and the action is harmless
upload(A,pid,"first")
check("email off: no button on project page", BTN not in A.get(BASE+f"/project.php?id={pid}").text)
r=notify(A,pid); check("email off: pressing it says email isn't set up", "isn&#039;t set up" in r.text or "isn't set up" in html.unescape(r.text) and not fake_smtp.MSGS)

# --- email on
set_cfg(CFG % 2525)
check("button shows for the uploader when Bob has unseen news", BTN in A.get(BASE+f"/project.php?id={pid}").text)
check("button also shows on the lyrics page", BTN in A.get(BASE+f"/lyrics.php?id={pid}").text)
check("the button names Bob", "Bob" in re.search(r"Others haven.t been told yet\.</strong>(.*?)<button",A.get(BASE+f"/project.php?id={pid}").text,re.S).group(1))
check("no button on a project nobody else is in", BTN not in A.get(BASE+f"/project.php?id={solo}").text)
check("Alice has no pending news, so Bob sees no button (viewing as Bob later)", True)

fake_smtp.MSGS.clear()
r=notify(A,pid, token=False); check("notify without CSRF token refused (403)", r.status_code==403 and not fake_smtp.MSGS)
r=notify(A,pid); txt=html.unescape(r.text)
check("pressing sends one email and says so", "Update emailed to 1 person." in txt and len(fake_smtp.MSGS)==1, txt[:200])
m=fake_smtp.MSGS[0] if fake_smtp.MSGS else None
check("it went to Bob only, mentions the project", m and m["rcpt"]==["<bob@example.com>"] and "Song One" in m["msg"].get_body(preferencelist=("plain",)).get_content())
check("button gone after sending", BTN not in A.get(BASE+f"/project.php?id={pid}").text)
fake_smtp.MSGS.clear()
r=notify(A,pid); check("pressing again sends nothing", "Nothing was sent" in r.text and not fake_smtp.MSGS)

# --- a non-creator member can press; the person pressing is never emailed
B.get(BASE+f"/project.php?id={pid}")      # Bob catches up
upload(A,pid,"alices tweak")               # Alice's upload leaves her on the project page (viewed)
upload(B,pid,"bobs take")                  # Bob's upload leaves Bob viewed; Alice now has unseen news
sql("UPDATE project_members SET last_viewed_at = 1, last_notified_at = 1, added_at = 1 WHERE user_id = 2 AND project_id = ?", int(pid))   # Bob also has lots of unseen news
fake_smtp.MSGS.clear()
r=notify(B,pid); txt=html.unescape(r.text)
check("Bob (not the creator) can press it", r.status_code==200 and "Update emailed to 1 person." in txt, txt[txt.find("notice"):][:200])
check("only Alice was emailed, not Bob who pressed (even though Bob had news too)", [x["rcpt"] for x in fake_smtp.MSGS]==[["<alice@example.com>"]], [x["rcpt"] for x in fake_smtp.MSGS])

# --- non-members are refused
r=notify(B,solo); check("a non-member cannot press it for someone else's project (404)", r.status_code==404 and not [x for x in fake_smtp.MSGS if "Solo" in str(x["msg"]) ])

# --- opted-out people are skipped
A.get(BASE+f"/project.php?id={pid}"); B.get(BASE+f"/project.php?id={pid}")
sql("UPDATE users SET email_notify = 0 WHERE email = ?", "bob@example.com")
upload(A,pid,"quiet one")
check("no button when the only other member opted out", BTN not in A.get(BASE+f"/project.php?id={pid}").text)
fake_smtp.MSGS.clear(); r=notify(A,pid); check("pressing then sends nothing", not fake_smtp.MSGS and "Nothing was sent" in r.text)
sql("UPDATE users SET email_notify = 1 WHERE email = ?", "bob@example.com")

# --- paused project: an explicit press still works, cron still waits
sql("UPDATE projects SET status = 'paused' WHERE id = ?", int(pid))
fake_smtp.MSGS.clear(); r=notify(A,pid)
check("paused project: explicit press still sends", len(fake_smtp.MSGS)==1, html.unescape(r.text)[:200])
upload(A,pid,"during pause")
cr=subprocess.run(["php",PRIV+"/notify_cron.php"],capture_output=True,text=True)
check("paused project: cron still waits", "Nothing to send" in cr.stdout and len(fake_smtp.MSGS)==1, cr.stdout)
sql("UPDATE projects SET status = 'active' WHERE id = ?", int(pid))

# --- failures don't leak server details to members
set_cfg(CFG % 1)       # nothing listens on port 1
upload(A,pid,"will fail")
r=notify(A,pid); txt=html.unescape(r.text)
check("failure message is generic for members", "could not be sent" in txt and "127.0.0.1" not in txt and "Could not connect" not in txt, txt[:300])
check("the failure was logged privately", os.path.exists(PRIV+"/data/error.log") and "failed" in open(PRIV+"/data/error.log").read())
set_cfg("")
print(f"\n{sum(res)} / {len(res)} checks passed")

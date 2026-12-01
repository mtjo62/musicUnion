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


import html as _h, zipfile, io
def msg(r): return _h.unescape(" ".join(re.findall(r'class="notice">([^<]*)',r.text)))
def up_n(s,pid,title,size):
    time.sleep(1.1); t,_=csrf(s,f"/version_new.php?id={pid}")
    return s.post(BASE+f"/version_new.php?id={pid}",data={"csrf":t,"stage":"Demo","title":title},files={"audio":("a.mp3",b"ID3\x03\x00"+b"\x00"*(size-5))})
def newproj(s,title,note=""):
    t,_=csrf(s,"/project_new.php"); r=s.post(BASE+"/project_new.php",data={"csrf":t,"title":title,"note":note}); return int(re.search(r"id=(\d+)",r.url).group(1))
def post(s,path,**d):
    t,_=csrf(s,"/account.php"); d["csrf"]=t; return s.post(BASE+path,data=d)
def limit(s,pid,mb):
    # STEP 11d: only owners change limits; always act as owner A
    return post(A,"/project_limit.php",id=pid,back="storage",storage_limit_mb=str(mb))
A=requests.Session(); t,_=csrf(A,"/setup.php")
A.post(BASE+"/setup.php",data={"csrf":t,"setup_code":"test-setup-code-1234567890","display_name":"Alice","email":"alice@example.com","password":"correct horse 1","confirm":"correct horse 1"})
B=join(A,"bob@example.com","Bob")
check("schema version 19", q("PRAGMA user_version")[0][0]==19)
set_cfg(CFG+'"project_warn_mb"=>1,')

# ---------- A. created date + edit details
p1=newproj(A,"Song One","first note")
t_=page(A,f"/project.php?id={p1}")
check("project page shows 'Created YYYY-MM-DD by Alice'", re.search(r"Created \d{4}-\d\d-\d\d by Alice",t_) is not None)
post(A,"/project.php",action="add_member",id=p1,user_id="2")
r=post(B,"/project.php",action="edit_details",id=p1,title="Hacked",note="x"); check("member can't edit details (403), nothing changes", r.status_code==403 and q("SELECT title FROM projects WHERE id=?",p1)[0][0]=="Song One")
check("members don't see the edit form", "Save details" not in page(B,f"/project.php?id={p1}") and "Save details" in t_)
r=post(A,"/project.php",action="edit_details",id=p1,title="",note="x"); check("empty title refused", "Enter a title" in msg(r))
r=post(A,"/project.php",action="edit_details",id=p1,title="t"*101,note="x"); check("101-char title refused", "Enter a title" in msg(r))
r=post(A,"/project.php",action="edit_details",id=p1,title="Song One",note="n"*1001); check("long note refused", "limited to 1000" in msg(r))
check("nothing saved by the refused attempts", q("SELECT COUNT(*) FROM project_edits")[0][0]==0)
r=post(A,"/project.php",action="edit_details",id=p1,title="Song One",note="first note"); check("no change -> 'Nothing changed', no record", "Nothing changed" in msg(r) and q("SELECT COUNT(*) FROM project_edits")[0][0]==0)
page(B,f"/project.php?id={p1}"); time.sleep(1.1)
r=post(A,"/project.php",action="edit_details",id=p1,title="Song One (fixed)",note="second note <b>"); check("creator edits title and note", "Project details saved" in msg(r) and q("SELECT title,note FROM projects WHERE id=?",p1)==[("Song One (fixed)","second note <b>")])
check("old values kept in project_edits", q("SELECT old_title,new_title,old_note,new_note,edited_by FROM project_edits")==[("Song One","Song One (fixed)","first note","second note <b>",1)])
raw=A.get(BASE+f"/project.php?id={p1}").text
check("new title and note shown, escaped", "Song One (fixed)" in raw and "second note &lt;b&gt;" in raw and "second note <b>" not in raw)
h=page(A,f"/history.php?id={p1}")
check("History: renamed from X to Y and note was/now", 'renamed the project from "Song One" to "Song One (fixed)"' in h and "Note was: first note" in h and "Note now: second note <b>" in h, re.findall(r"renamed[^<]*",h))
txt=page(B,f"/project.php?id={p1}")
check("Bob sees the edit in 'Since your last visit'", "renamed the project" in txt)
# archive history carries it
t,_=csrf(A,f"/project_delete.php?id={p1}"); r=A.post(BASE+"/project_archive.php",data={"csrf":t,"id":p1}); z=zipfile.ZipFile(io.BytesIO(r.content)); root=z.namelist()[0].split("/")[0]
check("archive history.txt has the rename and old note", 'renamed the project from "Song One"' in z.read(root+"/history.txt").decode() and "Note was: first note" in z.read(root+"/history.txt").decode())

# ---------- B. what raises the 'not told yet' banner / badge
p2=newproj(A,"Alerts"); post(A,"/project.php",action="add_member",id=p2,user_id="2")
BADGE="Not emailed yet"; BANNER="Others haven't been told yet"
page(A,f"/project.php?id={p2}"); page(B,f"/project.php?id={p2}"); time.sleep(1.1)
approve(A,p2,"version",1)   # nothing to approve yet: harmless; use a lock instead
lock(A,p2,"lyrics",True,"x")
check("a LOCK alone does not raise the banner or the badge", BANNER not in page(A,f"/project.php?id={p2}") and BADGE not in page(A,"/index.php"))
post(A,"/project.php",action="edit_details",id=p2,title="Alerts 2",note="")
check("an EDIT alone does not raise it", BANNER not in page(A,f"/project.php?id={p2}") and BADGE not in page(A,"/index.php"))
lock(A,p2,"lyrics",False)
post(A,"/task.php",action="assign",id=p2,assignee="2",title="Do it",note="",due="") if False else None
t,_=csrf(A,"/account.php"); A.post(BASE+"/task.php",data={"csrf":t,"id":p2,"action":"assign","assignee":"2","title":"Do it","note":"","due":""})
check("a new TASK raises the banner on the project page", BANNER in page(A,f"/project.php?id={p2}"))
idx=page(A,"/index.php")
check("a new TASK shows the small badge on the start page", BADGE in idx)
check("the start page no longer has the full banner", BANNER not in idx and "haven't seen the latest changes" not in idx)
check("Bob (who has nothing pending from others) sees no badge", BADGE not in page(B,"/index.php"))
page(B,f"/project.php?id={p2}"); time.sleep(1.1)
t,_=csrf(B,"/account.php"); tid=q("SELECT id FROM tasks WHERE title='Do it'")[0][0]
B.post(BASE+"/task.php",data={"csrf":t,"id":p2,"task":str(tid),"action":"done","back":"project"})
check("task DONE by Bob doesn't raise the banner/badge for Bob (the one who would send the update)", BANNER not in page(B,f"/project.php?id={p2}") and BADGE not in page(B,"/index.php"))
up_n(B,p2,"v",3000)
check("a new VERSION by Bob raises the badge for Bob (Alice hasn't been told)", BADGE in page(B,"/index.php"))
page(A,f"/project.php?id={p2}"); time.sleep(1.1)
check("...and it clears once Alice has looked", BADGE not in page(B,"/index.php"))
lyrics(B,p2,"la la",0)
check("a new LYRICS revision raises it too", BADGE in page(B,"/index.php"))
set_cfg("")
check("email off: no badge at all", BADGE not in page(A,"/index.php"))
set_cfg(CFG+'"project_warn_mb"=>1,')

# ---------- C. storage: manager-only line + banners
p3=newproj(B,"Bob's Song"); post(B,"/project.php",action="add_member",id=p3,user_id="1")
limit(B,p3,1)
up_n(B,p3,"a",800000)
mgr=page(B,f"/project.php?id={p3}"); mem=page(A,f"/project.php?id={p3}")
check("manager sees the storage line", "This project:" in mgr and "Storage details" in mgr)
check("members do NOT see the storage line", "This project:" not in mem and "Storage details" not in mem and "Storage is filling up" not in mem)
check("76%: manager banner (warn) with the delete advice", re.search(r"using 7\d% of its storage",mgr) and "downloading and deleting audio versions you no longer need" in mgr, re.findall(r"Storage is filling[^<]*",mgr))
check("manager start page shows the banner", "Storage is filling up in Bob's Song" in page(B,"/index.php"))
check("owner does NOT get the warn-level banner", "Bob's Song" not in " ".join(re.findall(r"Storage: &quot;[^<]*|Storage: \"[^<]*",page(A,"/index.php"))) and "managed by Bob" not in page(A,"/index.php"))
up_n(B,p3,"b",200000)
mgr=page(B,f"/project.php?id={p3}")
check("95%+: manager banner says new uploads will be blocked", re.search(r"at 9\d% of its storage limit",mgr) and "new uploads will be blocked" in mgr, re.findall(r"Storage is filling[^<]*",mgr))
oidx=page(A,"/index.php")
check("95%+: owner banner names the manager and the project", 'Storage: "Bob\'s Song" (managed by Bob)' in oidx and "Ask Bob to download and delete" in oidx, re.findall(r"Storage:[^<]*",oidx))
check("owner banner has an 'Email Bob' button", ">Email Bob<" in oidx)
check("a non-owner has no way to the email action (403), GET is 405", post(B,"/storage_notify.php",id=p3).status_code==403 and A.get(BASE+"/storage_notify.php").status_code==405)
r=A.post(BASE+"/storage_notify.php",data={"id":p3}); check("no CSRF token -> refused", r.status_code==403 and not fake_smtp.MSGS)
fake_smtp.MSGS.clear()
r=post(A,"/storage_notify.php",id=p3)
check("owner presses it: Bob is emailed", "Emailed Bob" in msg(r) and len(fake_smtp.MSGS)==1 and any("bob@example.com" in x for x in fake_smtp.MSGS[0]["rcpt"]), (msg(r),len(fake_smtp.MSGS)))
m=fake_smtp.MSGS[0]; body=m["msg"].get_body(preferencelist=("plain",)).get_content()
check("the email suggests downloading and deleting old audio, mentions Alice, nothing auto-deleted", "download and delete" in body.lower() or "downloading and deleting" in body.lower())
check("the email says it comes from Alice and nothing is deleted automatically", "Alice asked" in body and "Nothing is deleted automatically" in body)
check("emailed time recorded and shown on the banner", q("SELECT storage_alert_by FROM projects WHERE id=?",p3)[0][0]==1 and "Manager emailed" in page(A,"/index.php") and ">Email Bob again<" in page(A,"/index.php"))
# manager opted out of email alerts
qw("UPDATE users SET email_notify=0 WHERE id=2"); fake_smtp.MSGS.clear()
r=post(A,"/storage_notify.php",id=p3); check("manager with alerts off is not emailed; owner is told", "alerts turned off" in msg(r) and not fake_smtp.MSGS, msg(r))
qw("UPDATE users SET email_notify=1 WHERE id=2")
# no limit but big
p4=newproj(B,"Big"); up_n(B,p4,"a",600000); up_n(B,p4,"b",600000)
check("no-limit project over the size setting: manager banner", "has grown to" in page(B,f"/project.php?id={p4}") and "no storage limit of its own" in page(B,f"/project.php?id={p4}"))
oidx=page(A,"/index.php"); check("...and the owners' banner", 'Storage: "Big" (managed by Bob)' in oidx, re.findall(r"Storage:[^<]*",oidx))
# below the size setting nothing shows
p5=newproj(B,"Small"); up_n(B,p5,"a",3000)
check("small unlimited project: no banner for anyone", "Storage is filling" not in page(B,f"/project.php?id={p5}") and "This project is getting big" not in page(B,f"/project.php?id={p5}") and '"Small"' not in page(A,"/index.php"))
# raise the limit: 'no longer a concern'
limit(B,p3,100); fake_smtp.MSGS.clear()
r=post(A,"/storage_notify.php",id=p3); check("after space is cleared, pressing the stale button sends nothing", "no longer a concern" in msg(r) and not fake_smtp.MSGS, msg(r))
# email off: no button
set_cfg('"project_warn_mb"=>1,'); oidx=page(A,"/index.php")
check("email off: owner banner shown without a button", 'Storage: "Big"' in oidx and ">Email Bob" not in oidx)
# config sanity: thresholds in config are honoured
set_cfg(CFG+'"storage_warn_percent"=>10,"storage_urgent_percent"=>20,"project_warn_mb"=>0,'); limit(B,p3,1)
check("custom thresholds honoured (urgent at 20%: owner banner for p3)", 'Storage: "Bob\'s Song"' in page(A,"/index.php") and 'Storage: "Big"' not in page(A,"/index.php"))
print(sum(res),"/",len(res)); sys.exit(0 if all(res) else 1)

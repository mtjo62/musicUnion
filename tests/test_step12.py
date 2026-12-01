import os as _o; REPO=_o.environ.get("REPO") or _o.path.abspath(_o.path.join(_o.path.dirname(_o.path.abspath(__file__)),"..")); TMPD=_o.environ.get("TMPD","/tmp")
import time, re, os, sys, sqlite3, requests, html, zipfile, io
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import fake_smtp
fake_smtp.start()
BASE="http://127.0.0.1:8099"; SITE=os.environ["SITE"]; PRIV=SITE+"/collab_private"; DB=PRIV+"/data/app.sqlite"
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
def post(s,path,**d):
    t,_=csrf(s,"/account.php"); d["csrf"]=t; return s.post(BASE+path,data=d)
def set_cfg(lines):
    p=PRIV+"/config.php"; s=open(p).read()
    s=re.sub(r"\n    // T8.*?// /T8","",s,flags=re.S)
    if lines: s=s.replace("];","    // T8\n"+lines+"\n    // /T8\n];")
    open(p,"w").write(s)
CFG='"smtp_host"=>"127.0.0.1","smtp_port"=>2525,"smtp_encryption"=>"none","smtp_user"=>"mailer@example.com","smtp_password"=>"s3cret-pw","mail_from"=>"app@example.com","smtp_verify_cert"=>false,"notify_delay_minutes"=>0,"base_url"=>"https://example.test/collab",'
def join(admin,email,name):
    c=requests.Session(); t,_=csrf(admin,"/invites.php"); r=admin.post(BASE+"/invites.php",data={"csrf":t,"action":"create","email":email})
    link=re.search(r'value="(http[^"]+invite\.php\?token=[a-f0-9]+)"',r.text).group(1).replace("localhost","127.0.0.1"); path=link[link.index("/invite.php"):]
    t,_=csrf(c,path); c.post(BASE+"/invite.php",data={"csrf":t,"token":path.split("=")[1],"display_name":name,"password":"correct horse 2","confirm":"correct horse 2"}); return c
def newproj(s,title):
    t,_=csrf(s,"/project_new.php"); r=s.post(BASE+"/project_new.php",data={"csrf":t,"title":title,"note":""}); return int(re.search(r"id=(\d+)",r.url).group(1))
DAY=86400
def age(pid,days):  # make the project's last activity `days` days old
    qw("UPDATE projects SET last_activity_at=? WHERE id=?",int(time.time())-days*DAY,pid)
def wd(s,pid,stage): return post(s,"/winddown.php",id=pid,stage=stage)
A=requests.Session(); t,_=csrf(A,"/setup.php")
A.post(BASE+"/setup.php",data={"csrf":t,"setup_code":"test-setup-code-1234567890","display_name":"Alice","email":"alice@example.com","password":"correct horse 1","confirm":"correct horse 1"})
B=join(A,"bob@example.com","Bob"); C=join(A,"carol@example.com","Carol")
check("schema version 19", q("PRAGMA user_version")[0][0]==19)
check("example config has the four inactive_* settings", all(k in open(REPO+"/config.example.php").read() for k in ("inactive_notice_days","inactive_lock_days","inactive_final_days","inactive_delete_days")))
set_cfg("")
p=newproj(B,"Dusty Song"); post(B,"/project.php",action="add_member",id=p,user_id="3")
p2=newproj(B,"Fresh Song")
# 1 fresh project: no banner
check("active project: no banner", "Inactive:" not in page(A,"/index.php"))
age(p,59); check("59 days: still no banner", "Dusty Song" not in "".join(re.findall(r"Inactive: [^<]*",page(A,"/index.php"))))
age(p,61); ix=page(A,"/index.php")
check("61 days: owner sees 'Inactive' banner with Send notice", 'Inactive: "Dusty Song"' in ix and "Send notice" in ix, re.findall(r"Inactive[^<]*",ix))
check("members don't see owner banners", "Send notice" not in page(B,"/index.php") and "Send notice" not in page(C,"/index.php"))
check("project page has no notice yet", "Inactivity notice" not in page(B,f"/project.php?id={p}"))
# permissions
r=wd(B,p,"notice"); check("non-owner can't use winddown.php", r.status_code in (403,404) and q("SELECT COUNT(*) FROM winddown_events")[0][0]==0, r.status_code)
r=requests.post(BASE+"/winddown.php",data={"id":p,"stage":"notice"},allow_redirects=False); check("anonymous / no token refused", r.status_code in (302,303,401,403) and q("SELECT COUNT(*) FROM winddown_events")[0][0]==0)
r=requests.get(BASE+"/winddown.php",allow_redirects=False); check("GET refused", r.status_code in (302,303,401,403,405))
# out of order / not due
r=wd(A,p,"lock"); check("lock before notice: refused", q("SELECT COUNT(*) FROM winddown_events")[0][0]==0 and "not due" in html.unescape(r.text))
r=wd(A,p2,"notice"); check("fresh project: notice refused", q("SELECT COUNT(*) FROM winddown_events")[0][0]==0)
r=wd(A,p,"bogus"); check("unknown stage refused", q("SELECT COUNT(*) FROM winddown_events")[0][0]==0)
# stage 1, email off
r=wd(A,p,"notice"); t_=html.unescape(r.text)
check("notice recorded, email-off wording", q("SELECT stage,emailed FROM winddown_events")==[("notice",0)] and "Email isn't set up" in t_, t_[:300])
check("banner gone after notice (not yet due for lock)", "Dusty Song" not in "".join(re.findall(r'(?:Inactive|Still inactive): "[^"]*"',page(A,"/index.php"))))
pj=page(B,f"/project.php?id={p}"); check("members see the inactivity notice, no download yet", "Inactivity notice" in pj and "Download project archive" not in pj)
check("History shows it", "sent an inactivity notice" in page(B,f"/history.php?id={p}"))
# pressing twice does nothing
wd(A,p,"notice"); check("second notice press ignored", q("SELECT COUNT(*) FROM winddown_events")[0][0]==1)
# stage 2: needs 30 days after the notice
r=wd(A,p,"lock"); check("lock too early refused", q("SELECT COUNT(*) FROM winddown_events")[0][0]==1 and not q("SELECT 1 FROM project_locks WHERE project_id=?",p))
qw("UPDATE winddown_events SET created_at=created_at-31*86400"); ix=page(A,"/index.php")
check("31 days after notice: Lock banner", "Lock and email members" in ix, re.findall(r"Still inactive[^<]*",ix))
set_cfg(CFG); fake_smtp.MSGS.clear()
# email on for the lock stage
r=wd(A,p,"lock"); time.sleep(0.5); t_=html.unescape(r.text)
rows=q("SELECT stage,emailed FROM winddown_events ORDER BY id")
check("lock recorded and members emailed (Bob, Carol)", rows[-1][0]=="locked" and rows[-1][1]==2 and "emailed to 2 members" in t_, (rows,t_[:300]))
check("both areas locked by the owner", sorted(r[0] for r in q("SELECT area FROM project_locks WHERE project_id=? AND action='lock'",p))==["lyrics","uploads"])
act0=q("SELECT last_activity_at FROM projects WHERE id=?",p)[0][0]
check("locking did NOT count as activity (still ~61 days old)", time.time()-act0>60*DAY, time.time()-act0)
bodies=[m["msg"].get_body().get_content() for m in fake_smtp.MSGS]
check("emails mention title, nothing deleted, download", len(bodies)==2 and all("Dusty Song" in b and "Nothing has been deleted" in b and "download" in b.lower() for b in bodies), bodies[:1])
check("email carries no 'proof/legal' words", not any(re.search(r"proof|legal",b,re.I) for b in bodies))
pj=page(B,f"/project.php?id={p}")
check("member sees locked wording and the download button", "locked on" in pj and "Nothing has been deleted" in pj and "Download project archive" in pj)
check("lock banner still shows (uploads locked)", "Uploads are locked" in pj)
# member download
t,_=csrf(C,f"/project.php?id={p}"); r=C.post(BASE+"/project_archive.php",data={"csrf":t,"id":p})
ok=r.status_code==200 and r.content[:2]==b"PK"
check("plain member can download the archive zip", ok, r.status_code)
if ok:
    z=zipfile.ZipFile(io.BytesIO(r.content)); names=z.namelist(); check("zip has a README and history", any("README" in n.upper() for n in names) and any("history" in n.lower() for n in names), names)
    h=[z.read(n).decode() for n in names if "history" in n.lower()]
    check("archive history mentions the locked-after-inactive step", any("inactive" in x for x in h))
# non-member still refused; member of a non-winddown project refused
D=join(A,"dan@example.com","Dan"); t,_=csrf(D,"/account.php"); r=D.post(BASE+"/project_archive.php",data={"csrf":t,"id":p}); check("non-member can't download (404)", r.status_code==404)
t,_=csrf(C,"/account.php"); r=C.post(BASE+"/project_archive.php",data={"csrf":t,"id":p2}); check("member can't download an active project this way (404)", r.status_code==404)
# stage 3
r=wd(A,p,"final"); check("final too early refused", q("SELECT COUNT(*) FROM winddown_events")[0][0]==2)
qw("UPDATE winddown_events SET created_at=created_at-31*86400 WHERE stage='locked'"); ix=page(A,"/index.php")
check("Send final notice banner", "Send final notice" in ix)
fake_smtp.MSGS.clear(); r=wd(A,p,"final"); time.sleep(0.5)
check("final recorded + emailed", q("SELECT stage,emailed FROM winddown_events ORDER BY id")[-1]==("final",2) and len(fake_smtp.MSGS)==2)
check("final email says may be deleted, download your copy", all("may be deleted" in m["msg"].get_body().get_content() for m in fake_smtp.MSGS))
check("no delete banner yet", "Ready to delete" not in page(A,"/index.php"))
qw("UPDATE winddown_events SET created_at=created_at-31*86400 WHERE stage='final'"); ix=page(A,"/index.php")
check("after 30 more days: 'Ready to delete' banner linking to the delete page, no auto-delete", 'Ready to delete: "Dusty Song"' in ix and f"project_delete.php?id={p}" in ix and q("SELECT COUNT(*) FROM projects WHERE id=?",p)[0][0]==1)
hp=page(B,f"/history.php?id={p}"); print([w for w in ("sent an inactivity notice","locked the project after it was inactive","sent a final notice") if w not in hp]); check("history lists all three steps", all(w in hp for w in ("sent an inactivity notice","locked the project after it was inactive","sent a final notice")))
# activity ends the wind-down
post(B,"/task.php",action="assign",id=p,title="Pick this back up",note="",due="",assignee="2")
ix=page(A,"/index.php"); pj=page(B,f"/project.php?id={p}")
check("a task counts as activity: banner and notice disappear", "Dusty Song" not in "".join(re.findall(r'(?:Ready to delete|Inactive|Still inactive|Locked and inactive): "[^"]*"',ix)) and "Final notice" not in pj and "Inactivity notice" not in pj)
check("...and member download closes again", "Download project archive" not in pj)
t,_=csrf(C,"/account.php"); r=C.post(BASE+"/project_archive.php",data={"csrf":t,"id":p}); check("archive route 404 for member again", r.status_code==404)
check("history rows are kept", q("SELECT COUNT(*) FROM winddown_events WHERE project_id=?",p)[0][0]==3)
# a restart is a fresh cycle
qw("UPDATE winddown_events SET created_at=created_at-400*86400 WHERE project_id=?",p); age(p,61); check("inactive again -> notice offered again", 'Inactive: "Dusty Song"' in page(A,"/index.php"))
# pause exemption
post(B,"/project.php",action="pause",id=p,paused_until="",pause_note="break"); 
check("paused project is exempt", 'Inactive: "Dusty Song"' not in page(A,"/index.php"), q("SELECT status FROM projects WHERE id=?",p))
post(B,"/project.php",action="resume",id=p); age(p,61)
# unlock by manager = activity
# switch off
set_cfg(CFG+'"inactive_notice_days"=>0,'); check("setting 0 turns it off", 'Inactive: "Dusty Song"' not in page(A,"/index.php")); 
r=wd(A,p,"notice"); check("...and the button route does nothing when off", q("SELECT COUNT(*) FROM winddown_events WHERE project_id=?",p)[0][0]==3)
# custom days
set_cfg(CFG+'"inactive_notice_days"=>10,'); age(p,11); check("custom 10-day setting honoured", 'Inactive: "Dusty Song"' in page(A,"/index.php"))
# unlock by a human counts as activity after wind-down lock
set_cfg(CFG)
print("\n%d/%d passed"%(sum(res),len(res))); sys.exit(0 if all(res) else 1)

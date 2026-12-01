import os as _o; REPO=_o.environ.get("REPO") or _o.path.abspath(_o.path.join(_o.path.dirname(_o.path.abspath(__file__)),"..")); TMPD=_o.environ.get("TMPD","/tmp")
import time, re, os, sys, sqlite3, requests, html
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
A=requests.Session(); t,_=csrf(A,"/setup.php")
A.post(BASE+"/setup.php",data={"csrf":t,"setup_code":"test-setup-code-1234567890","display_name":"Alice","email":"alice@example.com","password":"correct horse 1","confirm":"correct horse 1"})
B=join(A,"bob@example.com","Bob")
check("schema version 19", q("PRAGMA user_version")[0][0]==19)
check("example config default project limit is 500", re.search(r'"default_project_limit_mb"\s*=>\s*500,',open(REPO+"/config.example.php").read()) is not None)
set_cfg('"default_project_limit_mb"=>500,')
# new-project page reminders
t_=page(B,"/project_new.php")
check("new-project page: 500 MB limit and ask-the-owners wording", "up to 500 MB" in t_ and "ask the site owners" in t_, re.findall(r"Before you start[^<]*",t_))
check("...MP3 for demos, FLAC for production, per-file limit", "MP3 for demos" in t_ and "FLAC for production" in t_ and "per file" in t_)
set_cfg('')
t_=page(B,"/project_new.php"); check("with no default limit the page says so", "no storage limit of its own" in t_)
set_cfg('"default_project_limit_mb"=>500,')
p1=newproj(B,"Bob's Song")
check("new project got the 500 MB default", q("SELECT storage_limit_mb FROM projects WHERE id=?",p1)==[(500,)])
# manager view
pj=page(B,f"/project.php?id={p1}")
check("manager sees the limit read-only, no edit form", "storage limit is <strong>500 MB</strong>" in html.unescape(A.get(BASE+"/index.php").text and B.get(BASE+f"/project.php?id={p1}").text) and 'name="storage_limit_mb"' not in pj and "Ask the owners for more space" in pj)
# forging
r=post(B,"/project_limit.php",id=p1,back="project",storage_limit_mb="9000"); check("manager can't change the limit (403)", r.status_code==403 and q("SELECT storage_limit_mb FROM projects WHERE id=?",p1)==[(500,)])
r=post(B,"/project.php",action="set_limit",id=p1,storage_limit_mb="9000"); check("old route refused too (403)", r.status_code==403 and q("SELECT storage_limit_mb FROM projects WHERE id=?",p1)==[(500,)])
r=requests.get(BASE+"/project_limit.php"); check("project_limit.php not reachable by GET/anonymous", r.status_code in (302,303,401,403,405) or "Log in" in r.text, r.status_code)
# request: email off first
r=post(B,"/space_request.php?id=%d"%p1,id=p1,message="Need room for stems")
check("request recorded (email off)", q("SELECT COUNT(*),message,limit_mb_at_request FROM storage_requests")==[(1,"Need room for stems",500)] and "recorded" in html.unescape(r.text), html.unescape(r.text)[:200])
pj=page(B,f"/project.php?id={p1}"); check("manager now sees 'request was sent', no second form", "Your request for more space was sent" in pj and "Ask the owners for more space" not in pj)
r=post(B,"/space_request.php?id=%d"%p1,id=p1,message="again"); check("second request in a day refused, only 1 row", q("SELECT COUNT(*) FROM storage_requests")[0][0]==1)
# non-members / members cannot ask
C=join(A,"carol@example.com","Carol")
r=post(C,"/space_request.php?id=%d"%p1,id=p1,message="x"); check("non-member gets 404", r.status_code==404)
post(B,"/project.php",action="add_member",id=p1,user_id="3")
r=post(C,"/space_request.php?id=%d"%p1,id=p1,message="x"); check("plain member can't ask (403)", r.status_code==403 and q("SELECT COUNT(*) FROM storage_requests")[0][0]==1)
r=requests.post(BASE+"/space_request.php?id=%d"%p1,data={"message":"x"},allow_redirects=False); check("no login / no token: refused", r.status_code in (302,303,401,403))
# owner sees it
st=page(A,"/storage.php"); ix=page(A,"/index.php")
check("owner Storage page lists the request with details", "Asking for more space" in st and "Bob asked on" in st and "Need room for stems" in st, re.findall(r"Asking[^<]*",st))
check("owner start page shows the banner", "A project manager is asking for more space" in ix)
check("member (Bob) doesn't see owner banner", "asking for more space" not in page(B,"/index.php").replace("Your request","") or "A project manager is asking" not in page(B,"/index.php"))
# owner changes the limit
r=post(A,"/project_limit.php",id=p1,back="storage",storage_limit_mb="800")
check("owner raises limit: saved and flash shown", q("SELECT storage_limit_mb FROM projects WHERE id=?",p1)==[(800,)] and "storage limit saved: 800 MB" in html.unescape(r.text), html.unescape(r.text)[:200])
check("...which closes the request (banner and list gone)", "A project manager is asking" not in page(A,"/index.php") and "Asking for more space" not in page(A,"/storage.php"))
for bad in ("abc","0","-5","1000001"):
    r=post(A,"/project_limit.php",id=p1,back="storage",storage_limit_mb=bad); check(f"owner limit '{bad}' rejected, unchanged", "whole megabytes" in html.unescape(r.text) and q("SELECT storage_limit_mb FROM projects WHERE id=?",p1)==[(800,)])
r=post(A,"/project_limit.php",id=p1,back="storage",storage_limit_mb=""); check("blank removes the limit", q("SELECT storage_limit_mb FROM projects WHERE id=?",p1)==[(None,)])
# after the limit changed, the manager can ask again (a day rule counts rows) -> backdate to test the rule
qw("UPDATE storage_requests SET created_at=created_at-90000")
r=post(B,"/space_request.php?id=%d"%p1,id=p1,message="m"*201); check("201-char message refused", q("SELECT COUNT(*) FROM storage_requests")[0][0]==1 and "200 characters" in html.unescape(r.text))
r=post(B,"/space_request.php?id=%d"%p1,id=p1,message="<b>more</b>"); check("a day later a new request is accepted", q("SELECT COUNT(*) FROM storage_requests")[0][0]==2)
st=page(A,"/storage.php"); check("message shown escaped", "&lt;b&gt;more" in A.get(BASE+"/storage.php").text and "<b>more</b>" not in A.get(BASE+"/storage.php").text)
# requests expire after 30 days
qw("UPDATE storage_requests SET created_at=created_at-2700000"); check("request older than 30 days is no longer open", "Asking for more space" not in page(A,"/storage.php"))
# per-row owner form on storage page
check("owner Storage page has a limit form per project", 'name="storage_limit_mb"' in A.get(BASE+"/storage.php").text and 'action="project_limit.php"' in A.get(BASE+"/storage.php").text)
# email to owners
set_cfg(CFG+'"default_project_limit_mb"=>500,')
p2=newproj(B,"Second Song"); fake_smtp.MSGS.clear()
r=post(B,"/space_request.php?id=%d"%p2,id=p2,message="please")
time.sleep(0.5)
check("email sent to the owner", len(fake_smtp.MSGS)==1 and "alice@example.com" in (fake_smtp.MSGS[0]["raw"].decode(errors="replace")+fake_smtp.MSGS[0]["msg"].get_body().get_content()) and "Second Song" in (fake_smtp.MSGS[0]["raw"].decode(errors="replace")+fake_smtp.MSGS[0]["msg"].get_body().get_content()) and "please" in (fake_smtp.MSGS[0]["raw"].decode(errors="replace")+fake_smtp.MSGS[0]["msg"].get_body().get_content()), [m["raw"][:300] for m in fake_smtp.MSGS])
check("flash says it was sent to the owners", "sent to the site owners" in html.unescape(r.text))
qw("UPDATE users SET email_notify=0 WHERE id=1"); fake_smtp.MSGS.clear(); p3=newproj(B,"Third")
r=post(B,"/space_request.php?id=%d"%p3,id=p3,message=""); time.sleep(0.3)
check("owner with email alerts off isn't emailed; request still recorded", not fake_smtp.MSGS and "recorded" in html.unescape(r.text) and q("SELECT COUNT(*) FROM storage_requests WHERE project_id=?",p3)[0][0]==1)
check("error log empty", not os.path.exists(PRIV+"/data/error.log") or os.path.getsize(PRIV+"/data/error.log")==0, open(PRIV+"/data/error.log").read()[-400:] if os.path.exists(PRIV+"/data/error.log") else "")
print(sum(res),"/",len(res)); sys.exit(0 if all(res) else 1)

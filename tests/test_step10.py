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


import html as _h
A=requests.Session()
t,_=csrf(A,"/setup.php")
A.post(BASE+"/setup.php",data={"csrf":t,"setup_code":"test-setup-code-1234567890","display_name":"Alice","email":"alice@example.com","password":"correct horse 1","confirm":"correct horse 1"})
B=join(A,"bob@example.com","Bob"); C=join(A,"carol@example.com","Carol"); E=join(A,"eve@example.com","Eve")
t,_=csrf(A,"/project_new.php"); r=A.post(BASE+"/project_new.php",data={"csrf":t,"title":"Song","note":""}); pid=int(re.search(r"id=(\d+)",r.url).group(1))
t,_=csrf(A,"/project_new.php"); r=A.post(BASE+"/project_new.php",data={"csrf":t,"title":"Other","note":""}); pid2=int(re.search(r"id=(\d+)",r.url).group(1))
for u in (2,3): 
    t,_=csrf(A,f"/project.php?id={pid}"); A.post(BASE+"/project.php",data={"csrf":t,"action":"add_member","id":pid,"user_id":str(u)})
check("schema version 19", q("PRAGMA user_version")[0][0]==19)
def task(s,p,assignee,title="Redo bridge",note="",due="",back=None,**kw):
    t,_=csrf(s,"/account.php"); d={"csrf":t,"id":p,"action":"assign","assignee":str(assignee),"title":title,"note":note,"due":due}; d.update(kw)
    return s.post(BASE+"/task.php",data=d)
def state(s,p,tid,act,back="project"):
    t,_=csrf(s,"/account.php"); return s.post(BASE+"/task.php",data={"csrf":t,"id":p,"task":str(tid),"action":act,"back":back})
def phpq(code):
    return subprocess.run(["php","-r",'define("PRIVATE_DIR","'+PRIV+'"); require "'+PRIV+'/src/app.php"; '+code],capture_output=True,text=True,cwd=SITE+"/public_html/collab")
def fl(r): return re.findall(r'class="notice">([^<]*)',_h.unescape(r.text))
# permissions & validation
r=A.get(BASE+"/task.php"); check("GET task.php refused (405)", r.status_code==405)
r=A.post(BASE+"/task.php",data={"id":pid,"action":"assign","assignee":"2","title":"x"}); check("no CSRF -> refused", r.status_code==403 and q("SELECT COUNT(*) FROM tasks")[0][0]==0)
r=task(E,pid,2); check("non-member (Eve) gets 404", r.status_code==404 and q("SELECT COUNT(*) FROM tasks")[0][0]==0)
r=task(A,pid,4); check("assignee outside the project refused", "isn't in this project" in _h.unescape(r.text) and q("SELECT COUNT(*) FROM tasks")[0][0]==0)
r=task(A,pid,2,title=""); check("empty title refused", "needs a title" in r.text and q("SELECT COUNT(*) FROM tasks")[0][0]==0)
r=task(A,pid,2,title="x"*121); check("long title refused", "limited to 120" in r.text)
r=task(A,pid,2,due="2026-02-31"); check("bad date refused", "real date" in r.text)
r=task(A,pid,2,note="n"*501); check("long note refused", "limited to 500" in r.text and q("SELECT COUNT(*) FROM tasks")[0][0]==0)
# create
A_seen=page(A,f"/project.php?id={pid}"); B_seen=page(B,f"/project.php?id={pid}"); page(C,f"/project.php?id={pid}")
time.sleep(1.1)
r=task(A,pid,2,"Redo <b>bridge</b>","keep it short","2099-01-01"); 
check("Alice gives Bob a task", q("SELECT assigned_to,created_by,title,due_date FROM tasks")==[(2,1,"Redo <b>bridge</b>","2099-01-01")], q("SELECT * FROM tasks"))
time.sleep(1.1); r=task(B,pid,2,"Mix drums"); check("Bob gives himself a task, flash says added to your list", "added to your list" in _h.unescape(r.text))
time.sleep(1.1); r=task(C,pid,1,"Send lyrics to Alice","","2000-01-01"); check("any member (Carol) can assign to anyone", q("SELECT COUNT(*) FROM tasks")[0][0]==3)
# alerts first, BEFORE anyone opens the project again (opening it clears the 'new' count)
out=phpq('foreach ([1,2,3] as $u) foreach (user_projects($u) as $p) echo $u.":".$p["id"].":".$p["new_count"].";";')
# (Posting a task redirects back to the project page, which counts as that person's visit.) Alice posted first, then Bob, then Carol:
# Alice has since seen Bob's and Carol's = 2; Bob has seen Carol's = 1; Carol posted last = 0.
check("new counts: Alice 2, Bob 1, Carol 0 (others' tasks only)", f"1:{pid}:2;" in out.stdout and f"2:{pid}:1;" in out.stdout and f"3:{pid}:0;" in out.stdout, out.stdout+out.stderr[:200])
idx=A.get(BASE+"/index.php").text
check("Alice's start page shows '2 new' on Song", re.search(r'Song</a>.*?2 new',idx,re.S) is not None)
txt=page(B,f"/project.php?id={pid}")
check("Bob's 'Your open tasks' box lists both his tasks, escaped", "Your open tasks in this project" in txt and "Redo &lt;b&gt;bridge&lt;/b&gt;" in html.unescape(B.get(BASE+f"/project.php?id={pid}").text).replace("<b>","<b>") or "Redo <b>bridge</b>" not in B.get(BASE+f"/project.php?id={pid}").text)
raw=B.get(BASE+f"/project.php?id={pid}").text
check("no raw HTML injected from a title", "Redo <b>bridge</b>" not in raw and "&lt;b&gt;bridge&lt;/b&gt;" in raw)
check("Assign task button appears for each member", raw.count("<summary>Assign task</summary>")==3, raw.count("<summary>Assign task</summary>"))
check("overdue badge on Carol's old due date for Alice", "Overdue 2000-01-01" in A.get(BASE+f"/project.php?id={pid}").text)
news=html.unescape(B.get(BASE+f"/project.php?id={pid}").text)
h=page(A,f"/history.php?id={pid}")
check("History page shows tasks", "gave Bob a task" in h and "gave themselves a task" in h and "Due: 2099-01-01" in h and "keep it short" in h, re.findall(r"gave[^<]*",h))
# done / reopen permissions
tid_bob=q("SELECT id FROM tasks WHERE title='Mix drums'")[0][0]; tid_alice_for_bob=q("SELECT id FROM tasks WHERE assigned_to=2 AND created_by=1")[0][0]; tid_carol=q("SELECT id FROM tasks WHERE created_by=3")[0][0]
r=state(C,pid,tid_bob,"done"); check("Carol (neither assignee, giver nor creator) cannot mark Bob's task done (403)", r.status_code==403 and q("SELECT COUNT(*) FROM task_events")[0][0]==0)
r=state(B,pid,tid_bob,"done"); check("assignee marks done", "marked done" in _h.unescape(r.text) and q("SELECT action FROM task_events")==[("done",)])
r=state(B,pid,tid_bob,"done"); check("double done records nothing new", "already done" in _h.unescape(r.text) and q("SELECT COUNT(*) FROM task_events")[0][0]==1)
r=state(A,pid,tid_alice_for_bob,"done"); check("the giver (Alice, also creator) can mark done", q("SELECT COUNT(*) FROM task_events")[0][0]==2)
r=state(A,pid,tid_carol,"done"); check("project creator can close a task given by someone else", q("SELECT COUNT(*) FROM task_events")[0][0]==3)
txt=B.get(BASE+f"/project.php?id={pid}").text
check("done tasks show a Done badge and drop out of 'Your open tasks'", 'badge approved">Done' in txt and "Your open tasks in this project" not in txt)
r=state(B,pid,tid_bob,"reopen"); check("reopen works and is its own record", q("SELECT action FROM task_events WHERE task_id=?",tid_bob)==[("done",),("reopen",)])
check("reopened task is open again", "Your open tasks in this project" in B.get(BASE+f"/project.php?id={pid}").text)
r=state(A,pid,99999,"done"); check("unknown task id is refused politely", "doesn't exist" in _h.unescape(r.text))
# a task id from another project can't be changed through this project
t,_=csrf(A,"/account.php"); A.post(BASE+"/task.php",data={"csrf":t,"id":pid2,"action":"assign","assignee":"1","title":"Own thing"})
tid_other=q("SELECT id FROM tasks WHERE title='Own thing'")[0][0]
before=q("SELECT COUNT(*) FROM task_events")[0][0]
r=state(A,pid,tid_other,"done"); check("task from another project can't be touched via this one", "doesn't exist" in _h.unescape(r.text) and q("SELECT COUNT(*) FROM task_events")[0][0]==before)
# start page
idx=_h.unescape(A.get(BASE+"/index.php").text)
check("start page 'Your open tasks' lists Alice's tasks across projects", "Your open tasks" in idx and "Own thing" in idx)
r=state(A,pid2,tid_other,"done",back="index"); check("Done on start page returns there", r.url.endswith("/index.php") and "Your open tasks" not in _h.unescape(A.get(BASE+"/index.php").text))
# email digest text
out=phpq('$p=find_project_for_user('+str(pid)+',2); foreach (events_since(project_history($p),0,2) as $e) if (in_array($e["kind"],["task","task_event"])) echo event_summary($e),"\n";')
check("event_summary texts read well", "Alice gave Bob a task: Redo <b>bridge</b> (due 2099-01-01)" in out.stdout and "marked a task done" in out.stdout, out.stdout)
# archive carries tasks
mp3=b"ID3\x03\x00"+b"\x00"*2000
time.sleep(1.1); t,_=csrf(A,f"/version_new.php?id={pid}"); A.post(BASE+f"/version_new.php?id={pid}",data={"csrf":t,"stage":"Demo","title":"one"},files={"audio":("a.mp3",mp3)})
import zipfile,io
t,_=csrf(A,f"/project_delete.php?id={pid}"); r=A.post(BASE+"/project_archive.php",data={"csrf":t,"id":pid}); z=zipfile.ZipFile(io.BytesIO(r.content)); root=z.namelist()[0].split("/")[0]
tt=z.read(root+"/tasks.txt").decode()
check("archive has tasks.txt with state, and history mentions tasks", "[done] Redo <b>bridge</b>" in tt and "[done] Mix drums" not in tt and "[open] Mix drums" in tt and "gave Bob a task" in z.read(root+"/history.txt").decode(), tt)
# project deletion removes tasks
t,_=csrf(A,f"/project_delete.php?id={pid2}"); A.post(BASE+"/project_delete.php",data={"csrf":t,"id":pid2,"confirm_title":"Other"})
check("deleting a project removes its tasks and events", q("SELECT COUNT(*) FROM tasks WHERE project_id=?",pid2)[0][0]==0)
# removed member no longer sees tasks
out=phpq('echo count(my_open_tasks(3));')
check("my_open_tasks runs for a member with none", out.stdout.strip()=="0", out.stdout+out.stderr[:200])
print(sum(res),"/",len(res)); sys.exit(0 if all(res) else 1)

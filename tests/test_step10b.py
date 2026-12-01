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
B=join(A,"bob@example.com","Bob"); C=join(A,"carol@example.com","Carol")
check("schema version 19", q("PRAGMA user_version")[0][0]==19)
def role(s,uid,act):
    t,_=csrf(s,"/people.php" if s is A else "/account.php"); return s.post(BASE+"/people.php",data={"csrf":t,"user_id":str(uid),"action":act})
def msg(r): return _h.unescape(" ".join(re.findall(r'class="notice">([^<]*)',r.text)))
def roles(): return dict(q("SELECT id,role FROM users"))
r=B.get(BASE+"/people.php"); check("member can't open People (403)", r.status_code==403)
r=role(B,3,"make_owner"); check("member can't make owners (403) and nothing changes", r.status_code==403 and roles()[3]=="member" and q("SELECT COUNT(*) FROM role_changes")[0][0]==0)
r=A.post(BASE+"/people.php",data={"user_id":"2","action":"make_owner"}); check("no CSRF token -> refused", r.status_code==403 and roles()[2]=="member")
txt=page(A,"/people.php")
check("People page shows 'Make owner' for both members, none for Alice", txt.count("<summary>Make owner</summary>")==2 and "Yes, make Bob an owner" in txt and "Remove owner rights" not in txt.replace("Remove my owner rights","") )
check("last-owner: Alice sees 'Remove my owner rights'", "Remove my owner rights" in txt)
r=role(A,1,"remove_owner"); check("the only owner can't remove their own rights", "at least one active owner" in msg(r) and roles()[1]=="owner" and q("SELECT COUNT(*) FROM role_changes")[0][0]==0, msg(r))
# grant
r=role(A,2,"make_owner"); check("Alice makes Bob an owner", "now an owner" in msg(r) and roles()[2]=="owner", msg(r))
check("change recorded with who did it", q("SELECT user_id,action,changed_by FROM role_changes")==[(2,"grant",1)])
r=B.get(BASE+"/people.php"); check("Bob can open People immediately (no re-login)", r.status_code==200)
check("Bob sees the nav links for owners", all(x in B.get(BASE+"/index.php").text for x in ("people.php","invites.php","email.php")))
check("Bob's People page lists the change", "Alice made Bob an owner" in page(B,"/people.php"))
r=role(A,2,"make_owner"); check("granting twice does nothing", "already have that role" in msg(r) and q("SELECT COUNT(*) FROM role_changes")[0][0]==1)
# switch off an owner is refused, remove then switch off
r=role(A,2,"disable"); check("an owner can't be switched off directly", roles()[2]=="owner" and q("SELECT disabled FROM users WHERE id=2")[0][0]==0)
# handover: Bob removes Alice
r=role(B,1,"remove_owner"); check("Bob (owner) removes Alice's owner rights", "no longer an owner" in msg(r) and roles()[1]=="member", msg(r))
r=A.get(BASE+"/people.php"); check("Alice immediately loses People access (403)", r.status_code==403)
check("Alice's nav no longer has owner links", "people.php" not in A.get(BASE+"/index.php").text)
# last owner now Bob
r=role(B,2,"remove_owner"); check("Bob is now the last owner and can't remove himself", "at least one active owner" in msg(r) and roles()[2]=="owner", msg(r))
# now switch off Alice (member) works; granting to a switched-off account refused
role(B,1,"disable"); check("Bob switches Alice off", q("SELECT disabled FROM users WHERE id=1")[0][0]==1)
r=role(B,1,"make_owner"); check("a switched-off account can't be made owner", "can't be made an owner" in msg(r) and roles()[1]=="member", msg(r))
role(B,1,"enable")
# self-removal when another owner exists
role(B,3,"make_owner"); r=role(B,2,"remove_owner")
check("with another owner present, an owner can remove their own rights and lands on the start page", roles()[2]=="member" and r.url.endswith("/index.php"), (r.url,roles()))
# bad ids
r=role(C,999,"make_owner"); check("Carol (now owner) with an unknown id: 'can't be changed'", "can't be changed" in msg(r))
r=role(C,0,"make_owner"); check("junk id refused", "can't be changed" in msg(r))
check("log keeps every change in order (grant Bob, revoke Alice, grant Carol, revoke Bob)", q("SELECT user_id,action,changed_by FROM role_changes ORDER BY id")==[(2,"grant",1),(1,"revoke",2),(3,"grant",2),(2,"revoke",2)], q("SELECT * FROM role_changes"))
# race-ish guard at the function level: two owners revoke each other
out=subprocess.run(["php","-r",'define("PRIVATE_DIR","'+PRIV+'"); require "'+PRIV+'/src/app.php"; echo set_user_role(3,false,3),"|",set_user_role(1,true,3);'],capture_output=True,text=True,cwd=SITE+"/public_html/collab")
check("function-level guard: last owner can't be removed", out.stdout.startswith("last_owner"), out.stdout+out.stderr[:200])
print(sum(res),"/",len(res)); sys.exit(0 if all(res) else 1)

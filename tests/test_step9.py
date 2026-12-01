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


import zipfile, io, zlib
# ---------- setup: Alice (owner, creator), Bob (member), Carol (member, not creator)
A=requests.Session()
t,_=csrf(A,"/setup.php")
A.post(BASE+"/setup.php",data={"csrf":t,"setup_code":"test-setup-code-1234567890","display_name":"Alice","email":"alice@example.com","password":"correct horse 1","confirm":"correct horse 1"})
B=join(A,"bob@example.com","Bob")
t,_=csrf(B,"/project_new.php"); r=B.post(BASE+"/project_new.php",data={"csrf":t,"title":"=Bob's Song / One","note":""}); pid=int(re.search(r"id=(\d+)",r.url).group(1))
t,_=csrf(B,f"/project.php?id={pid}"); B.post(BASE+"/project.php",data={"csrf":t,"action":"add_member","id":pid,"user_id":"1"})
check("schema version 19", q("PRAGMA user_version")[0][0]==19)
import random
mp3a=b"ID3"+b"\x03\x00"+bytes(random.Random(1).randrange(256) for _ in range(5000))
mp3b=b"ID3"+b"\x03\x00"+bytes(random.Random(2).randrange(256) for _ in range(777))
def up(s,title,data):
    time.sleep(1.1); t,_=csrf(s,f"/version_new.php?id={pid}")
    return s.post(BASE+f"/version_new.php?id={pid}",data={"csrf":t,"stage":"Demo","title":title,"ai_used":"1","ai_tool":"Suno","ai_note":"made it","note":"=cmd"},files={"audio":("a.mp3",data)})
up(B,"Intro \u00e9",mp3a); up(B,"Two",mp3b); up(B,"Three",mp3a)
lyrics(B,pid,"Line one\nLine two",0); lyrics(B,pid,"Line one\nLine 2 new",1)
approve(B,pid,"version",1,"good")
# remove audio of v2 so it's a "missing" entry
t,_=csrf(B,f"/project.php?id={pid}")
vid2=q("SELECT id FROM versions WHERE project_id=? AND version_number=2",pid)[0][0]
r=B.post(BASE+"/version_delete.php",data={"csrf":t,"id":vid2}); 

D=f"/project_delete.php?id={pid}"
txt=page(B,D)
check("delete page shows the archive button", "Download project archive (zip)" in txt)
check("size notice mentions a minute or two", "minute or two" in txt and "2 audio files" in txt, re.findall(r"The archive is[^.]*",txt))
check("no 'last requested' before first download", "Last requested" not in txt)
t,_=csrf(B,D)
r=A.get(BASE+"/project_archive.php?id=%d"%pid); check("GET archive refused (405)", r.status_code==405)
r=B.post(BASE+"/project_archive.php",data={"id":pid}); check("no CSRF token -> refused", r.status_code==403 and r.headers.get("content-type","").startswith("application/zip")==False)
D2=requests.Session()
r=D2.post(BASE+"/project_archive.php",data={"id":pid}); check("logged out -> no zip", r.headers.get("content-type","")!="application/zip")
# Carol: a member who is not creator
C=join(A,"carol@example.com","Carol")
t,_=csrf(B,f"/project.php?id={pid}"); B.post(BASE+"/project.php",data={"csrf":t,"action":"add_member","id":pid,"user_id":"3"})
t,_=csrf(C,"/account.php"); r=C.post(BASE+"/project_archive.php",data={"csrf":t,"id":pid}); check("non-creator member gets 404", r.status_code==404)
# real download as creator
t,_=csrf(B,D); r=B.post(BASE+"/project_archive.php",data={"csrf":t,"id":pid})
check("creator gets a zip", r.status_code==200 and r.headers["content-type"]=="application/zip", (r.status_code,r.headers.get("content-type")))
check("Content-Length equals real size", int(r.headers["content-length"])==len(r.content), (r.headers.get("content-length"),len(r.content)))
cd=r.headers.get("content-disposition","")
check("download file name is safe", re.fullmatch(r'attachment; filename="[A-Za-z0-9\-_.]+\.zip"',cd) is not None, cd)
z=zipfile.ZipFile(io.BytesIO(r.content)); names=z.namelist()
check("zip passes CRC test", z.testzip() is None)
open("/tmp/arch_test.zip","wb").write(r.content)
ut=subprocess.run(["unzip","-t","/tmp/arch_test.zip"],capture_output=True,text=True)
check("unzip -t agrees", ut.returncode==0 and "No errors" in ut.stdout, ut.stdout[-300:]+ut.stderr)
root=names[0].split("/")[0]
check("everything under one folder", all(n.startswith(root+"/") for n in names), names)
print(names)
check("v1 and v3 audio present, v2 absent", any("/audio/v1_" in n for n in names) and any("/audio/v3_" in n for n in names) and not any("/audio/v2" in n for n in names))
a1=[n for n in names if "/audio/v1_" in n][0]
check("audio bytes identical", z.read(a1)==mp3a)
check("README lists the removed audio", "v2" in z.read(root+"/README.txt").decode() and "deleted" in z.read(root+"/README.txt").decode())
csvt=z.read(root+"/versions.csv").decode("utf-8-sig")
check("csv has header incl Approval, formulas neutralised", "Approval" in csvt.splitlines()[0] and "'=cmd" in csvt and "Approved by Bob" in csvt, csvt[:400])
check("lyrics.txt is the latest, revisions present", z.read(root+"/lyrics.txt").decode().strip()=="Line one\nLine 2 new" and root+"/lyrics/revision-1.txt" in names and root+"/lyrics/revision-2.txt" in names)
h=z.read(root+"/history.txt").decode()
sha1=q("SELECT sha256 FROM versions WHERE project_id=? AND version_number=1",pid)[0][0]
check("history has fingerprint, AI tool, approval", sha1 in h and "Suno" in h and "approved v1" in h.lower(), h[:600])
check("unicode title survives in name or csv", "Intro \u00e9" in csvt)
# repeatable + last requested
txt=page(B,D)
check("'Last requested ... by Bob' shown", re.search(r"Last requested on \d{4}-\d\d-\d\d \d\d:\d\d by Bob",txt) is not None)
t,_=csrf(B,D); r2=B.post(BASE+"/project_archive.php",data={"csrf":t,"id":pid})
check("repeatable", r2.status_code==200 and len(r2.content)==len(r.content))
# site owner (Alice, member too) allowed; check large-notice path & too-big path by faking size
t,_=csrf(A,D); r3=A.post(BASE+"/project_archive.php",data={"csrf":t,"id":pid})
check("site owner may download", r3.status_code==200 and r3.headers["content-type"]=="application/zip")
# file missing on disk -> noted, no crash
sn=q("SELECT stored_name FROM versions WHERE project_id=? AND version_number=3",pid)[0][0]
os.rename(PRIV+"/data/audio/"+sn,PRIV+"/data/audio/"+sn+".bak")
t,_=csrf(B,D); r4=B.post(BASE+"/project_archive.php",data={"csrf":t,"id":pid}); z4=zipfile.ZipFile(io.BytesIO(r4.content))
check("missing file on disk: zip still valid and README notes it", z4.testzip() is None and "not found on the server" in z4.read(root+"/README.txt").decode())
os.rename(PRIV+"/data/audio/"+sn+".bak",PRIV+"/data/audio/"+sn)
# 4 GB guard: the cap is declared below the 32-bit zip limit
m=re.search(r"const ARCHIVE_MAX_BYTES = (\d+);",open(PRIV+"/src/archive.php").read())
check("size cap constant under 4 GiB", m and int(m.group(1))<4294967296)
print(sum(res),"/",len(res)); sys.exit(0 if all(res) else 1)

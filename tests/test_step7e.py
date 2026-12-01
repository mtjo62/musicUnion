import time, re, os, sys, sqlite3, requests, html
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import fake_smtp
fake_smtp.start()
BASE="http://127.0.0.1:8099"; SITE=os.environ["SITE"]; PRIV=SITE+"/collab_private"
res=[]
def check(n,c,extra=""):
    res.append(bool(c)); print(("PASS  " if c else "FAIL  ")+n+(("  -> "+str(extra)) if (extra and not c) else ""))
def csrf(s,u):
    r=s.get(BASE+u); m=re.search(r'name="csrf" value="([a-f0-9]+)"',r.text); return (m.group(1) if m else None), r
def set_cfg(lines):
    p=PRIV+"/config.php"; s=open(p).read()
    s=re.sub(r"\n    // T7E.*?// /T7E","",s,flags=re.S)
    if lines: s=s.replace("];","    // T7E\n"+lines+"\n    // /T7E\n];")
    open(p,"w").write(s)
CFG='    "smtp_host"=>"127.0.0.1","smtp_port"=>2525,"smtp_encryption"=>"none","smtp_user"=>"mailer@example.com","smtp_password"=>"s3cret-pw","mail_from"=>"app@example.com","smtp_verify_cert"=>false,"notify_delay_minutes"=>0,"base_url"=>"https://example.test/collab",'
mp3=b"ID3"+b"\x03\x00"+b"\x00"*3000
def upload(s,pid,title):
    time.sleep(1.1); t,_=csrf(s,f"/version_new.php?id={pid}")
    s.post(BASE+f"/version_new.php?id={pid}",data={"csrf":t,"stage":"Demo","title":title},files={"audio":("a.mp3",mp3)})
def lyrics(s,pid,body,base):
    time.sleep(1.1); t,_=csrf(s,f"/lyrics_edit.php?id={pid}")
    s.post(BASE+f"/lyrics_edit.php?id={pid}",data={"csrf":t,"id":pid,"body":body,"summary":"x","base":str(base)})
def join(admin,email,name):
    c=requests.Session(); t,_=csrf(admin,"/invites.php"); r=admin.post(BASE+"/invites.php",data={"csrf":t,"action":"create","email":email})
    link=re.search(r'value="(http[^"]+invite\.php\?token=[a-f0-9]+)"',r.text).group(1).replace("localhost","127.0.0.1"); path=link[link.index("/invite.php"):]
    t,_=csrf(c,path); c.post(BASE+"/invite.php",data={"csrf":t,"token":path.split("=")[1],"display_name":name,"password":"correct horse 2","confirm":"correct horse 2"}); return c
BAN="Others haven't been told yet."
A=requests.Session()
t,_=csrf(A,"/setup.php")
A.post(BASE+"/setup.php",data={"csrf":t,"setup_code":"test-setup-code-1234567890","display_name":"Alice","email":"alice@example.com","password":"correct horse 1","confirm":"correct horse 1"})
B=join(A,"bob@example.com","Bob"); C=join(A,"carol@example.com","Carol")
t,_=csrf(A,"/project_new.php"); r=A.post(BASE+"/project_new.php",data={"csrf":t,"title":"Song One","note":""}); pid=re.search(r"id=(\d+)",r.url).group(1)
for uid in ("2","3"):
    t,_=csrf(A,f"/project.php?id={pid}"); A.post(BASE+"/project.php",data={"csrf":t,"action":"add_member","id":pid,"user_id":uid})
set_cfg(CFG)
# Alice makes 3 changes; Bob catches up; Bob makes 2 more; Carol never looks.
upload(A,pid,"one"); upload(A,pid,"two"); lyrics(A,pid,"la la la",0)
B.get(BASE+f"/project.php?id={pid}")
upload(B,pid,"bob one"); upload(B,pid,"bob two")
pages={"project":f"/project.php?id={pid}","lyrics":f"/lyrics.php?id={pid}","history":f"/history.php?id={pid}","add version":f"/version_new.php?id={pid}",
       "lyrics editor":f"/lyrics_edit.php?id={pid}","storage (project)":f"/storage.php?id={pid}","lyrics compare":f"/lyrics_compare.php?id={pid}"}
# Note: viewing project.php marks it viewed for that person, so check the other pages first, project page last.
for name,u in list(pages.items())[1:]:
    txt=html.unescape(A.get(BASE+u).text)
    check(f"banner on the {name} page (Alice sees Carol waiting)", BAN in txt and "Carol (5 changes)" in txt, re.findall(r"Carol \(\d+ changes?\)",txt))
txt=html.unescape(A.get(BASE+"/index.php").text)
check("start page: no full banner any more, a small 'Not emailed yet' badge beside the project (step 11b)", BAN not in txt and re.search(r"Song One</a>.{0,400}?Not emailed yet",txt,re.S) is not None, txt[txt.find("Song One")-50:txt.find("Song One")+300])
txt=html.unescape(B.get(BASE+f"/history.php?id={pid}").text)
check("Bob sees Alice and Carol waiting, but not himself", "Carol (5 changes)" in txt and "Alice (2 changes)" in txt and "Bob (" not in txt, re.findall(r"\w+ \(\d+ changes?\)",txt))
txt=html.unescape(B.get(BASE+pages["project"]).text)   # (as Bob: viewing it must not clear Alice's pending news)
check("banner on the project page too", BAN in txt and "Carol (5 changes)" in txt)
check("one button per box and no dismiss button", txt.count("Email an update now")==1 and "ismiss" not in txt)
# Carol, who is the one waiting, doesn't see herself; she sees Alice/Bob only if they haven't seen it
txt=html.unescape(C.get(BASE+"/index.php").text); check("Carol's own start page doesn't list Carol", "Carol (" not in txt)
# One press by Bob covers everything: Carol gets ONE email with all 5 items; Alice gets her own.
fake_smtp.MSGS.clear()
time.sleep(0.2); t,_=csrf(B,"/account.php")
r=B.post(BASE+"/project.php",data={"csrf":t,"action":"notify","id":pid})
rc=sorted(x["rcpt"][0] for x in fake_smtp.MSGS)
check("one press -> one email each for Carol and Alice (Bob is not emailed)", rc==["<alice@example.com>","<carol@example.com>"], rc)
cm=[x for x in fake_smtp.MSGS if x["rcpt"]==["<carol@example.com>"]]
bd=cm[0]["msg"].get_body(preferencelist=("plain",)).get_content() if cm else ""
check("Carol's single email lists all 5 changes", bd.count("\n  - ")==5, bd)
check("subject says how many", cm and "5 new things in 1 project" in str(cm[0]["msg"]["Subject"]), cm and cm[0]["msg"]["Subject"])
txt=html.unescape(A.get(BASE+"/index.php").text)
check("banner is gone for everyone afterwards", BAN not in txt and BAN not in html.unescape(B.get(BASE+"/index.php").text))
# Email off: no banners anywhere
set_cfg("")
upload(A,pid,"after"); txt=A.get(BASE+"/index.php").text+A.get(BASE+pages["history"]).text
check("email off: no banner anywhere", BAN not in html.unescape(txt))
print(f"\n{sum(res)} / {len(res)} checks passed")

import re, os, sys, time, subprocess, requests, sqlite3, html
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import fake_smtp
fake_smtp.start()
BASE="http://127.0.0.1:8099"; SITE=os.environ["SITE"]; PRIV=SITE+"/collab_private"; DB=PRIV+"/data/app.sqlite"
res=[]
def check(n,c,e=""):
    res.append(bool(c)); print(("PASS  " if c else "FAIL  ")+n+((" -> "+str(e)[:300]) if (e and not c) else ""))
def csrf(s,u):
    r=s.get(BASE+u); m=re.search(r'name="csrf" value="([a-f0-9]+)"',r.text); return (m.group(1) if m else None), r
def php(code):
    open(SITE+"/_t.php","w").write('<?php define("PRIVATE_DIR","%s"); require PRIVATE_DIR."/src/app.php"; %s'%(PRIV,code))
    return subprocess.run(["php",SITE+"/_t.php"],capture_output=True,text=True).stdout.strip()
def body(m): return m["msg"].get_body(preferencelist=("plain",)).get_content()
def set_cfg(lines):
    p=PRIV+"/config.php"; s=open(p).read(); s=re.sub(r"\n    // T14.*?// /T14","",s,flags=re.S)
    if lines: s=s.replace("];","    // T14\n"+lines+"\n    // /T14\n];")
    open(p,"w").write(s)
MAILCFG='''    "smtp_host"=>"127.0.0.1","smtp_port"=>2525,"smtp_encryption"=>"none","smtp_user"=>"mailer@example.com","smtp_password"=>"s3cret-pw","mail_from"=>"app@example.com","smtp_verify_cert"=>false,"base_url"=>"https://example.test/collab",'''
def login(email,pw):
    s=requests.Session(); t,_=csrf(s,"/login.php")
    r=s.post(BASE+"/login.php",data={"csrf":t,"email":email,"password":pw},allow_redirects=False); return s,r
# ---- accounts ----
O=requests.Session(); t,_=csrf(O,"/setup.php")
O.post(BASE+"/setup.php",data={"csrf":t,"setup_code":"test-setup-code-1234567890","display_name":"Olive Owner","email":"olive@example.com","password":"correct horse 1","confirm":"correct horse 1"})
def invite(email,name,pw="correct horse 2"):
    t,_=csrf(O,"/invites.php"); r=O.post(BASE+"/invites.php",data={"csrf":t,"action":"create","email":email})
    link=re.search(r'value="(http[^"]+invite\.php\?token=[a-f0-9]+)"',r.text).group(1); path=link[link.index("/invite.php"):]
    c=requests.Session(); t,_=csrf(c,path); return c.post(BASE+"/invite.php",data={"csrf":t,"token":path.split("=")[1],"display_name":name,"password":pw,"confirm":pw},allow_redirects=False)
invite("mia@example.com","Mia Member"); invite("zed@example.com","Zed Second")
# ---- common-password check ----
bad=["password123","Password1234","P@ssw0rd2024!","1234567890","0987654321","qwertyuiop","abcabcabcabc","aaaaaaaaaaaa","Welcome2024!!","iloveyou123","letmein12345","musicUnion1","mia.member99","1q2w3e4r5t"]
good=["correct horse 1","lemon-train-borrow-42","Tuesday's quiet harbour","orange kettle sings"]
for pw in bad:
    out=php('echo password_problem(%s,%s,"mia@example.com","Mia Member") === "" ? "OK":"REFUSED";'%(repr(pw),repr(pw)))
    check("weak refused: "+pw, out=="REFUSED", out)
for pw in good:
    out=php('echo password_problem(%s,%s,"mia@example.com","Mia Member") === "" ? "OK":"REFUSED";'%(repr(pw),repr(pw)))
    check("fine accepted: "+pw, out=="OK", out)
check("message tells how to fix it", "too easy to guess" in php('echo password_problem("password123","password123");'))
check("a short password still gets the length message first", "at least 10" in php('echo password_problem("pass","pass");'))
# invite and account pages apply it
t,_=csrf(O,"/invites.php"); r=O.post(BASE+"/invites.php",data={"csrf":t,"action":"create","email":"new@example.com"})
path=re.search(r'value="http[^"]+(/invite\.php\?token=[a-f0-9]+)"',r.text).group(1); c=requests.Session(); t,_=csrf(c,path)
r=c.post(BASE+"/invite.php",data={"csrf":t,"token":path.split("=")[1],"display_name":"New Person","password":"password123","confirm":"password123"})
check("invite page refuses a common password", "too easy to guess" in r.text)
M,_=login("mia@example.com","correct horse 2"); t,_=csrf(M,"/account.php")
r=M.post(BASE+"/account.php",data={"csrf":t,"action":"password","current_password":"correct horse 2","new_password":"qwertyuiop","confirm":"qwertyuiop"})
check("account page refuses a common password", "too easy to guess" in r.text or "at least" in r.text)
r=M.post(BASE+"/account.php",data={"csrf":t,"action":"password","current_password":"correct horse 2","new_password":"password123","confirm":"password123"})
check("account page refuses password123", "too easy to guess" in r.text)
# ---- forgot page, email OFF ----
r=requests.get(BASE+"/forgot.php"); check("forgot page with email off says ask the owner", r.status_code==200 and "Email isn't set up" in r.text and "<form" not in r.text.split("</header>")[1].split("<footer")[0], r.text[:200])
check("login page links to forgot.php", 'href="forgot.php"' in requests.get(BASE+"/login.php").text)
# ---- owner link (works with email off) ----
t,r0=csrf(O,"/people.php"); check("people page offers 'Reset password link' for members only", r0.text.count("Reset password link</summary>")==2, r0.text.count("Reset password link</summary>"))
mid=int(php('echo find_user_by_email("mia@example.com")["id"];')); oid=int(php('echo find_user_by_email("olive@example.com")["id"];'))
r=O.post(BASE+"/people.php",data={"csrf":t,"user_id":str(oid),"action":"reset_link"},allow_redirects=True)
check("no reset link for yourself/owner", "can't be made" in html.unescape(r.text))
r=O.post(BASE+"/people.php",data={"csrf":t,"user_id":str(mid),"action":"reset_link"},allow_redirects=True)
m=re.search(r'value="(http[^"]+reset\.php\?token=([a-f0-9]{64}))"',r.text); check("owner link shown once", m is not None)
link=m.group(1); tok=m.group(2); path="/reset.php?token="+tok
r2=O.get(BASE+"/people.php"); check("link is not shown again on reload", tok not in r2.text)
check("history list says made by Olive and not used yet", "Mia Member: link made by Olive Owner" in r2.text and "not used yet" in r2.text)
db=sqlite3.connect(DB); h=db.execute("select token_hash from password_resets").fetchall()
check("only the hash is stored", all(len(x[0])==64 and x[0]!=tok for x in h))
check("owner link expiry is 24 hours", abs(db.execute("select expires_at-created_at from password_resets order by id desc limit 1").fetchone()[0]-86400)<5)
# member can't make links
r=M.post(BASE+"/people.php",data={"csrf":csrf(M,"/account.php")[0],"user_id":str(mid),"action":"reset_link"},allow_redirects=False); check("a member can't use the owner action", r.status_code in (403,404,302) and True)
# reset page
P=requests.Session(); r=P.get(BASE+path); check("reset page opens for a good link", "Choose a new password" in r.text and "mia@example.com" in r.text)
t,_=csrf(P,path)
r=P.post(BASE+"/reset.php",data={"csrf":t,"token":tok,"password":"mia.member99","confirm":"mia.member99"}); check("reset refuses a password built from the email", "too easy to guess" in r.text)
r=P.post(BASE+"/reset.php",data={"csrf":t,"token":tok,"password":"short","confirm":"short"}); check("reset refuses a short password", "at least 10" in r.text)
r=P.post(BASE+"/reset.php",data={"csrf":t,"token":tok,"password":"one thing here","confirm":"another thing"}); check("reset refuses mismatched copies", "do not match" in r.text)
check("the link still works after those mistakes", "Choose a new password" in P.get(BASE+path).text)
mia_old=M  # Mia's logged-in session
r=P.post(BASE+"/reset.php",data={"csrf":t,"token":tok,"password":"lemon-train-borrow-42","confirm":"lemon-train-borrow-42"},allow_redirects=False)
check("success redirects to login", r.status_code==302 and "login.php" in r.headers.get("Location",""))
check("login page shows the message", "password was changed" in P.get(BASE+"/login.php").text)
check("this reset did NOT log anyone in", "Log in" in P.get(BASE+"/index.php",allow_redirects=True).text)
check("old password no longer works", login("mia@example.com","correct horse 2")[1].status_code==200)
s,r=login("mia@example.com","lemon-train-borrow-42"); check("new password works", r.status_code==302)
check("Mia's earlier login was ended", "login.php" in mia_old.get(BASE+"/index.php",allow_redirects=False).headers.get("Location",""))
r=requests.get(BASE+path); check("the link can't be used twice", "invalid, has expired" in r.text)
r=requests.post(BASE+"/reset.php",data={"token":tok,"password":"x"*12,"confirm":"x"*12}); check("posting to a spent link is refused", "invalid, has expired" in r.text)
check("history says used", "used " in O.get(BASE+"/people.php").text)
# expired link
tok2=php('echo reset_create(%d, null, 60);'%mid); db.execute("update password_resets set expires_at=? where token_hash=?",(int(time.time())-5,__import__("hashlib").sha256(tok2.encode()).hexdigest())); db.commit()
check("expired link refused", "invalid, has expired" in requests.get(BASE+"/reset.php?token="+tok2).text)
# newer link replaces older
a=php('echo reset_create(%d, %d, 3600);'%(mid,oid)); b=php('echo reset_create(%d, %d, 3600);'%(mid,oid))
check("a newer link makes the older one useless", "invalid, has expired" in requests.get(BASE+"/reset.php?token="+a).text and "Choose a new password" in requests.get(BASE+"/reset.php?token="+b).text)
check("junk tokens refused", "invalid, has expired" in requests.get(BASE+"/reset.php?token=nothex").text and "invalid, has expired" in requests.get(BASE+"/reset.php").text)
# disabled account link
t,_=csrf(O,"/people.php"); O.post(BASE+"/people.php",data={"csrf":t,"user_id":str(mid),"action":"disable"})
check("link dead once the account is switched off", "invalid, has expired" in requests.get(BASE+"/reset.php?token="+b).text)
O.post(BASE+"/people.php",data={"csrf":t,"user_id":str(mid),"action":"enable"})
# ---- email ON: forgot flow ----
set_cfg(MAILCFG); fake_smtp.MSGS.clear()
r=requests.get(BASE+"/forgot.php"); check("forgot page shows the form when email is on", "Send me a link" in r.text)
def ask(email,s=None):
    s=s or requests.Session(); t,_=csrf(s,"/forgot.php"); return s.post(BASE+"/forgot.php",data={"csrf":t,"email":email})
r1=ask("zed@example.com"); r2=ask("nobody@example.com"); r3=ask("not an email")
norm=lambda x: re.sub(r'name="csrf" value="[a-f0-9]+"','',x.split("<main>")[1].split("</main>")[0])
check("the answer is identical for real, unknown and junk addresses", norm(r1.text)==norm(r2.text)==norm(r3.text) and "on its way" in r1.text)
time.sleep(0.5); msgs=list(fake_smtp.MSGS)
check("exactly one email, to Zed", len(msgs)==1 and "zed@example.com" in str(msgs[0]["rcpt"]), msgs and msgs[0].get("rcpt"))
b0=body(msgs[0]) if msgs else ""
check("email has greeting, once-only/expiry wording, the site link and the ignore line", "Hi Zed Second" in b0 and "works once" in b0 and "60 minutes" in b0 and "https://example.test/collab/reset.php?token=" in b0 and "ignore this email" in b0, b0)
ztok=re.search(r"token=([a-f0-9]{64})",b0).group(1)
check("emailed link expires in 60 minutes", abs(db.execute("select expires_at-created_at from password_resets where created_by is null order by id desc limit 1").fetchone()[0]-3600)<5)
check("history says asked for by email", "Zed Second: asked for by email" in O.get(BASE+"/people.php").text)
r=requests.post(BASE+"/reset.php",data={"token":ztok,"password":"x"},allow_redirects=False); 
Z=requests.Session(); t,_=csrf(Z,"/reset.php?token="+ztok)
fake_smtp.MSGS.clear(); r=Z.post(BASE+"/reset.php",data={"csrf":t,"token":ztok,"password":"harbour light 77x","confirm":"harbour light 77x"},allow_redirects=False)
time.sleep(0.5); check("reset worked and a 'was changed' email went to Zed", r.status_code==302 and len(fake_smtp.MSGS)==1 and "was just changed" in body(fake_smtp.MSGS[0]), len(fake_smtp.MSGS))
# disabled accounts get nothing
O.post(BASE+"/people.php",data={"csrf":csrf(O,"/people.php")[0],"user_id":str(mid),"action":"disable"}); fake_smtp.MSGS.clear(); ask("mia@example.com"); time.sleep(0.4)
check("a switched-off account gets no email (same page shown)", len(fake_smtp.MSGS)==0)
O.post(BASE+"/people.php",data={"csrf":csrf(O,"/people.php")[0],"user_id":str(mid),"action":"enable"})
# throttle: 3 per email per hour
fake_smtp.MSGS.clear(); S=requests.Session()
for i in range(5): ask("mia@example.com",S)
time.sleep(0.6); check("at most 3 emails per address per hour (4th and 5th silently dropped)", len(fake_smtp.MSGS)<=3 and len(fake_smtp.MSGS)>=1, len(fake_smtp.MSGS))
check("throttled answer looks the same", "on its way" in ask("mia@example.com",S).text)
# csrf
r=requests.post(BASE+"/forgot.php",data={"email":"zed@example.com"}); check("forgot POST without CSRF is refused", r.status_code in (400,403) or "on its way" not in r.text, r.status_code)
# headers
r=requests.get(BASE+"/forgot.php"); check("forgot page carries the robots header", "noindex" in r.headers.get("X-Robots-Tag",""))
check("no reset secrets in the error log", not os.path.exists(PRIV+"/data/error.log") or os.path.getsize(PRIV+"/data/error.log")==0, open(PRIV+"/data/error.log").read()[:300] if os.path.exists(PRIV+"/data/error.log") else "")
check("schema is 19", int(db.execute("pragma user_version").fetchone()[0])==19)
set_cfg("")
print("\n%d/%d passed"%(sum(res),len(res))); sys.exit(0 if all(res) else 1)

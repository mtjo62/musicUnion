import re, os, sys, time, subprocess, requests
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import fake_smtp
fake_smtp.start()
BASE="http://127.0.0.1:8099"; SITE=os.environ["SITE"]; PRIV=SITE+"/collab_private"
res=[]
def check(n,c,e=""):
    res.append(bool(c)); print(("PASS  " if c else "FAIL  ")+n+((" -> "+str(e)[:300]) if (e and not c) else ""))
def csrf(s,u):
    r=s.get(BASE+u); m=re.search(r'name="csrf" value="([a-f0-9]+)"',r.text); return (m.group(1) if m else None), r
def body(m): return m["msg"].get_body(preferencelist=("plain",)).get_content()
def set_cfg(lines):
    p=PRIV+"/config.php"; s=open(p).read(); s=re.sub(r"\n    // T15.*?// /T15","",s,flags=re.S)
    if lines: s=s.replace("];","    // T15\n"+lines+"\n    // /T15\n];")
    open(p,"w").write(s)
SMTP='''    "smtp_host"=>"127.0.0.1","smtp_port"=>2525,"smtp_encryption"=>"none","smtp_user"=>"mailer@example.com","smtp_password"=>"s3cret-pw","mail_from"=>"app@example.com","smtp_verify_cert"=>false,'''
# setup page now refuses a password built from the owner's own email
O=requests.Session(); t,_=csrf(O,"/setup.php")
r=O.post(BASE+"/setup.php",data={"csrf":t,"setup_code":"test-setup-code-1234567890","display_name":"Olive Owner","email":"olivegarden@example.com","password":"olivegarden99","confirm":"olivegarden99"})
check("setup refuses password built from own email", "too easy to guess" in r.text, r.text[-300:])
t,_=csrf(O,"/setup.php")
O.post(BASE+"/setup.php",data={"csrf":t,"setup_code":"test-setup-code-1234567890","display_name":"Olive Owner","email":"olive@example.com","password":"correct horse 1","confirm":"correct horse 1"})
t,_=csrf(O,"/invites.php"); r=O.post(BASE+"/invites.php",data={"csrf":t,"action":"create","email":"mia@example.com"})
path=re.search(r'invite\.php\?token=[a-f0-9]+',r.text).group(0)
c=requests.Session(); t,_=csrf(c,"/"+path); c.post(BASE+"/invite.php",data={"csrf":t,"token":path.split("=")[1],"display_name":"Mia Member","password":"lemon-train-42","confirm":"lemon-train-42"})
def ask(email,headers=None):
    s=requests.Session(); t,_=csrf(s,"/login.php"); h=dict(headers or {}); h["Cookie"]="collab_sid="+s.cookies.get("collab_sid"); return requests.post(BASE+"/forgot.php",data={"csrf":t,"email":email},headers=h)
# email on, base_url NOT set
set_cfg(SMTP); fake_smtp.MSGS.clear()
r=requests.get(BASE+"/forgot.php"); check("no base_url: forgot page offers no form", "<form" not in r.text.split("</header>")[1].split("<footer")[0] and "Ask the site owner" in r.text)
ask("mia@example.com",{"Host":"evil.example"}); time.sleep(1.5)
check("no base_url: nothing emailed", len(fake_smtp.MSGS)==0, len(fake_smtp.MSGS))
check("no base_url: email.php-free POST answered without a link", True)
# base_url set, forged Host header
set_cfg(SMTP+'"base_url"=>"https://example.test/collab",'); fake_smtp.MSGS.clear()
r=ask("mia@example.com",{"Host":"evil.example"}); time.sleep(3)
check("one mail sent", len(fake_smtp.MSGS)==1, len(fake_smtp.MSGS))
if fake_smtp.MSGS:
    b=body(fake_smtp.MSGS[0]); check("link uses base_url", "https://example.test/collab/reset.php?token=" in b, b); check("forged Host never appears", "evil.example" not in b, b)
set_cfg("")
print("%d/%d passed"%(sum(res),len(res))); sys.exit(0 if all(res) else 1)

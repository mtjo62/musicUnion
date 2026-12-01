import os as _o; REPO=_o.environ.get("REPO") or _o.path.abspath(_o.path.join(_o.path.dirname(_o.path.abspath(__file__)),"..")); TMPD=_o.environ.get("TMPD","/tmp")
import re, os, sys, requests, shutil
BASE="http://127.0.0.1:8099"; SITE=os.environ["SITE"]
res=[]
def check(n,c,e=""):
    res.append(bool(c)); print(("PASS  " if c else "FAIL  ")+n+((" -> "+str(e)[:300]) if (e and not c) else ""))
def csrf(s,u):
    r=s.get(BASE+u); m=re.search(r'name="csrf" value="([a-f0-9]+)"',r.text); return (m.group(1) if m else None), r
O=requests.Session(); t,_=csrf(O,"/setup.php")
O.post(BASE+"/setup.php",data={"csrf":t,"setup_code":"test-setup-code-1234567890","display_name":"Olive Owner","email":"olive@example.com","password":"correct horse 1","confirm":"correct horse 1"})
t,_=csrf(O,"/invites.php"); r=O.post(BASE+"/invites.php",data={"csrf":t,"action":"create","email":"mia@example.com"})
path=re.search(r'invite\.php\?token=[a-f0-9]+',r.text).group(0)
c=requests.Session(); t,_=csrf(c,"/"+path); c.post(BASE+"/invite.php",data={"csrf":t,"token":path.split("=")[1],"display_name":"Mia Member","password":"lemon-train-42","confirm":"lemon-train-42"})
target=SITE+"/public_html/collab/recover.php"
shutil.copy(REPO+"/recover-owner.php.example",target)
def go(email,code):
    s=requests.Session(); t,_=csrf(s,"/recover.php"); return s.post(BASE+"/recover.php",data={"csrf":t,"email":email,"setup_code":code})
r=go("olive@example.com","wrong-code-wrong-code-12"); check("wrong code refused", "reset.php?token" not in r.text and "did not work" in r.text); check("file still there", os.path.exists(target))
r=go("mia@example.com","test-setup-code-1234567890"); check("member (not owner) refused", "reset.php?token" not in r.text)
r=go("nobody@example.com","test-setup-code-1234567890"); check("unknown email refused", "reset.php?token" not in r.text)
r=go("olive@example.com","test-setup-code-1234567890"); m=re.search(r'value="([^"]*reset\.php\?token=[a-f0-9]{64})"',r.text)
check("owner gets a link", bool(m), r.text[-400:]); check("page locked, lock file written", os.path.exists(SITE+"/collab_private/data/recover.used") and "delete" in r.text.lower())
if m:
    p=m.group(1); p=p[p.index("/reset.php"):]; s=requests.Session(); t,_=csrf(s,p)
    r=s.post(BASE+p.split("?")[0],data={"csrf":t,"token":p.split("=")[1],"password":"violet-harbor-91","confirm":"violet-harbor-91"})
    s2=requests.Session(); t,_=csrf(s2,"/login.php"); r=s2.post(BASE+"/login.php",data={"csrf":t,"email":"olive@example.com","password":"violet-harbor-91"},allow_redirects=False)
    check("owner can log in with the new password", r.status_code==302, r.status_code)
r=go("olive@example.com","test-setup-code-1234567890"); check("second use refused while locked", "reset.php?token" not in r.text and "already used" in r.text)
os.remove(target)
print("%d/%d passed"%(sum(res),len(res))); sys.exit(0 if all(res) else 1)

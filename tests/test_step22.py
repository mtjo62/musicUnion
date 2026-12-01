# FILE: tests/test_step22.py  --  step 22: optional "session_name" for a second copy of the app on the same address
# LICENCE: GNU AGPL v3 or later (see LICENSE.txt). Copyright (C) 2026 Mike Jordan.
import re, os, sys, subprocess, tempfile, requests
BASE="http://127.0.0.1:8099"; SITE=os.environ["SITE"]
HERE=os.path.dirname(os.path.abspath(__file__))
res=[]
def check(n,c,e=""):
    res.append(bool(c)); print(("PASS  " if c else "FAIL  ")+n+((" -> "+str(e)[:300]) if (e and not c) else ""))
def restart(extra):
    f=tempfile.NamedTemporaryFile("w",suffix=".txt",delete=False); f.write(extra); f.close()
    subprocess.run(["bash",HERE+"/run_site.sh",SITE,f.name],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL); os.unlink(f.name)
def cookie_names(extra):
    restart(extra); s=requests.Session(); r=s.get(BASE+"/login.php"); return r.status_code, [c.name for c in s.cookies]
# default: no setting -> the normal cookie name
code,names=cookie_names("")
check("default cookie is collab_sid", code==200 and names==["collab_sid"], names)
# custom name is used
code,names=cookie_names('    "session_name" => "demo_sid",\n')
check("custom name demo_sid is used", code==200 and names==["demo_sid"], names)
# bad names fall back safely
for bad in ["bad name!","1abc","x"*40,""]:
    code,names=cookie_names('    "session_name" => %s,\n'%repr(bad).replace("'",'"'))
    check("invalid name %r falls back to collab_sid"%bad[:12], code==200 and names==["collab_sid"], names)
# a full login works with the custom name, and the old name is ignored
restart('    "session_name" => "demo_sid",\n')
O=requests.Session(); r=O.get(BASE+"/setup.php"); t=re.search(r'name="csrf" value="([a-f0-9]+)"',r.text).group(1)
O.post(BASE+"/setup.php",data={"csrf":t,"setup_code":"test-setup-code-1234567890","display_name":"Olive Owner","email":"olive@example.com","password":"correct horse 1","confirm":"correct horse 1"})
r=O.get(BASE+"/"); check("logged in with the custom cookie name", "Log out" in r.text and [c.name for c in O.cookies]==["demo_sid"], [c.name for c in O.cookies])
sid=O.cookies.get("demo_sid")
r=requests.get(BASE+"/",headers={"Cookie":"collab_sid="+sid}); check("the default cookie name does not log in", "Log out" not in r.text)
r=requests.get(BASE+"/",headers={"Cookie":"demo_sid="+sid}); check("the custom cookie name does log in", "Log out" in r.text)
# two copies, two names: one cookie of each can coexist in one browser
check("config.example.php documents session_name", "session_name" in open(os.environ.get("REPO",os.path.join(HERE,".."))+"/config.example.php").read())
print("%d/%d passed"%(sum(res),len(res))); sys.exit(0 if all(res) else 1)

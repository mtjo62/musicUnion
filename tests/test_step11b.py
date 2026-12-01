import os as _o; REPO=_o.environ.get("REPO") or _o.path.abspath(_o.path.join(_o.path.dirname(_o.path.abspath(__file__)),"..")); TMPD=_o.environ.get("TMPD","/tmp")
import time, re, os, sys, requests, html
BASE="http://127.0.0.1:8099"
res=[]
def check(n,c,extra=""):
    res.append(bool(c)); print(("PASS  " if c else "FAIL  ")+n+(("  -> "+str(extra)) if (extra and not c) else ""))
def csrf(s,u):
    r=s.get(BASE+u); m=re.search(r'name="csrf" value="([a-f0-9]+)"',r.text); return (m.group(1) if m else None), r
A=requests.Session(); t,_=csrf(A,"/setup.php")
A.post(BASE+"/setup.php",data={"csrf":t,"setup_code":"test-setup-code-1234567890","display_name":"Alice","email":"alice@example.com","password":"correct horse 1","confirm":"correct horse 1"})
t,_=csrf(A,"/project_new.php"); r=A.post(BASE+"/project_new.php",data={"csrf":t,"title":"P","note":""}); pid=int(re.search(r"id=(\d+)",r.url).group(1))
r=A.get(BASE+f"/version_new.php?id={pid}"); T=r.text
check("form carries data-max-bytes (1 MB test limit) and text", 'data-max-bytes="1048576"' in T and 'data-max-text="1.0 MB"' in T, re.findall(r'data-max[^ >]*',T))
check("warning box exists, hidden, role=alert", re.search(r'<p class="error" id="size-warning" role="alert" hidden>',T) is not None)
check("script tag present, same-site src (CSP ok)", '<script src="upload_check.js"></script>' in T)
check("no inline script on the page", not re.search(r"<script(?![^>]*src=)",T))
js=requests.get(BASE+"/upload_check.js"); check("upload_check.js served 200 as JavaScript", js.status_code==200 and "javascript" in js.headers.get("Content-Type",""), js.headers.get("Content-Type"))
check("CSP still script-src 'self'", "script-src 'self'" in r.headers.get("Content-Security-Policy",""))
# no-JS path unchanged: server still explains an over-limit file
t,_=csrf(A,f"/version_new.php?id={pid}")
r=A.post(BASE+f"/version_new.php?id={pid}",data={"csrf":t,"stage":"Demo"},files={"audio":("a.mp3",b"ID3\x03\x00"+b"\x00"*(1100*1024))})
check("server-side check still explains the limit (no JS)", "limit is" in html.unescape(r.text) or "larger than this server accepts" in html.unescape(r.text))
# browser check
from playwright.sync_api import sync_playwright
big=b"ID3\x03\x00"+b"\x00"*(1500*1024); small=b"ID3\x03\x00"+b"\x00"*3000
open(TMPD+"/big.mp3","wb").write(big); open(TMPD+"/small.mp3","wb").write(small)
with sync_playwright() as p:
    b=p.chromium.launch(); pg=b.new_page(); pg.goto(BASE+"/login.php")
    pg.fill("input[name=email]","alice@example.com"); pg.fill("input[name=password]","correct horse 1"); pg.press("input[name=password]","Enter")
    pg.goto(BASE+f"/version_new.php?id={pid}")
    check("warning hidden at first", not pg.is_visible("#size-warning"))
    pg.set_input_files("input[type=file]",TMPD+"/big.mp3")
    check("big file: message appears at once", pg.is_visible("#size-warning") and "limit here is" in pg.inner_text("#size-warning"), pg.inner_text("#size-warning"))
    reqs=[]; pg.on("request",lambda rq: reqs.append(rq) if rq.method=="POST" else None)
    pg.click("form[data-max-bytes] button[type=submit]"); time.sleep(0.8)
    check("big file: submit blocked, no POST sent, still on form", not reqs and "version_new.php" in pg.url and pg.is_visible("#size-warning"))
    pg.set_input_files("input[type=file]",TMPD+"/small.mp3")
    check("small file: message goes away", not pg.is_visible("#size-warning"))
    pg.click("form[data-max-bytes] button[type=submit]"); pg.wait_for_load_state(); time.sleep(0.5)
    check("small file: upload goes through", "Version uploaded" in pg.inner_text("body"), pg.inner_text("body")[:200])
    b.close()
print(sum(res),"/",len(res)); sys.exit(0 if all(res) else 1)

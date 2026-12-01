import os as _o; REPO=_o.environ.get("REPO") or _o.path.abspath(_o.path.join(_o.path.dirname(_o.path.abspath(__file__)),"..")); TMPD=_o.environ.get("TMPD","/tmp")
import re, os, subprocess, time, html, requests, sys
import layout_seed as L
SP=os.path.dirname(os.path.abspath(__file__)); B=L.B
res=[]
def check(n,c,extra=""):
    res.append(bool(c)); print(("PASS  " if c else "FAIL  ")+n+(("  -> "+str(extra)) if (extra and not c) else ""))
subprocess.run(["bash",SP+"/run_site.sh",TMPD+"/site_f11"],capture_output=True)
pid=L.seed()   # 6 versions
A=requests.Session()
def csrf(u):
    r=A.get(B+u); return re.search(r'name="csrf" value="([a-f0-9]+)"',r.text).group(1)
r=A.get(B+"/login.php"); t=re.search(r'name="csrf" value="([a-f0-9]+)"',r.text).group(1); A.post(B+"/login.php",data={"csrf":t,"email":"joe@example.com","password":"correct horse 1"})
time.sleep(1.1)
A.post(B+f"/version_new.php?id={pid}",data={"csrf":csrf(f"/version_new.php?id={pid}"),"stage":"Master","title":"Master","source_version":"1"},files={"audio":("a.mp3",b"ID3\x03\x00"+b"\x00"*3000)})
T=A.get(B+f"/project.php?id={pid}").text
check("7 versions: control says Older versions (4)", "Older versions (4)" in T, re.findall(r"Older versions \(\d+\)",T))
d=T[T.index('<details class="older"'):T.index("</details>",T.index('<details class="older"'))]
newest=T[:T.index('<details class="older"')]
check("newest 3 (v7,v6,v5) are outside the control", all(f'id="v{n}"' in newest for n in (7,6,5)) and not any(f'id="v{n}"' in newest for n in (4,3,2,1)))
check("older 4 (v4..v1) are inside it", all(f'id="v{n}"' in d for n in (4,3,2,1)))
check("'made from v1' (v7) points at the older-versions control", 'href="#older-versions">v1</a>' in T)
check("two-column layout wrappers present and balanced", T.count('<div class="cols">')==1 and T.count('<aside class="col-side">')==1 and T.count("</aside>")==1)
check("scroll box is a labelled, focusable region", 'role="region" aria-label="Versions, newest first" tabindex="0"' in T)
# fewer versions: no control
r=A.post(B+"/project_new.php",data={"csrf":csrf("/project_new.php"),"title":"Small","note":""}); p2=int(re.search(r"id=(\d+)",r.url).group(1))
for i in range(3):
    time.sleep(1.1); A.post(B+f"/version_new.php?id={p2}",data={"csrf":csrf(f"/version_new.php?id={p2}"),"stage":"Demo","title":f"t{i}"},files={"audio":("a.mp3",b"ID3\x03\x00"+b"\x00"*3000)})
T2=A.get(B+f"/project.php?id={p2}").text
check("3 versions: no 'Older versions' control", "Older versions" not in T2 and T2.count('class="version"')==3)
r=A.post(B+"/project_new.php",data={"csrf":csrf("/project_new.php"),"title":"Empty","note":""}); p3=int(re.search(r"id=(\d+)",r.url).group(1))
T3=A.get(B+f"/project.php?id={p3}").text
check("no versions: no empty scroll box", "versions-scroll" not in T3 and "No versions yet" in T3)
from playwright.sync_api import sync_playwright
with sync_playwright() as p:
    b=p.chromium.launch()
    for nm,w in (("phone",380),("desktop",1440)):
        pg=b.new_page(viewport={"width":w,"height":900}); pg.goto(B+"/login.php")
        pg.fill("input[name=email]","joe@example.com"); pg.fill("input[name=password]","correct horse 1"); pg.press("input[name=password]","Enter"); pg.wait_for_load_state()
        pg.goto(B+f"/project.php?id={pid}")
        check(f"{nm}: older versions hidden until opened", not pg.is_visible("#v1") and pg.is_visible("#v7"))
        pg.click("details.older > summary"); time.sleep(.2)
        check(f"{nm}: tapping the control shows them", pg.is_visible("#v1"))
        check(f"{nm}: no sideways scrolling", not pg.evaluate("document.documentElement.scrollWidth>document.documentElement.clientWidth"))
        if nm=="phone": check("phone: no inner scroll box", pg.evaluate("getComputedStyle(document.querySelector('.versions-scroll')).overflowY")=="visible")
        else: check("desktop: inner scroll box active", pg.evaluate("getComputedStyle(document.querySelector('.versions-scroll')).overflowY")=="auto")
        pg.screenshot(path=f"f11_{nm}.png")
    b.close()
subprocess.run(["pkill","-f","php -S 127.0.0.1:8099"])
print(sum(res),"/",len(res)); sys.exit(0 if all(res) else 1)

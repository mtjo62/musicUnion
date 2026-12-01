import os as _o; REPO=_o.environ.get("REPO") or _o.path.abspath(_o.path.join(_o.path.dirname(_o.path.abspath(__file__)),"..")); TMPD=_o.environ.get("TMPD","/tmp")
import re, os, subprocess, time, requests, sys
import layout_seed as L
SP=os.path.dirname(os.path.abspath(__file__)); B=L.B
res=[]
def check(n,c,extra=""):
    res.append(bool(c)); print(("PASS  " if c else "FAIL  ")+n+(("  -> "+str(extra)) if (extra and not c) else ""))
subprocess.run(["bash",SP+"/run_site.sh",TMPD+"/site_g11"],capture_output=True)
pid=L.seed()
def login(em,pw):
    s=requests.Session(); r=s.get(B+"/login.php"); t=re.search(r'name="csrf" value="([a-f0-9]+)"',r.text).group(1)
    s.post(B+"/login.php",data={"csrf":t,"email":em,"password":pw}); return s
O=login("joe@example.com","correct horse 1"); M=login("bill@example.com","correct horse 2")
T=O.get(B+"/index.php").text
nav=T[T.index("<nav"):T.index("</nav>")]
check("owner nav holds only Projects, Account, Log out", all(x in nav for x in ("index.php","account.php","Log out")) and not any(x in nav for x in ("people.php","invites.php","storage.php","email.php")))
menu=T[T.index('<details class="menu"'):T.index("</details>",T.index('<details class="menu"'))]
check("owner has an Admin menu with People, Invites, Storage, Email", all(f'href="{x}.php"' in menu for x in ("people","invites","storage","email")) and "Admin" in menu)
check("menu has the text label and no icon (burger removed in 13d)", "<svg" not in menu and "Admin settings</summary>" in menu)
check("nav is labelled for screen readers", 'aria-label="Main"' in T)
TM=M.get(B+"/index.php").text
check("member sees no Admin menu and no admin links", 'class="menu"' not in TM and not any(f'href="{x}.php"' in TM for x in ("people","invites","storage","email")))
check("member still sees Logged in as, Projects, Account, Log out", "Logged in as Bill Billy" in TM and "Log out" in TM and "account.php" in TM)
check("admin pages still reachable by the owner", all(O.get(B+f"/{x}.php").status_code==200 for x in ("people","invites","storage","email")))
check("...and still refused to a member", all(M.get(B+f"/{x}.php").status_code in (403,404) for x in ("people","invites","storage","email")))
from playwright.sync_api import sync_playwright
with sync_playwright() as p:
    b=p.chromium.launch()
    for nm,w in (("phone",380),("tablet",820),("desktop",1440)):
        pg=b.new_page(viewport={"width":w,"height":420}); pg.goto(B+"/login.php")
        pg.fill("input[name=email]","joe@example.com"); pg.fill("input[name=password]","correct horse 1"); pg.press("input[name=password]","Enter"); pg.wait_for_load_state()
        check(f"{nm}: menu closed at first, links hidden", not pg.is_visible("a[href='people.php']"))
        pg.screenshot(path=f"g11_{nm}_closed.png",clip={"x":0,"y":0,"width":w,"height":170})
        pg.keyboard.press("Tab")  # skip nothing yet; focus the summary by script for a keyboard test
        pg.focus("details.menu summary"); pg.keyboard.press("Enter"); time.sleep(.2)
        check(f"{nm}: keyboard (Enter) opens it and shows the links", pg.is_visible("a[href='people.php']") and pg.is_visible("a[href='email.php']"))
        check(f"{nm}: no sideways scrolling when open", not pg.evaluate("document.documentElement.scrollWidth>document.documentElement.clientWidth"))
        pg.screenshot(path=f"g11_{nm}_open.png",clip={"x":0,"y":0,"width":w,"height":230})
    b.close()
subprocess.run(["pkill","-f","php -S 127.0.0.1:8099"])
print(sum(res),"/",len(res)); sys.exit(0 if all(res) else 1)

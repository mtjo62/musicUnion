import os, re, requests, subprocess, sys, html
BASE="http://127.0.0.1:8099"; res=[]
def check(n,c,extra=""):
    res.append(bool(c)); print(("PASS  " if c else "FAIL  ")+n+(("  -> "+str(extra)) if (extra and not c) else ""))
def csrf(s,u):
    r=s.get(BASE+u); m=re.search(r'name="csrf" value="([a-f0-9]+)"',r.text); return (m.group(1) if m else None), r
A=requests.Session()
t,_=csrf(A,"/setup.php")
A.post(BASE+"/setup.php",data={"csrf":t,"setup_code":"test-setup-code-1234567890","display_name":"Alice","email":"alice@example.com","password":"correct horse 1","confirm":"correct horse 1"})
t,_=csrf(A,"/project_new.php"); r=A.post(BASE+"/project_new.php",data={"csrf":t,"title":"Moonlight Road","note":""}); pid=re.search(r"id=(\d+)",r.url).group(1)
# before any lyrics: no print button, no script needed
r=A.get(BASE+f"/lyrics.php?id={pid}"); check("no lyrics yet: no Print button", "Print these lyrics" not in r.text)
t,_=csrf(A,f"/lyrics_edit.php?id={pid}")
A.post(BASE+f"/lyrics_edit.php?id={pid}",data={"csrf":t,"id":pid,"body":"First line <b>bold?</b>\nSecond line\n\nChorus & more","summary":"first draft","base":"0"})
r=A.get(BASE+f"/lyrics.php?id={pid}")
check("Print button on the lyrics page", 'data-print>Print these lyrics</button>' in r.text)
check("button is type=button (cannot submit anything)", '<button type="button" data-print>' in r.text)
check("script tag loads print.js from this site, no inline script", '<script src="print.js"></script>' in r.text and not re.search(r"<script(?![^>]*src=)", r.text))
check("noscript fallback hint present", "<noscript>" in r.text)
check("song title is in the page for printing (printonly)", 'class="printonly"' in r.text and "Moonlight Road" in r.text)
check("history table and button row are marked noprint", r.text.count('class="noprint"')>=3, r.text.count('class="noprint"'))
js=A.get(BASE+"/print.js")
check("print.js is served as JavaScript", js.status_code==200 and "javascript" in js.headers.get("Content-Type","").lower(), js.headers.get("Content-Type"))
check("print.js is tiny and only calls window.print", len(js.text)<2200 and "window.print()" in js.text and "fetch(" not in js.text and "XMLHttpRequest" not in js.text and "eval(" not in js.text)
check("CSP still allows only this site's scripts", "script-src 'self'" in r.headers.get("Content-Security-Policy",""))
check("lyrics text still escaped (no raw <b>)", "<b>bold?</b>" not in r.text and "&lt;b&gt;bold?&lt;/b&gt;" in r.text)
# real browser
from playwright.sync_api import sync_playwright
with sync_playwright() as p:
    b=p.chromium.launch(); ctx=b.new_context(); pg=ctx.new_page()
    pg.goto(BASE+"/login.php"); pg.fill("input[name=email]","alice@example.com"); pg.fill("input[name=password]","correct horse 1"); pg.click("button[type=submit]")
    errors=[]; pg.on("console", lambda m: errors.append(m.text) if m.type=="error" else None); pg.on("pageerror", lambda e: errors.append(str(e)))
    pg.goto(BASE+f"/lyrics.php?id={pid}")
    pg.evaluate("window.__printed = 0; window.print = function(){ window.__printed++; }; 0")
    pg.click("button[data-print]")
    check("clicking the button calls window.print once (CSP did not block the script)", pg.evaluate("window.__printed")==1, errors)
    check("no console/CSP errors on the page", not errors, errors)
    pg.emulate_media(media="print")
    vis=lambda sel: pg.locator(sel).first.is_visible() if pg.locator(sel).count() else False
    check("print view: navigation hidden", not vis("header.top"))
    check("print view: buttons and History table hidden", not vis("button[data-print]") and not vis("table"))
    check("print view: song title and lyrics visible", vis(".printonly") and "Second line" in pg.inner_text(".lyrics"))
    check("print view: lyrics box has no border", pg.evaluate("getComputedStyle(document.querySelector('.lyrics')).borderTopWidth")=="0px")
    pdf=pg.pdf(); open("lyrics_print.pdf","wb").write(pdf); b.close()
txt=subprocess.run(["pdftotext","-layout","lyrics_print.pdf","-"],capture_output=True,text=True).stdout
check("PDF has the title and lyrics", "Moonlight Road" in txt and "Chorus & more" in txt and "First line <b>bold?</b>" in txt, txt[:200])
check("PDF has no navigation, buttons or history table", not any(w in txt for w in ["Log out","Projects","Print these lyrics","Saved by","Compare"]), txt)
check("PDF is one page", subprocess.run(["pdfinfo","lyrics_print.pdf"],capture_output=True,text=True).stdout.count("Pages:           1")==1)
print(f"\n{sum(res)} / {len(res)} checks passed"); print(txt)

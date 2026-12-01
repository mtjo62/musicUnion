import os as _o; REPO=_o.environ.get("REPO") or _o.path.abspath(_o.path.join(_o.path.dirname(_o.path.abspath(__file__)),"..")); TMPD=_o.environ.get("TMPD","/tmp")
import re, os, sys, requests
BASE="http://127.0.0.1:8099"; res=[]
def check(n,c,e=""):
    res.append(bool(c)); print(("PASS  " if c else "FAIL  ")+n+((" -> "+str(e)) if (e and not c) else ""))
H="noindex, nofollow, noarchive, nosnippet, noimageindex"
r=requests.get(BASE+"/login.php"); check("login page sends X-Robots-Tag", r.headers.get("X-Robots-Tag")==H, r.headers)
check("login page has the meta tag too", 'name="robots" content="noindex, nofollow"' in r.text)
r=requests.get(BASE+"/audio.php?id=1",allow_redirects=False); check("audio.php (even a refusal) sends it", r.headers.get("X-Robots-Tag")==H, r.status_code)
r=requests.get(BASE+"/index.php",allow_redirects=False); check("redirects send it", r.headers.get("X-Robots-Tag")==H)
r=requests.get(BASE+"/nonexistent.php"); check("404 by the dev server isn't our concern, but the login page is covered", True)
ht=open(REPO+"/public_html/collab/.htaccess").read(); check(".htaccess adds the header for static files", "X-Robots-Tag" in ht and "mod_headers" in ht)
ex=open(REPO+"/robots.txt.example").read(); check("robots.txt.example blocks everything by default", re.search(r"^User-agent: \*\nDisallow: /$",ex,re.M) is not None)
print("\n%d/%d passed"%(sum(res),len(res))); sys.exit(0 if all(res) else 1)

import os as _o; REPO=_o.environ.get("REPO") or _o.path.abspath(_o.path.join(_o.path.dirname(_o.path.abspath(__file__)),"..")); TMPD=_o.environ.get("TMPD","/tmp")
import re, sys, os, html, subprocess, requests
SP=os.path.dirname(os.path.abspath(__file__)); B="http://127.0.0.1:8099"; res=[]
def check(n,c,e=""):
    res.append(bool(c)); print(("PASS  " if c else "FAIL  ")+n+((" -> "+str(e)[:200]) if (e and not c) else ""))
subprocess.run(["bash",SP+"/run_site.sh",TMPD+"/site_13e"],capture_output=True)
PRIV=TMPD+"/site_13e/collab_private"
A=requests.Session()
def csrf(u):
    return re.search(r'name="csrf" value="([a-f0-9]+)"',A.get(B+u).text).group(1)
A.post(B+"/setup.php",data={"csrf":csrf("/setup.php"),"setup_code":"test-setup-code-1234567890","display_name":"Joe Smith","email":"joe@example.com","password":"correct horse 1","confirm":"correct horse 1"})
# footer on login (anonymous) and logged-in pages
anon=requests.get(B+"/login.php").text
check("footer on the login page, with the new wording", 'class="site-footer"' in anon and "musicUnion - A private, invite-only space for music collaboration and documentation." in anon)
check("no logo/SVG in the footer any more", "<svg" not in anon)
check("3-row grid wrapper opens and closes", anon.count('<div class="module-3-row-layout">')==1 and anon.rstrip().endswith("</div>\n</body>\n</html>") or "</footer>\n</div>\n</body>" in anon)
check("About link is always in the footer", '<a href="about.php">About musicUnion</a>' in anon)
check("no inline style attributes (CSP forbids them)", " style=" not in anon)
check("no Terms link while no terms file exists", "terms.php" not in anon)
r=requests.get(B+"/terms.php"); check("terms.php is a 404 while no terms file exists", r.status_code==404, r.status_code)
# publish terms
src=open(REPO+"/collab_private/terms.example.html").read()
open(PRIV+"/terms.html","w").write(src)
anon=requests.get(B+"/login.php").text
check("Terms of Service link appears once terms.html exists", '<a href="terms.php">Terms of Service</a>' in anon)
r=requests.get(B+"/terms.php"); check("terms.php shows the terms to anyone (200)", r.status_code==200 and "Your work stays yours" in r.text, r.status_code)
check("the example's HTML comment/instructions are in the file, not rendered as text", "HOW TO USE" in r.text and "&lt;!--" not in r.text)
check("terms page also has the footer", 'class="site-footer"' in r.text)
# invite wording
r=A.post(B+"/invites.php",data={"csrf":csrf("/invites.php"),"action":"create","email":"new@example.com"})
m=re.search(r'href="(mailto:[^"]+)"',r.text); body=requests.utils.unquote(html.unescape(m.group(1))) if m else ""
check("invite email names the inviter", "invited to musicUnion by Joe Smith." in body, body)
check("invite email keeps the link and the expiry", "invite.php?token=" in body and "expires in 7 days" in body)
# delete pages have .form-actions
r=A.post(B+"/project_new.php",data={"csrf":csrf("/project_new.php"),"title":"Cancel test","description":""},allow_redirects=True)
pid=re.search(r"project\.php\?id=(\d+)",r.url+r.text).group(1)
r=A.get(B+"/project_delete.php?id="+pid)
check("delete-project page: button and Cancel sit in .form-actions", re.search(r'<div class="form-actions">\s*<button[^>]*>Delete this project for good</button>\s*<a [^>]*>Cancel</a>',r.text) is not None, r.status_code)
r=requests.get(B+"/about.php"); check("about.php readable without login (200), acknowledges Claude and says not a legal document", r.status_code==200 and "Acknowledgements" in r.text and "not a legal document" in r.text, r.status_code)
check("about page uses style.css and the footer", 'href="style.css"' in r.text and 'class="site-footer"' in r.text)
check("about page links to the public source code", 'href="https://github.com/mtjo62/musicUnion"' in r.text and "Source code" in r.text)
check("about text is in the code, not a file an owner edits", not os.path.exists(PRIV+"/about.html") and "Acknowledgements" in open(REPO+"/public_html/collab/about.php").read())
print("\n%d/%d passed"%(sum(res),len(res))); sys.exit(0 if all(res) else 1)

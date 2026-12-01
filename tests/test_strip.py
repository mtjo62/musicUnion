import os, re, subprocess, sys, tempfile, shutil, hashlib
REPO=os.environ.get("REPO") or os.path.abspath(os.path.join(os.path.dirname(os.path.abspath(__file__)),".."))
res=[]
def check(n,c,e=""):
    res.append(bool(c)); print(("PASS  " if c else "FAIL  ")+n+((" -> "+str(e)[:300]) if (e and not c) else ""))
script=os.path.join(REPO,"tools","strip-comments.php")
if not os.path.exists(script):
    print("SKIP  tools/strip-comments.php is not part of this copy"); sys.exit(0)
def tree_hash(root):
    h=hashlib.sha256()
    for r,d,f in os.walk(root):
        d.sort()
        for n in sorted(f):
            p=os.path.join(r,n); h.update(p.encode()); h.update(open(p,"rb").read())
    return h.hexdigest()
before=tree_hash(os.path.join(REPO,"public_html"))+tree_hash(os.path.join(REPO,"collab_private"))
out=tempfile.mkdtemp(); out=os.path.join(out,"copy")
r=subprocess.run(["php",script,out,"--check"],capture_output=True,text=True)
check("script runs and its own check passes", r.returncode==0 and "CHECK OK" in r.stdout, r.stdout+r.stderr)
after=tree_hash(os.path.join(REPO,"public_html"))+tree_hash(os.path.join(REPO,"collab_private"))
check("the source tree is not modified", before==after)
php=[os.path.join(r,n) for r,d,f in os.walk(os.path.join(out,"public_html")) for n in f if n.endswith(".php")]+[os.path.join(r,n) for r,d,f in os.walk(os.path.join(out,"collab_private")) for n in f if n.endswith(".php")]
check("copy has PHP files", len(php)>50, len(php))
nolic=[p for p in php if "Mike Jordan" not in open(p).read()[:400]]
check("every stripped PHP file keeps the one-line licence notice", nolic==[], nolic[:3])
big=[p for p in php if len(re.findall(r"^\s*(//|\*|/\*\*)",open(p).read(),re.M))>0]
check("no full-line comments remain in the stripped PHP files", big==[], big[:3])
check("config.example.php is untouched (its comments document the settings)", open(os.path.join(out,"config.example.php")).read()==open(os.path.join(REPO,"config.example.php")).read())
check("LICENSE.txt is carried over", os.path.exists(os.path.join(out,"LICENSE.txt")) or not os.path.exists(os.path.join(REPO,"LICENSE.txt")))
check("tests, tools, data and config.php are not copied", not any(os.path.exists(os.path.join(out,x)) for x in ["tests","tools","collab_private/config.php","collab_private/data"]))
js=open(os.path.join(out,"public_html/collab/print.js")).read()
check("JavaScript copy has no comments but keeps the code", "window.print" in js and "FILE:" not in js and "Mike Jordan" in js)
check("a non-empty output folder is refused", subprocess.run(["php",script,out],capture_output=True,text=True).stdout.startswith("The output folder must be new or empty"))
shutil.rmtree(os.path.dirname(out),ignore_errors=True)
print("%d/%d passed"%(sum(res),len(res))); sys.exit(0 if all(res) else 1)

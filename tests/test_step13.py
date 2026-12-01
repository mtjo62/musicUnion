import time, re, os, sys, sqlite3, requests, html, hashlib, glob
BASE="http://127.0.0.1:8099"; SITE=os.environ["SITE"]; PRIV=SITE+"/collab_private"; DB=PRIV+"/data/app.sqlite"
res=[]
def check(n,c,extra=""):
    res.append(bool(c)); print(("PASS  " if c else "FAIL  ")+n+(("  -> "+str(extra)) if (extra and not c) else ""))
def q(sql,*a):
    c=sqlite3.connect(DB); r=c.execute(sql,a).fetchall(); c.close(); return r
def csrf(s,u):
    r=s.get(BASE+u); m=re.search(r'name="csrf" value="([a-f0-9]+)"',r.text); return (m.group(1) if m else None), r
def page(s,u): return html.unescape(s.get(BASE+u).text)
def join(admin,email,name):
    c=requests.Session(); t,_=csrf(admin,"/invites.php"); r=admin.post(BASE+"/invites.php",data={"csrf":t,"action":"create","email":email})
    link=re.search(r'value="(http[^"]+invite\.php\?token=[a-f0-9]+)"',r.text).group(1).replace("localhost","127.0.0.1"); path=link[link.index("/invite.php"):]
    t,_=csrf(c,path); c.post(BASE+"/invite.php",data={"csrf":t,"token":path.split("=")[1],"display_name":name,"password":"correct horse 2","confirm":"correct horse 2"}); return c
def newproj(s,title):
    t,_=csrf(s,"/project_new.php"); r=s.post(BASE+"/project_new.php",data={"csrf":t,"title":title,"note":""}); return int(re.search(r"id=(\d+)",r.url).group(1))
def upload(s,p,name,content):
    t,_=csrf(s,f"/version_new.php?id={p}"); return s.post(BASE+f"/version_new.php?id={p}",data={"csrf":t,"stage":"Demo","title":"","tempo_key":"","note":""},files={"audio":(name,content)})
def reattach(s,vid,content,name=None):
    name=name or q("SELECT original_name FROM versions WHERE id=?",vid)[0][0]
    t,_=csrf(s,"/account.php"); return s.post(BASE+"/version_reattach.php",data={"csrf":t,"id":vid},files={"audio":(name,content)})
A=requests.Session(); t,_=csrf(A,"/setup.php")
A.post(BASE+"/setup.php",data={"csrf":t,"setup_code":"test-setup-code-1234567890","display_name":"Alice","email":"alice@example.com","password":"correct horse 1","confirm":"correct horse 1"})
B=join(A,"bob@example.com","Bob"); C=join(A,"carol@example.com","Carol"); D=join(A,"dan@example.com","Dan")
check("schema version 19", q("PRAGMA user_version")[0][0]==19)
p=newproj(B,"Lost Files")
t,_=csrf(B,f"/project.php?id={p}")
for uid_ in ("3","4"):
    B.post(BASE+f"/project.php?id={p}",data={"csrf":t,"action":"add_member","id":p,"user_id":uid_})
mp3a=b"ID3\x03\x00"+os.urandom(1500); mp3b=b"ID3\x03\x00"+os.urandom(1500)
upload(B,p,"a.mp3",mp3a); upload(C,p,"b.mp3",mp3b)   # v1 by Bob (creator), v2 by Carol
vs=q("SELECT id,version_number,stored_name,sha256,uploaded_by FROM versions WHERE project_id=? ORDER BY version_number",p)
check("two versions saved with fingerprints", len(vs)==2 and all(len(v[3])==64 for v in vs))
check("fingerprint = sha256 of upload", vs[0][3]==hashlib.sha256(mp3a).hexdigest())
check("nothing missing at the start: Files page says so, no banner", "All audio files are present" in page(A,"/files_check.php") and "audio file is missing" not in page(A,"/index.php"))
adir=glob.glob(PRIV+"/data/audio")[0]
# lose both files, as a host clean-up would
for v in vs: os.remove(f"{adir}/{v[2]}")
pj=page(B,f"/project.php?id={p}")
check("project page says the file is missing (not 'removed'), with a put-it-back link for the creator", pj.count("missing from the server")==2 and "put it back here" in pj and "Audio removed on" not in pj)
check("Carol (uploader of v2) sees the link for v2 only; Dan sees none", page(C,f"/project.php?id={p}").count("put it back here")==1 and "put it back here" not in page(D,f"/project.php?id={p}") and "uploader or the project creator can put" in page(D,f"/project.php?id={p}"))
ix=page(A,"/index.php"); check("owner banner: 2 audio files missing", "2 audio files are missing from the server" in ix)
check("members who aren't owners see no site banner", "audio files are missing" not in page(B,"/index.php"))
fc=page(A,"/files_check.php"); check("Files page lists both versions with project", fc.count("Lost Files")==2 and "v1" in fc and "v2" in fc and vs[0][3][:12] in fc)
r=B.get(BASE+"/files_check.php",allow_redirects=False); check("Files page is owner-only", r.status_code in (403,404,302))
check("Files link is in the Admin menu", 'files_check.php">Files' in page(A,"/index.php"))
check("audio.php gives 404 for a missing file (no crash)", B.get(BASE+f"/audio.php?id={vs[0][0]}").status_code==404)
# permissions
r=reattach(D,vs[0][0],mp3a); check("non-uploader non-creator can't re-attach (403)", r.status_code==403 and not os.path.exists(f"{adir}/{vs[0][2]}"))
r=reattach(A,vs[0][0],mp3a); check("site owner who isn't a member gets 404", r.status_code==404)
r=reattach(C,vs[0][0],mp3a); check("Carol (member, but not uploader/creator of v1) refused", r.status_code==403)
# wrong file refused
r=reattach(B,vs[0][0],mp3b); t_=html.unescape(r.text)
check("different file refused, nothing saved", "not the same file" in t_ and not os.path.exists(f"{adir}/{vs[0][2]}") and q("SELECT COUNT(*) FROM audio_reattach")[0][0]==0, t_[:200])
r=reattach(B,vs[0][0],mp3a[:-1]+b"X"); check("same size, one byte changed: refused", "fingerprint" in html.unescape(r.text) and not os.path.exists(f"{adir}/{vs[0][2]}"))
r=reattach(B,vs[0][0],mp3a+b"more"); check("different size refused", "not the same file" in html.unescape(r.text))
# right file accepted
r=reattach(B,vs[0][0],mp3a); t_=html.unescape(r.text)
check("original accepted, file back under its own stored name", os.path.exists(f"{adir}/{vs[0][2]}") and "is back" in t_ and open(f"{adir}/{vs[0][2]}","rb").read()==mp3a, t_[:200])
check("version plays again (audio.php 200)", B.get(BASE+f"/audio.php?id={vs[0][0]}").status_code in (200,206))
check("record kept: one audio_reattach row by Bob", q("SELECT created_by,sha256 FROM audio_reattach")==[(2,vs[0][3])], q("SELECT created_by FROM audio_reattach"))
hp=page(C,f"/history.php?id={p}"); check("history shows it with the fingerprint", "put the original audio for v1 back" in hp and vs[0][3] in hp)
check("banner now says 1 missing", "An audio file is missing from the server" in page(A,"/index.php"))
r=reattach(B,vs[0][0],mp3a); check("re-attaching a file that is not missing is refused", os.path.exists(f"{adir}/{vs[0][2]}") and q("SELECT COUNT(*) FROM audio_reattach")[0][0]==1)
# uploader may fix their own, even with uploads locked
t,_=csrf(B,f"/project.php?id={p}"); B.post(BASE+"/approve.php",data={"csrf":t,"id":p,"area":"uploads","action":"lock","note":""})
check("uploads are locked now", q("SELECT action FROM project_locks WHERE project_id=? AND area='uploads' ORDER BY id DESC LIMIT 1",p)[0][0]=="lock")
r=reattach(C,vs[1][0],mp3b); check("uploader re-attaches during an upload lock", os.path.exists(f"{adir}/{vs[1][2]}") and q("SELECT COUNT(*) FROM audio_reattach")[0][0]==2, html.unescape(r.text)[:200])
# deliberately removed audio is not "missing" and can't be re-attached
upload(B,p+0,"c.mp3",b"ID3\x03\x00"+os.urandom(900)) if False else None
t,_=csrf(B,f"/project.php?id={p}"); B.post(BASE+"/approve.php",data={"csrf":t,"id":p,"area":"uploads","action":"unlock","note":""})
v3=None
upload(B,p,"c.mp3",b"ID3\x03\x00"+os.urandom(900)); v3=q("SELECT id,stored_name FROM versions WHERE version_number=3 AND project_id=?",p)[0]
t,_=csrf(B,f"/version_delete.php?id={v3[0]}"); B.post(BASE+"/version_delete.php",data={"csrf":t,"id":v3[0]})
check("deliberately removed audio is not listed as missing", "audio file" not in page(A,"/index.php") or "missing from the server" not in page(A,"/index.php"))
r=reattach(B,v3[0],b"ID3\x03\x00"+os.urandom(900)); check("...and can't be re-attached", not os.path.exists(f"{adir}/{v3[1]}") and q("SELECT COUNT(*) FROM audio_reattach")[0][0]==2)
check("all clear again", "All audio files are present" in page(A,"/files_check.php"))

# ---- 13b: one file fills in every missing version it fits; older versions without a fingerprint
p2=newproj(B,"Many Copies"); t,_=csrf(B,f"/project.php?id={p2}")
B.post(BASE+f"/project.php?id={p2}",data={"csrf":t,"action":"add_member","id":p2,"user_id":"3"})
song=b"ID3\x03\x00"+os.urandom(1200); other=b"ID3\x03\x00"+os.urandom(777)
for nm,content,who in (("My New Song.mp3",song,B),("My New Song.mp3",song,B),("My New Song.mp3",song,C),("Other.mp3",other,B),("legacy.mp3",song,B),("legacy.mp3",song,B)):
    upload(who,p2,nm,content)
rows=q("SELECT id,version_number,stored_name,original_name,uploaded_by FROM versions WHERE project_id=? ORDER BY version_number",p2)
check("six versions", len(rows)==6)
# the last two lose their fingerprint (as the oldest versions did) and are named alike but differ in content from 'other'
for r_ in rows[4:]: 
    c_=sqlite3.connect(DB); c_.execute("UPDATE versions SET sha256='' WHERE id=?",(r_[0],)); c_.commit(); c_.close()
for r_ in rows: os.remove(f"{adir}/{r_[2]}")
r=reattach(B,rows[0][0],song,"My New Song.mp3"); t_=html.unescape(r.text)
exists=[os.path.exists(f"{adir}/{r_[2]}") for r_ in rows]
check("one upload restores v1, v2 and v3 (same fingerprint; Bob created the project); other/legacy ones stay missing", exists==[True,True,True,False,False,False], exists)
check("flash says it also fits 1 other missing version", "also fits 2 other missing versions" in t_, t_[:300])
check("each restored version has its own record, verified", q("SELECT COUNT(*),SUM(verified) FROM audio_reattach WHERE version_id IN (?,?,?)",rows[0][0],rows[1][0],rows[2][0])==[(3,3)])
r=reattach(B,rows[3][0],song,"Other.mp3"); check("wrong content for 'Other' refused (same name, different fingerprint)", not os.path.exists(f"{adir}/{rows[3][2]}"))
# legacy (no fingerprint): wrong name refused, wrong size refused, right name+size accepted and propagated
r=reattach(B,rows[4][0],song,"renamed.mp3"); t_=html.unescape(r.text); check("no-fingerprint version: wrong file name refused with explanation", "checked by size and name" in t_ and not os.path.exists(f"{adir}/{rows[4][2]}"), t_[:300])
r=reattach(B,rows[4][0],song+b"1","legacy.mp3"); check("...wrong size refused", not os.path.exists(f"{adir}/{rows[4][2]}"))
r=reattach(B,rows[4][0],song,"legacy.mp3"); t_=html.unescape(r.text)
check("...right name and size accepted, and fills in the other legacy one", os.path.exists(f"{adir}/{rows[4][2]}") and os.path.exists(f"{adir}/{rows[5][2]}") and "also fits 1 other" in t_, t_[:300])
check("legacy restores are recorded as unverified", q("SELECT verified FROM audio_reattach WHERE version_id IN (?,?) ORDER BY version_id",rows[4][0],rows[5][0])==[(0,),(0,)])
hp=page(B,f"/history.php?id={p2}"); check("history says only size and file name were checked", "only the size and file name were checked" in hp and "put the original audio for v5 back" in hp)
# archive copes with a missing file
os.remove(f"{adir}/{vs[0][2]}")
t,_=csrf(B,f"/project.php?id={p}"); r=B.post(BASE+"/project_archive.php",data={"csrf":t,"id":p})
check("project archive of a project with a missing file still works", r.status_code in (200,302))
print("\n%d/%d passed"%(sum(res),len(res))); sys.exit(0 if all(res) else 1)

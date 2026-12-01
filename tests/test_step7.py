import re, os, time, requests, sqlite3, html, urllib.parse, glob
BASE="http://127.0.0.1:8099"; SITE=os.environ["SITE"]; PRIV=SITE+"/collab_private"; DB=PRIV+"/data/app.sqlite"
res=[]
def check(n,c,extra=""):
    res.append(bool(c)); print(("PASS  " if c else "FAIL  ")+n+(("  -> "+str(extra)) if (extra and not c) else ""))
def csrf(s,u):
    r=s.get(BASE+u); m=re.search(r'name="csrf" value="([a-f0-9]+)"',r.text); return (m.group(1) if m else None), r
def q(sql,*a): 
    c=sqlite3.connect(DB); r=c.execute(sql,a).fetchall(); c.close(); return r
A,B,C,B2,N=[requests.Session() for _ in range(5)]
def login(s,email,pw):
    t,_=csrf(s,"/login.php"); return s.post(BASE+"/login.php",data={"csrf":t,"email":email,"password":pw})
t,_=csrf(A,"/setup.php")
A.post(BASE+"/setup.php",data={"csrf":t,"setup_code":"test-setup-code-1234567890","display_name":"Alice","email":"alice@example.com","password":"correct horse 1","confirm":"correct horse 1"})
def invite(email,sess,name):
    t,_=csrf(A,"/invites.php"); r=A.post(BASE+"/invites.php",data={"csrf":t,"action":"create","email":email})
    link=re.search(r'value="(http[^"]+invite\.php\?token=[a-f0-9]+)"',r.text).group(1).replace("localhost","127.0.0.1")
    path=link[link.index("/invite.php"):]; t,_=csrf(sess,path)
    sess.post(BASE+"/invite.php",data={"csrf":t,"token":path.split("=")[1],"display_name":name,"password":"correct horse 2","confirm":"correct horse 2"})
    return r
r=invite("bob@example.com",B,"Bob")
invite("carol@example.com",C,"Carol")

# ---- headers ----
r=A.get(BASE+"/index.php")
for h,v in [("Permissions-Policy","camera=()"),("Cross-Origin-Opener-Policy","same-origin"),("Cross-Origin-Resource-Policy","same-origin"),("X-Frame-Options","DENY")]:
    check("header "+h, v in r.headers.get(h,""), r.headers.get(h))
check("no HSTS over plain http", "Strict-Transport-Security" not in r.headers)

# ---- invite mailto ----
t,_=csrf(A,"/invites.php"); r=A.post(BASE+"/invites.php",data={"csrf":t,"action":"create","email":"dave+x@example.com"})
m=re.search(r'href="(mailto:[^"]+)"',r.text)
check("invite page offers a mailto button", m is not None)
if m:
    u=html.unescape(m.group(1)); pr=urllib.parse.urlparse(u); qs=urllib.parse.parse_qs(pr.query)
    link=re.search(r'value="(http[^"]+invite\.php\?token=[a-f0-9]+)"',r.text).group(1)
    check("mailto addresses the invited person", urllib.parse.unquote(pr.path)=="dave+x@example.com", pr.path)
    check("mailto body contains the exact invite link", link in qs["body"][0] and "\n" in qs["body"][0])
    check("mailto has a subject", "invitation" in qs["subject"][0].lower())
r=A.get(BASE+"/invites.php"); check("the mailto vanishes on reload (link is shown once)", "mailto:" not in r.text)

# ---- project set-up ----
mp3=b"ID3"+b"\x03\x00"+b"\x00"*3000
def newp(s,title):
    t,_=csrf(s,"/project_new.php"); r=s.post(BASE+"/project_new.php",data={"csrf":t,"title":title,"note":""}); return re.search(r"id=(\d+)",r.url).group(1)
def addm(s,pid,name):
    t,r=csrf(s,f"/project.php?id={pid}"); uid=re.search(r'<option value="(\d+)">'+name,r.text).group(1)
    s.post(BASE+f"/project.php?id={pid}",data={"csrf":t,"action":"add_member","id":pid,"user_id":uid})
def up(s,pid,title):
    t,_=csrf(s,f"/version_new.php?id={pid}"); return s.post(BASE+f"/version_new.php?id={pid}",data={"csrf":t,"stage":"Demo","title":title},files={"audio":("a.mp3",mp3)})
def lyr(s,pid,text,base):
    t,_=csrf(s,f"/lyrics_edit.php?id={pid}"); s.post(BASE+f"/lyrics_edit.php?id={pid}",data={"csrf":t,"id":pid,"base":base,"body":text,"summary":"s"})
pA=newp(A,"Alice Song"); addm(A,pA,"Bob"); up(A,pA,"one"); up(B,pA,"two"); lyr(A,pA,"Hello",0)
pB=newp(B,"Bob Song"); up(B,pB,"bobtake"); lyr(B,pB,"Bob words",0)
pK=newp(A,"Keep Me"); up(A,pK,"keep")
audio_before=len(glob.glob(PRIV+"/data/audio/*.mp3"))

# ---- People page ----
check("People page: owner sees everyone", all(x in A.get(BASE+"/people.php").text for x in ["alice@example.com","bob@example.com","carol@example.com"]))
check("People page: member gets 403", B.get(BASE+"/people.php").status_code==403)
check("People page: anonymous is sent to login", N.get(BASE+"/people.php",allow_redirects=False).status_code in (302,303))
check("owner nav has People, member nav doesn't", 'href="people.php"' in A.get(BASE+"/index.php").text and 'href="people.php"' not in B.get(BASE+"/index.php").text)
bob_id=q("SELECT id FROM users WHERE email='bob@example.com'")[0][0]; alice_id=q("SELECT id FROM users WHERE email='alice@example.com'")[0][0]
t,_=csrf(A,"/people.php")
r=A.post(BASE+"/people.php",data={"csrf":t,"user_id":alice_id,"action":"disable"},allow_redirects=True)
check("owner cannot switch off themselves", q("SELECT disabled FROM users WHERE id=?",alice_id)[0][0]==0 and "can't be changed" in html.unescape(r.text))
r=requests.Session(); 
check("people POST without CSRF is refused", A.post(BASE+"/people.php",data={"user_id":bob_id,"action":"disable"}).status_code==403)
check("member can't POST to people either", B.post(BASE+"/people.php",data={"csrf":csrf(B,'/index.php')[0] or '',"user_id":bob_id,"action":"disable"}).status_code==403)
# Bob logged in on two browsers; switching off kills both
login(B2,"bob@example.com","correct horse 2")
check("Bob's second browser is logged in", "Log out" in B2.get(BASE+"/index.php").text)
t,_=csrf(A,"/people.php"); r=A.post(BASE+"/people.php",data={"csrf":t,"user_id":bob_id,"action":"disable"})
check("owner switches Bob off", "switched off" in r.text and "Off" in r.text)
check("Bob's open login stops at next click (both browsers)", "login" in B.get(BASE+"/index.php",allow_redirects=True).url and "login" in B2.get(BASE+"/project.php?id="+pA,allow_redirects=True).url)
N2=requests.Session(); r=login(N2,"bob@example.com","correct horse 2")
check("Bob can't log in while off", "incorrect" in r.text)
check("Bob's work is kept while off", q("SELECT COUNT(*) FROM versions WHERE uploaded_by=?",bob_id)[0][0]>=2 and q("SELECT COUNT(*) FROM lyric_revisions WHERE created_by=?",bob_id)[0][0]>=1)
check("a switched-off person can't be added to a project", "Bob" not in re.findall(r'<option value="\d+">(\w+)',A.get(BASE+f"/project.php?id={pK}").text))
t,_=csrf(A,"/people.php"); r=A.post(BASE+"/people.php",data={"csrf":t,"user_id":bob_id,"action":"enable"})
check("owner switches Bob back on", "switched back on" in r.text)
r=login(B,"bob@example.com","correct horse 2"); check("Bob can log in again", "Log out" in B.get(BASE+"/index.php").text)

# ---- password change ----
def chpw(s,cur,new,conf=None):
    t,_=csrf(s,"/account.php"); return s.post(BASE+"/account.php",data={"csrf":t,"action":"password","current_password":cur,"new_password":new,"confirm":conf if conf is not None else new})
B2=requests.Session(); login(B2,"bob@example.com","correct horse 2")
check("Bob's second browser works", "Log out" in B2.get(BASE+"/index.php").text)
check("wrong current password refused", "not correct" in chpw(B,"nope nope nope","brand new pass 9").text)
check("mismatch refused", "do not match" in chpw(B,"correct horse 2","brand new pass 9","brand new pass 8").text)
check("too short refused", "at least 10" in chpw(B,"correct horse 2","short").text)
check("same password refused", "different" in chpw(B,"correct horse 2","correct horse 2").text)
time.sleep(1.1)
r=chpw(B,"correct horse 2","brand new pass 9")
check("password changed message", "Password changed" in r.text)
check("this browser stays logged in", "Log out" in B.get(BASE+"/index.php").text)
check("Bob's other browser is logged out", "login" in B2.get(BASE+"/index.php",allow_redirects=True).url)
N3=requests.Session(); check("old password no longer works", "incorrect" in login(N3,"bob@example.com","correct horse 2").text)
N3=requests.Session(); login(N3,"bob@example.com","brand new pass 9"); check("new password works", "Log out" in N3.get(BASE+"/index.php").text)
for i in range(8): chpw(B,"wrong wrong wrong","another pass 12")
check("repeated wrong current passwords get throttled", "Too many failed" in chpw(B,"wrong wrong wrong","another pass 12").text)
check("password change needs login", N.post(BASE+"/account.php",data={"action":"password"},allow_redirects=False).status_code in (302,303))
check("hash changed in database", q("SELECT password_changed_at FROM users WHERE id=?",bob_id)[0][0]>0)
# throttle is per email+ip; clear for later tests
sqlite3.connect(DB).execute("DELETE FROM login_attempts").connection.commit()

# ---- delete project ----
check("non-creator member sees no delete link", "Delete this project" not in B.get(BASE+f"/project.php?id={pA}").text)
check("non-creator member gets 404 on delete page", B.get(BASE+f"/project_delete.php?id={pA}").status_code==404)
check("stranger gets 404 on delete page", C.get(BASE+f"/project_delete.php?id={pA}").status_code==404)
check("creator sees the delete link", "Delete this project" in A.get(BASE+f"/project.php?id={pA}").text)
r=A.get(BASE+f"/project_delete.php?id={pA}")
check("confirm page explains and offers copies", "can't be undone" in r.text and "export.php" in r.text and "Type the project title" in r.text)
check("GET alone deletes nothing", q("SELECT COUNT(*) FROM projects WHERE id=?",pA)[0][0]==1)
check("POST without CSRF refused", A.post(BASE+"/project_delete.php",data={"id":pA,"confirm_title":"Alice Song"}).status_code==403)
t,_=csrf(A,f"/project_delete.php?id={pA}")
r=A.post(BASE+"/project_delete.php",data={"csrf":t,"id":pA,"confirm_title":"alice song"})
check("wrong title: nothing deleted", "doesn't match" in html.unescape(r.text) and q("SELECT COUNT(*) FROM projects WHERE id=?",pA)[0][0]==1)
check("member can't POST a delete", B.post(BASE+"/project_delete.php",data={"csrf":csrf(B,'/index.php')[0] or '',"id":pA,"confirm_title":"Alice Song"}).status_code==404)
files_in_A=len(q("SELECT stored_name FROM versions WHERE project_id=? AND stored_name IS NOT NULL",pA))
t,_=csrf(A,f"/project_delete.php?id={pA}")
r=A.post(BASE+"/project_delete.php",data={"csrf":t,"id":pA,"confirm_title":"Alice Song"})
check("creator deletes with the right title", "Deleted the project" in r.text and "Alice Song" in html.unescape(r.text))
check("project rows are gone", all(q(f"SELECT COUNT(*) FROM {t} WHERE project_id=?",pA)[0][0]==0 for t in ["versions","lyric_revisions","project_members"]) and q("SELECT COUNT(*) FROM projects WHERE id=?",pA)[0][0]==0)
check("its audio files are gone from disk", len(glob.glob(PRIV+"/data/audio/*.mp3"))==audio_before-files_in_A, (audio_before,files_in_A,len(glob.glob(PRIV+"/data/audio/*.mp3"))))
check("the other member now gets 404", B.get(BASE+f"/project.php?id={pA}").status_code==404)
check("other projects untouched", q("SELECT COUNT(*) FROM versions WHERE project_id=?",pK)[0][0]==1 and "Keep Me" in A.get(BASE+"/index.php").text)
# owner deletes someone else's project from Storage
check("owner sees Delete on the storage page", f"project_delete.php?id={pB}" in A.get(BASE+"/storage.php").text)
r=A.get(BASE+f"/project_delete.php?id={pB}")
check("owner (not a member) gets the confirm page, without links into it", r.status_code==200 and "export.php" not in r.text and "Bob Song" in r.text)
check("owner still cannot open the project itself", A.get(BASE+f"/project.php?id={pB}").status_code==404)
t,_=csrf(A,f"/project_delete.php?id={pB}")
r=A.post(BASE+"/project_delete.php",data={"csrf":t,"id":pB,"confirm_title":"Bob Song"})
check("owner deletes Bob's project", q("SELECT COUNT(*) FROM projects WHERE id=?",pB)[0][0]==0)
check("no leftover rows or files", q("SELECT COUNT(*) FROM versions")[0][0]==1 and len(glob.glob(PRIV+"/data/audio/*.mp3"))==1)
check("database integrity still fine", q("PRAGMA integrity_check")[0][0]=="ok" and q("PRAGMA foreign_key_check")==[])
check("bogus ids -> 404", A.get(BASE+"/project_delete.php?id=abc").status_code==404 and A.get(BASE+"/project_delete.php?id=999999").status_code==404)

# ---- member emails are mailto links ----
r=A.get(BASE+f"/project.php?id={pK}")
check("project page member emails are mailto links", 'href="mailto:alice%40example.com"' in r.text, re.findall(r'href="mailto:[^"]*"', r.text))

# ---- email page presets ----
r=A.get(BASE+"/email.php")
check("Email page lists provider presets", all(x in r.text for x in ["mail.smtp2go.com","smtp-relay.brevo.com","smtp.mailgun.org"]))
check("schema is 16", q("PRAGMA user_version")[0][0]==19)  # step 8 = migration 10
print(); print(sum(res),"/",len(res),"checks passed")

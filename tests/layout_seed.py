import re, subprocess, sys, time, requests, shutil, os
SP=os.path.dirname(os.path.abspath(__file__)); B="http://127.0.0.1:8099"
CSS_A='''
/* PROTOTYPE A: wider page; text and forms keep a comfortable reading width, tables use the room. */
main { max-width: 70rem; }
main > p, main > form, main > .notice, main > details, main > ul.projects, main > h2, main > .hint { max-width: 46rem; }
main > table, main > .version { max-width: none; }
form label, input.wide, textarea { max-width: 46rem; }
'''
CSS_B=CSS_A+'''
/* PROTOTYPE B: on wide screens the project page has a main column (versions, lyrics) and a side column (tasks, members, controls). */
.cols { display: block; }
@media (min-width: 62rem) {
  .cols { display: grid; grid-template-columns: minmax(0, 1fr) 21rem; gap: 2.5rem; align-items: start; }
  .cols .col-main > *, .cols .col-side > * { max-width: none; }
  .col-side h2:first-child { margin-top: 0; }
}
'''
def build(variant):
    subprocess.run(["bash",SP+"/run_site.sh",os.environ.get("TMPD","/tmp")+f"/site_{variant}"],capture_output=True)
    pub=os.environ.get("TMPD","/tmp")+f"/site_{variant}/public_html/collab"
    css=open(pub+"/style.css").read()
    if variant=="A": css+=CSS_A
    if variant=="B":
        css+=CSS_B
        p=open(pub+"/project.php").read()
        a="<?php /*\n   VERSIONS: buttons, then storage line"
        assert a in p
        p=p.replace(a,'<div class="cols"><div class="col-main">\n'+a,1)
        b="<?php /*\n   STEP 10: all tasks of the project"
        assert b in p
        p=p.replace(b,'</div><aside class="col-side">\n'+b,1)
        c="<?php\npage_end();"
        assert c in p
        p=p.replace(c,'</aside></div>\n'+c,1)
        open(pub+"/project.php","w").write(p)
    open(pub+"/style.css","w").write(css)
    # larger upload limit so seeding works
def seed():
    A=requests.Session()
    def csrf(u):
        r=A.get(B+u); return re.search(r'name="csrf" value="([a-f0-9]+)"',r.text).group(1)
    A.post(B+"/setup.php",data={"csrf":csrf("/setup.php"),"setup_code":"test-setup-code-1234567890","display_name":"Joe Smith","email":"joe@example.com","password":"correct horse 1","confirm":"correct horse 1"})
    # invite two members
    mem=[]
    for em,nm in (("bill@example.com","Bill Billy"),("john@example.com","John Johnny")):
        r=A.post(B+"/invites.php",data={"csrf":csrf("/invites.php"),"action":"create","email":em})
        link=re.search(r'value="(http[^"]+invite\.php\?token=[a-f0-9]+)"',r.text).group(1).replace("localhost","127.0.0.1"); path=link[link.index("/invite.php"):]
        c=requests.Session(); r=c.get(B+path); t=re.search(r'name="csrf" value="([a-f0-9]+)"',r.text).group(1)
        c.post(B+"/invite.php",data={"csrf":t,"token":path.split("=")[1],"display_name":nm,"password":"correct horse 2","confirm":"correct horse 2"}); mem.append(nm)
    r=A.post(B+"/project_new.php",data={"csrf":csrf("/project_new.php"),"title":"Harbor Lights (album single)","note":"Working mix of the single, recorded at home. Bass and drums tracked first, vocals last."})
    pid=int(re.search(r"id=(\d+)",r.url).group(1))
    for uid in (2,3): A.post(B+"/project.php",data={"csrf":csrf(f"/project.php?id={pid}"),"action":"add_member","id":pid,"user_id":str(uid)})
    mp3=b"ID3\x03\x00"+b"\x00"*3000
    rows=[("Idea","Phone demo","Hummed the chorus on the porch",False,"","","",""),("Demo","Rough demo","Guitar and scratch vocal",False,"","","",""),("Tracking","Bass and drums","DI bass plus the e-kit",False,"","","",""),("AI generation","Vocal ideas","Backing vocal drafts",True,"Suno v4.5","backing vocals","indie folk, female, warm",""),("Rough mix","Rough mix 1","First balance, vocals too loud",False,"","","",""),("Mix","Mix 3","Brighter hats, less reverb on the lead",False,"","","","")]
    for i,(st,ti,no,ai,tool,did,pr,_) in enumerate(rows):
        time.sleep(1.1)
        d={"csrf":csrf(f"/version_new.php?id={pid}"),"stage":st,"title":ti,"note":no,"tempo_key":"105 BPM, Am"}
        if ai: d.update({"ai_used":"1","ai_tool":tool,"ai_note":did,"ai_prompt":pr})
        A.post(B+f"/version_new.php?id={pid}",data=d,files={"audio":("a.mp3",mp3)})
    A.post(B+f"/lyrics_edit.php?id={pid}",data={"csrf":csrf(f"/lyrics_edit.php?id={pid}"),"id":pid,"body":"Harbor lights are calling me home\nThrough the fog and the salt and the foam\nI left my name on a wooden pier\nNow I hear it whisper, you're almost here","summary":"first draft","base":"0"})
    for ti,asg in (("Re-record the bridge vocal",2),("Send the rough mix to Dana",3),("Check tempo map in Mixcraft",1)):
        A.post(B+"/task.php",data={"csrf":csrf(f"/project.php?id={pid}"),"action":"assign","id":pid,"assignee":str(asg),"title":ti,"note":"","due":"2026-11-30"})
    return pid

const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const {extractNC,percent}=require('../assets/js/process.js');
const base='http://localhost/web-nfu/api/process.php';
const name='CODEX-PROCESS-TEST-'+require('node:crypto').randomUUID();
let checks=0;
function check(x){assert.ok(x);checks++;}
(async()=>{
 assert.deepEqual(extractNC('(S999 F999)\nS1200 F250 T01; S888\nTOOL CALL 2 Z S1600\nFMAX F300'),{speed:[1200,1600],feed:[250,300],tools:[1,2]});checks++;
 check(percent(100,75)===-25);check(percent(null,0)===null);check(percent(0,2)===null);
 const init=await fetch(base),cookie=init.headers.get('set-cookie').split(';')[0],j=await init.json();check(j.success&&j.source==='database');
 const data={case_name:name,vendor_name:'測試廠商',material:'鋁合金',controller:'FANUC',feed_unit:'mm/min',vendor:{time:100,speed:1200,feed:250,nc:'S1200 F250 T1'},ours:{time:75,speed:1600,feed:300,nc:'S1600 F300 T2'}};
 async function save(d,token=j.csrf,file=true,ext='nc'){const f=new FormData();f.append('payload',JSON.stringify(d));if(file)f.append('vendor_nc',new Blob(['S1200 F250 T1']),`original.${ext}`);return fetch(base,{method:'POST',headers:{cookie,'X-CSRF-Token':token},body:f});}
 check((await save(data,'bad')).status===403);
 check((await save({...data,case_name:''})).status===422);
 check((await save({...data,vendor:{time:-1}})).status===422);
 check((await save({...data,vendor:{tools:1.5}})).status===422);
 check((await save(data,j.csrf,true,'php')).status===422);
 const first=await (await save(data)).json();check(first.success);
 const get=await (await fetch(base+'?id='+first.id)).json();check(get.data.vendor.time===100&&get.data.ours.time===75&&get.data.vendor.cost===null&&get.files.length===1);
 const download=await fetch(base+'?file='+get.files[0].id);check(await download.text()==='S1200 F250 T1');check(download.headers.get('x-content-type-options')==='nosniff');
 const second=await (await save({...data,ours:{...data.ours,time:70},keep_files:{vendor_nc:get.files[0].id}},j.csrf,false)).json();check(second.success&&second.id!==first.id);
 const reread=await (await fetch(base+'?id='+first.id)).json();check(reread.data.ours.time===75);
 const newer=await (await fetch(base+'?id='+second.id)).json();check(newer.files.length===1&&newer.data.ours.time===70);
 const history=await (await fetch(base+'?q='+name+'&sort=asc')).json();check(history.records.length===2&&history.records[0].id==first.id);
 check((await fetch(base+'?id=999999999')).status===404);
 check((await save({...data,keep_files:{vendor_nc:'missing'}},j.csrf,false)).status===422);
 console.log(`${checks} process assertions passed`);
})().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>{
 const code=`$p=new PDO('mysql:host=127.0.0.1;dbname=factory_system;charset=utf8mb4','root','');$s=$p->prepare('SELECT f.stored_name FROM machining_files f JOIN machining_snapshots s ON s.id=f.snapshot_id WHERE s.case_name=?');$s->execute([$argv[1]]);$files=$s->fetchAll(PDO::FETCH_COLUMN);$p->beginTransaction();$s=$p->prepare('DELETE f FROM machining_files f JOIN machining_snapshots s ON s.id=f.snapshot_id WHERE s.case_name=?');$s->execute([$argv[1]]);$s=$p->prepare('DELETE FROM machining_snapshots WHERE case_name=?');$s->execute([$argv[1]]);$p->commit();foreach(array_unique($files) as $f){$s=$p->prepare('SELECT COUNT(*) FROM machining_files WHERE stored_name=?');$s->execute([$f]);if(!$s->fetchColumn())unlink('C:/xampp/private/web-nfu-process/'.$f);}`;
 execFileSync('C:/xampp/php/php.exe',['-r',code,name]);
});

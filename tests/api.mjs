import {spawn,spawnSync} from 'node:child_process';
import {mkdtempSync,rmSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import assert from 'node:assert/strict';
const php=process.env.PHP_BIN||'php',dir=mkdtempSync(join(tmpdir(),'family-api-'));
const env={...process.env,APP_ENV:'demo',FAMILY_ARCHIVE:'0',FAMILY_CONFIG_FILE:'',DB_DSN:'sqlite:'+join(dir,'test.sqlite')};
const setup=spawnSync(php,['bin/setup.php','--demo'],{env,encoding:'utf8'});assert.equal(setup.status,0,setup.stderr);
const server=spawn(php,['-S','127.0.0.1:8091','-t','public','public/index.php'],{env,stdio:'ignore'});
let cookie='',csrf='',passed=0;
async function request(path,body,withCsrf=true){const headers={Cookie:cookie};if(body){headers['Content-Type']='application/json';if(withCsrf)headers['X-CSRF-Token']=csrf}const r=await fetch('http://127.0.0.1:8091'+path,{method:body?'POST':'GET',headers,body:body?JSON.stringify(body):undefined});const set=r.headers.getSetCookie();if(set.length)cookie=set.map(s=>s.split(';')[0]).join('; ');return {status:r.status,data:await r.json()}}
function check(ok,label){assert.ok(ok,label);passed++;console.log('PASS:',label)}
try{
 for(let i=0;i<50;i++){try{await fetch('http://127.0.0.1:8091/health');break}catch{await new Promise(r=>setTimeout(r,100))}}
 check((await request('/api/tree')).status===401,'Unauthenticated family tree is private');
 const session=await request('/api/session');csrf=session.data.csrf;
 check((await request('/api/demo',{},false)).status===403,'CSRF protects mutations');
 check((await request('/api/demo',{})).status===200,'Loopback demo login works');
 let tree=(await request('/api/tree')).data;
 check(tree.people.length===12,'Authenticated family tree loads');
 const self=tree.people.find(p=>p.id===tree.self_id);
 check((await request('/api/people/p3',{...self})).status===403,'Server rejects editing an ancestor');
 check((await request('/api/people/'+self.id,{...self,notes:'Integration test memory'})).status===200,'Authorized profile change is persisted');
 check((await request('/api/people/'+self.id,{...self,notes:'Stale write'})).status===409,'Concurrent stale changes do not overwrite newer work');
 check((await request('/api/tree')).data.people.find(p=>p.id===self.id).notes==='Integration test memory','Saved data survives a fresh read');
 check((await request('/api/activity')).data.some(a=>a.action==='person.updated'),'Profile update records attribution');
 check((await request('/api/people',{...self,anchor_id:'p8',relation:'sibling'})).status===403,'Sibling creation cannot expand rights into another branch');
 check((await request('/api/access',{person_id:'p3',reason:'Family dates'})).status===201,'Read-only profiles support access requests');
 check((await request('/api/access',{person_id:'p3',reason:'Again'})).status===400,'Duplicate access requests are rejected');
 const req=(await request('/api/access')).data[0];
 check((await request('/api/access/'+req.id,{approve:true})).status===403,'Members cannot approve their own access');
 check((await request('/api/invitations',{person_id:'p3',email:'morgan@example.com'})).status===400,'Demo cannot send real invitations');
 check((await request('/api/import/commit',{})).status===403,'Members cannot import data');
 check((await request('/api/contacts',{})).data.length===3,'Example contact review works');
 await request('/api/logout',{});
 check((await request('/api/tree')).status===401,'Sign-out removes family access');
 console.log(`${passed} API checks passed.`);
}finally{server.kill();await new Promise(r=>server.once('exit',r));rmSync(dir,{recursive:true,force:true})}

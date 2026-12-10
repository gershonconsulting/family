import assert from 'node:assert/strict';
import {createReadHandler} from '../supabase/family-read/handler.mjs';
import {readFamilyBackend} from '../hosting/sites/worker/backend.mjs';
import {serve} from '../hosting/sites/worker/server.mjs';
const token='1'.repeat(64),tree='11111111-1111-4111-8111-111111111111';
const snapshot={tree:{id:tree},people:[],claims:[],sources:[],contributors:[]};
let reads=0;
const handler=createReadHandler('https://database.test','internal-only',async(url,options)=>{
 reads++;assert.equal(url,'https://database.test/rest/v1/rpc/family_read_snapshot');
 assert.equal(options.headers.apikey,'internal-only');
 const input=JSON.parse(options.body);assert.deepEqual(Object.keys(input),['p_token_hash']);
 assert.match(input.p_token_hash,/^[a-f0-9]{64}$/);assert.notEqual(input.p_token_hash,token);
 return Response.json(snapshot);
});
const request=(method='POST',auth=token,body='{}')=>new Request('https://edge.test/',{method,headers:{Authorization:'Bearer '+auth},...(method==='POST'?{body}:{})});
let passed=0;function check(value,label){assert.ok(value,label);passed++;console.log('PASS:',label)}
check((await handler(request('GET'))).status===405,'Read backend rejects GET');
check((await handler(request('POST','bad'))).status===401,'Missing or invalid credentials cannot read');
check(reads===0,'Authorization fails before database access');
for(const input of [{action:'append'},{tree_id:tree},{query:'select *'},[],null])check((await handler(request('POST',token,JSON.stringify(input)))).status===400,'Caller cannot select an action, tree or query');
check((await handler(request('POST',token,'x'.repeat(1025)))).status===413,'Oversized requests fail closed');
check((await handler(request())).status===200&&reads===1,'Authorized read uses a hashed credential and one fixed RPC');
const revoked=createReadHandler('https://database.test','internal',async()=>Response.json({code:'28000'},{status:401}));
check((await revoked(request())).status===401,'Expired or revoked database grants remain denied');
const env={FAMILY_SUPABASE_PROJECT:'abcdefghijklmnopqrst',FAMILY_TREE_ID:tree,FAMILY_READ_TOKEN:token};
const loaded=await readFamilyBackend(env,async(url,options)=>{
 assert.equal(url,'https://abcdefghijklmnopqrst.supabase.co/functions/v1/family-read');
 assert.equal(options.headers.Authorization,'Bearer '+token);assert.equal(options.body,'{}');
 assert.equal(options.redirect,'manual');
 return handler(new Request(url,options));
});
check(loaded.tree.id===tree,'Worker and backend agree on the authorized collection');
await assert.rejects(readFamilyBackend(env,async()=>new Response(null,{status:302,headers:{Location:'https://other.test'}})),/backend_http_302/);passed++;console.log('PASS: Redirects are rejected without forwarding the read credential');
await assert.rejects(readFamilyBackend(env,async()=>Response.json({...snapshot,tree:{id:'another-tree'}})),/backend_response/);passed++;console.log('PASS: A different collection is rejected');
await assert.rejects(readFamilyBackend(env,async()=>new Response('denied',{status:401})),/backend_authorization/);passed++;console.log('PASS: Worker rejects expired backend access');
const checkRequest=new Request('https://site.test/api/connection-check',{method:'POST'});
check((await serve(checkRequest,env,{},{})).status===401,'Production connection diagnostic requires its server credential');
console.log(`${passed} read-only backend checks passed.`);

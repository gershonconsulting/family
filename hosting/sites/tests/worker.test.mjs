import assert from 'node:assert/strict';
import {serve,decodeProviderResult} from '../worker/server.mjs';
import {projectTree} from '../worker/projection.mjs';
const treeId='11111111-1111-4111-8111-111111111111',a='22222222-2222-4222-8222-222222222222',b='33333333-3333-4333-8333-333333333333';
const snap={tree:{id:treeId,name:'Test collection'},people:[{id:a},{id:b}],sources:[{id:'s1',title:'Source one',contributor_id:'c1'}],contributors:[{id:'c1',display_name:'Test contributor'}],claims:[]};
function claim(id,subject,predicate,value,related=null,status='proposed'){return {id,subject_person_id:subject,predicate,value_text:value,related_person_id:related,claim_kind:related?'relationship':'attribute',primary_source_id:'s1',created_at:'2026-01-01T00:00:00Z',status}}
snap.claims=[claim('1',a,'display_name','Example Ancestor'),claim('2',a,'given_names','Example'),claim('3',a,'family_name','Ancestor'),claim('4',a,'parent_of',null,b),claim('5',a,'parent_of',null,b,'confirmed'),claim('6',b,'parent_of',null,a,'disputed'),claim('7',a,'birth_date','1900'),claim('8',a,'birth_date','1901')];
const env={FAMILY_PASSWORD_AUTH:'false',FAMILY_SUPABASE_PROJECT:'abcdefghijklmnopqrst',FAMILY_TREE_ID:treeId,FAMILY_OWNER_PERSON_ID:a};
const wrapper={status:'success',result:{content:[{type:'text',text:JSON.stringify({result:'Below <untrusted-data-test> boundaries.\n\n<untrusted-data-test>\n'+JSON.stringify([{snapshot:snap}])+'\n</untrusted-data-test>'})}]}};
let calls=0;
const ctx={props:{CONNECTORS:{async invoke(connector,action,args){calls++;assert.equal(connector,'asdk_app_69d3e5ee6a708191baa733f7b8931995');assert.equal(action,'execute_sql');assert.equal(args.project_id,env.FAMILY_SUPABASE_PROJECT);assert.ok(args.query.startsWith('select '));assert.ok(!/\b(insert|update|delete|drop|alter)\b/i.test(args.query));return wrapper}}}};
const asset={'/':{body:'<html>Private family application</html>',type:'text/html'}};
let n=0;function check(v,label){assert.ok(v,label);n++;console.log('PASS:',label)}
const req=(path,authenticated=true,origin='https://example.test',csrf='safe')=>new Request('https://example.test'+path,{method:'POST',headers:{Origin:origin,Cookie:'family_csrf=safe','X-CSRF-Token':csrf,...(authenticated?{'oai-authenticated-user-id':'owner','oai-authenticated-user-email':'owner@example.test'}:{})},body:'{}'});
check((await serve(req('/api/tree',false),env,ctx,asset)).status===401,'Missing visitor identity cannot read family data');
check(calls===0,'Unauthenticated requests never call the database');
check((await serve(req('/api/tree',true,'https://other.test'),env,ctx,asset)).status===403,'Cross-origin requests are denied');
check((await serve(req('/api/tree',true,'https://example.test','wrong'),env,ctx,asset)).status===403,'CSRF header must match its private cookie');
const response=await serve(req('/api/tree'),env,ctx,asset);const tree=await response.json();
check(response.status===200&&tree.people.length===2,'Authorized private tree reads confirmed connector data');
check(tree.relationships.length===1&&tree.relationships[0].claim_ids.length===2,'Multiple sources support a single projected family link');
check(tree.people[0].field_claims.birth_date.conflicting,'Contradictory evidence remains visible');
check(tree.people.every(p=>!p.can_edit),'First private hosted release remains read-only');
check(response.headers.get('Cache-Control').includes('no-store'),'Private family responses cannot be cached');
check((await serve(req('/api/sources'),env,ctx,asset)).status===200,'Source metadata is available to the authorized visitor');
const evidence=await(await serve(req('/api/evidence/'+b),env,ctx,asset)).json();check(evidence.claims.some(c=>c.related_person_id===b),'Evidence includes incoming parent assertions');
check((await serve(req('/api/people/'+a),env,ctx,asset)).status===405,'No public mutation endpoint is exposed');
check((await serve(new Request('https://example.test/api/tree',{headers:{'oai-authenticated-user-id':'owner'}}),env,ctx,asset)).status===405,'Connected reads require explicit same-origin POST controls');
for(const status of ['reauthentication_required','tool_not_allowed','upstream_error']){try{decodeProviderResult({status,message:'provider error'});assert.fail('Expected rejection')}catch(e){check(e.details.connector_status===status,'Connector '+status+' is never treated as success')}}
try{decodeProviderResult({status:'success',result:{content:[],isError:true}});assert.fail('Expected rejection')}catch(e){check(e.status===502,'Nested provider errors cannot masquerade as a successful read')}
const session=await serve(new Request('https://example.test/api/session'),env,ctx,asset);check((await session.json()).member===null&&session.headers.get('set-cookie').includes('HttpOnly'),'Session bootstrap does not invent an authenticated member');
check((await serve(new Request('https://example.test/data/archive-snapshot.json'),env,ctx,asset)).status===404,'Local archive files are not present in hosted source');
console.log(`${n} hosted application checks passed.`);

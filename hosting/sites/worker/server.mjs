import {projectTree} from './projection.mjs';
import {readFamilyBackend} from './backend.mjs';
import {AccountError,accountToken,familyRpc,familyAccount,passwordAction} from './accounts.mjs';
export class AppError extends Error {constructor(message,status=400,details={}){super(message);this.status=status;this.details=details}}
const CONNECTOR='asdk_app_69d3e5ee6a708191baa733f7b8931995';
const UUID=/^[a-f0-9-]{36}$/;
const privateHeaders={'Cache-Control':'private, no-store','X-Content-Type-Options':'nosniff','Referrer-Policy':'no-referrer','X-Robots-Tag':'noindex, nofollow'};
const cookies=req=>Object.fromEntries((req.headers.get('cookie')||'').split(';').map(p=>p.trim().split('=')).filter(p=>p.length===2));
function json(value,status=200,extra={}){return Response.json(value,{status,headers:{...privateHeaders,...extra}})}
function identity(req){const id=req.headers.get('oai-authenticated-user-id');if(!id)throw new AppError('Sign in to open this private family workspace.',401);const email=req.headers.get('oai-authenticated-user-email')||'';let name=req.headers.get('oai-authenticated-user-full-name')||'Family owner';if(req.headers.get('oai-authenticated-user-full-name-encoding')==='percent-encoded-utf-8'){try{name=decodeURIComponent(name)}catch{}}const parts=name.split(' ');return {id,email,person_id:null,role:'admin',first_name:parts.shift(),last_name:parts.join(' ')}}
function sameOrigin(req){const origin=req.headers.get('origin');if(origin!==new URL(req.url).origin)throw new AppError('Refresh this page before trying again.',403);const csrf=cookies(req).family_csrf;if(!csrf||req.headers.get('x-csrf-token')!==csrf)throw new AppError('Refresh this page before trying again.',403)}
export function decodeProviderResult(result){
 if(result?.status!=='success'){
  const status=result?.status||'upstream_error';
  const messages={reauthentication_required:'Connect your Supabase account to load the private family tree.',tool_not_allowed:'The database read action is not enabled for this private workspace.',connector_access_disabled:'The family database connection is disabled for this workspace.',binding_unavailable:'The private database connection is not available in this request.',rate_limited:'The database is busy. Please try again shortly.'};
  throw new AppError(messages[status]||'The family database did not confirm this request. Please try again.',503,{connector_status:status,...(status==='reauthentication_required'?{reconnect_href:'/signin-with-chatgpt?return_to=%2F'}:{}),...(result?.retryAfterMs?{retry_after_ms:result.retryAfterMs}:{})});
 }
 if(!result.result||result.result.isError||result.result.error)throw new AppError('The source database did not return a confirmed result.',502);
 const blocks=result.result.content||[];
 for(const block of blocks){if(block.type!=='text')continue;let wrapper;try{wrapper=JSON.parse(block.text)}catch{continue}const text=wrapper.result;if(typeof text!=='string')continue;const match=text.match(/<untrusted-data-[^>]+>\n([\s\S]*?)\n<\/untrusted-data-/);if(!match)continue;const rows=JSON.parse(match[1]);const snap=rows[0]?.snapshot;if(snap&&Array.isArray(snap.people)&&Array.isArray(snap.claims)&&Array.isArray(snap.sources)&&Array.isArray(snap.contributors))return snap;}
 throw new AppError('The family database returned an unexpected response.',502);
}
export async function readSnapshot(ctx,env){
 if(env.FAMILY_READ_TOKEN){try{return await readFamilyBackend(env)}catch(e){const category=/^backend_(configuration|authorization|response|limit|http_\d{3})$/.test(e?.message||'')?e.message:'backend_transport';throw new AppError('The private family database connection could not complete this read.',503,{connector_status:category})}}
 const project=env.FAMILY_SUPABASE_PROJECT,tree=env.FAMILY_TREE_ID;
 if(!/^[a-z]{20}$/.test(project||'')||!UUID.test(tree||''))throw new AppError('The family database settings have not been configured.',503);
 const binding=ctx.props?.CONNECTORS;if(!binding?.invoke)throw new AppError('The private database connection is unavailable. Open the published workspace and sign in.',503,{connector_status:'binding_unavailable'});
 // Fixed, bounded, read-only SQL for this one configured family tree. No caller SQL.
 const sql=`select jsonb_build_object('tree',(select to_jsonb(t) from trees t where id='${tree}'),'people',coalesce((select jsonb_agg(p) from people p join tree_people tp on tp.person_id=p.id where tp.tree_id='${tree}'),'[]'::jsonb),'claims',coalesce((select jsonb_agg(c order by c.created_at,c.id) from (select * from claims where tree_id='${tree}' order by created_at,id limit 10000) c),'[]'::jsonb),'sources',coalesce((select jsonb_agg(s order by s.created_at,s.id) from sources s where s.tree_id='${tree}'),'[]'::jsonb),'contributors',coalesce((select jsonb_agg(c) from contributors c where c.id in (select contributor_id from sources where tree_id='${tree}') or c.id in (select entered_by_contributor_id from claims where tree_id='${tree}')),'[]'::jsonb)) as snapshot;`;
 const result=await binding.invoke(CONNECTOR,'execute_sql',{project_id:project,query:sql});
 return decodeProviderResult(result);
}
export async function serve(request,env,ctx,assets){
 const url=new URL(request.url),path=url.pathname;
 try{
  if(path==='/api/connection-check'){
   // Service test only: Sites' private gate plus the server-only read credential.
   // Does not impersonate a visitor and never returns family records.
   if(request.method!=='POST')throw new AppError('Method not allowed.',405);
   const supplied=request.headers.get('Authorization')||'';
   if(!env.FAMILY_READ_TOKEN||supplied!==`Bearer ${env.FAMILY_READ_TOKEN}`)throw new AppError('Unauthorized.',401);
   const snapshot=await readSnapshot(ctx,env);
   const projected=projectTree(snapshot,env.FAMILY_OWNER_PERSON_ID);
   return json({status:'ok',people:projected.people.length,claims:snapshot.claims.length,sources:snapshot.sources.length});
  }
  if(path==='/health')return json({status:'ok',app:'Attia Family',version:'0.3.0',mode:'private-source-review'});
  if(assets[path])return new Response(assets[path].body,{headers:{...privateHeaders,'Content-Type':assets[path].type,'Content-Security-Policy':"default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'self'; base-uri 'none'; form-action 'self'"}});
  if(path==='/api/session'){
   let account=null,accountCookies=[];
   try{
    let activeRequest=request;
    if(!accountToken(request)&&cookies(request).family_refresh){const refreshed=await passwordAction(request,env,'refresh',{});accountCookies=refreshed.cookies;const headers=new Headers(request.headers);headers.set('cookie',(request.headers.get('cookie')||'')+'; '+accountCookies[0].split(';')[0]);activeRequest=new Request(request.url,{headers})}
    account=await familyAccount(activeRequest,env);
   }catch{}
   let m=account?.status==='approved'?account:null;
   if(!m&&env.FAMILY_PASSWORD_AUTH==='false'&&!accountToken(request)){try{m=identity(request);m.person_id=env.FAMILY_OWNER_PERSON_ID}catch{}}
   const csrf=cookies(request).family_csrf||crypto.randomUUID();
   const response=json({member:m,account,csrf,password_auth:env.FAMILY_PASSWORD_AUTH!=='false',password_configured:!!env.FAMILY_PUBLISHABLE_KEY,demo:false,archive:true,archive_live:false,archive_connected:true,hosted:true,google_configured:false,sign_in_href:'/signin-with-chatgpt?return_to=%2F'},200,{'Set-Cookie':`family_csrf=${csrf}; Path=/; Secure; HttpOnly; SameSite=Lax`});
   for(const value of accountCookies)response.headers.append('Set-Cookie',value);return response;
  }
  if(!path.startsWith('/api/'))throw new AppError('Page not found.',404);
  if(path.startsWith('/api/auth/')){
   if(request.method!=='POST')throw new AppError('Method not allowed.',405);sameOrigin(request);
   const raw=await request.text();if(raw.length>4096)throw new AppError('Request too large.',413);
   const result=await passwordAction(request,env,path.split('/').at(-1),JSON.parse(raw||'{}'));
   const response=json(result.body);for(const value of result.cookies)response.headers.append('Set-Cookie',value);return response;
  }
  if(path==='/api/account/request'||path==='/api/admin/access'){
   if(request.method!=='POST')throw new AppError('Method not allowed.',405);sameOrigin(request);
   const token=accountToken(request);const raw=await request.text();if(raw.length>2048)throw new AppError('Request too large.',413);const args=JSON.parse(raw||'{}');
   if(path==='/api/account/request')return json(await familyRpc(env,token,'family_request_access'));
   if(!['list','link','approve','deny','revoke'].includes(args.action))throw new AppError('Unknown administration action.');
   if(args.person_id&&!UUID.test(args.person_id)||args.id&&!UUID.test(args.id))throw new AppError('Choose a valid family member.');
   if(args.action==='link'&&(!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(args.email||'')||args.email.length>254))throw new AppError('Enter a valid family email.');
   return json(await familyRpc(env,token,'family_manage_access',{p_action:args.action,p_email:args.email||null,p_person:args.person_id||null,p_id:args.id||null}));
  }
  let m;
  if(env.FAMILY_PASSWORD_AUTH!=='false'||accountToken(request)){m=await familyAccount(request,env);if(m?.status!=='approved')throw new AppError('Your verified family email needs administrator approval.',m?403:401)}else m=identity(request);
  if(request.method!=='POST')throw new AppError('Use the application controls to request private data.',405);
  sameOrigin(request);
  if(!['/api/tree','/api/sources','/api/review','/api/activity','/api/members'].includes(path)&&!/^\/api\/evidence\/[a-f0-9-]{36}$/.test(path))throw new AppError('This first private release supports browsing and source review. Editing and family invitations are not enabled yet.',405);
  const snap=accountToken(request)?await familyRpc(env,accountToken(request),'family_user_snapshot'):await readSnapshot(ctx,env);const tree=projectTree(snap,m.person_id||env.FAMILY_OWNER_PERSON_ID);
  if(path==='/api/tree')return json(tree);
  if(path==='/api/sources'){
   const authors=new Map(snap.contributors.map(c=>[c.id,c.display_name]));
   return json(snap.sources.map(s=>({...s,contributor:authors.get(s.contributor_id)||'Contributor not recorded',claim_count:snap.claims.filter(c=>c.primary_source_id===s.id).length,file_available:false,extraction_status:snap.claims.some(c=>c.primary_source_id===s.id)?'proposed':'needs_review'})));
  }
  if(path.startsWith('/api/evidence/')){const id=path.split('/').at(-1);return json({claims:snap.claims.filter(c=>c.subject_person_id===id||c.related_person_id===id),sources:snap.sources,contributors:snap.contributors})}
  if(path==='/api/review')return json({claims:snap.claims.filter(c=>!['confirmed','rejected'].includes(c.status)),sources:snap.sources});
  if(path==='/api/activity')return json([]);
  if(path==='/api/members')return json([{...m,created_at:Date.now()/1000}]);
  throw new AppError('Page not found.',404);
 }catch(e){if(e instanceof AccountError)return json({error:e.message},e.status);if(e instanceof AppError){if(e.status>=500)console.error('Family connection failure',JSON.stringify({status:e.status,connector_status:e.details.connector_status||'unknown'}));return json({error:e.message,...e.details},e.status)}console.error('Family request failed',e?.name||'Error');return json({error:'The family workspace could not complete this request. Please try again.'},500)}
}

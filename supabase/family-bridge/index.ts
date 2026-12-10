// Server-to-server bridge. Requires both platform JWT verification and a scoped,
// expiring, revocable application token whose hash is stored in the database.
const base = Deno.env.get('SUPABASE_URL')!;
const key = Deno.env.get('SUPABASE_SERVICE_ROLE_KEY')!;
const headers = {apikey:key,Authorization:`Bearer ${key}`,'Content-Type':'application/json'};
async function rest(path:string, options:RequestInit={}) {
  const r=await fetch(`${base}/rest/v1/${path}`,{...options,headers:{...headers,...options.headers}});
  if(!r.ok)throw new Error(`Database ${r.status}`);
  return r.status===204?null:await r.json();
}
function response(value:unknown,status=200){return Response.json(value,{status,headers:{'Cache-Control':'no-store','X-Content-Type-Options':'nosniff'}})}
Deno.serve(async req=>{
  if(req.method!=='POST')return response({error:'Method not allowed'},405);
  try{
    const token=req.headers.get('X-Family-Key')||'';
    if(!/^[a-f0-9]{64}$/.test(token))return response({error:'Unauthorized'},401);
    const digest=[...new Uint8Array(await crypto.subtle.digest('SHA-256',new TextEncoder().encode(token)))].map(x=>x.toString(16).padStart(2,'0')).join('');
    const keys=await rest(`family_app_tokens?token_hash=eq.${digest}&select=id,tree_id,contributor_id,expires_at,revoked_at`);
    const app=keys[0];
    if(!app||app.revoked_at||Date.parse(app.expires_at)<=Date.now())return response({error:'Unauthorized'},401);
    const raw=await req.text();if(raw.length>100000)return response({error:'Request too large'},413);
    const data=JSON.parse(raw);
    if(data.action==='snapshot'){
      const [tree,sources,links,claims]=await Promise.all([
        rest(`trees?id=eq.${app.tree_id}`),rest(`sources?tree_id=eq.${app.tree_id}&order=created_at`),
        rest(`tree_people?tree_id=eq.${app.tree_id}&select=person_id,people(*)`),
        rest(`claims?tree_id=eq.${app.tree_id}&order=created_at&limit=10000`)
      ]);
      const authorIds=[...new Set([app.contributor_id,...sources.map((s:any)=>s.contributor_id),...claims.map((c:any)=>c.entered_by_contributor_id)].filter(Boolean))];
      const contributors=await rest(`contributors?select=id,display_name&id=in.(${authorIds.join(',')})`);
      return response({tree:tree[0],sources,people:links.map((x:any)=>x.people),claims,contributors});
    }
    if(data.action==='append'){
      if(!Array.isArray(data.changes)||!data.changes.length||data.changes.length>20)return response({error:'Invalid changes'},400);
      // The database function checks IDs, predicates, evidence, stale revisions and author.
      const result=await rest('rpc/family_append_changes',{method:'POST',body:JSON.stringify({p_token_id:app.id,p_person_id:data.person_id,p_revision:data.revision,p_changes:data.changes})});
      return response({ok:true,result});
    }
    if(data.action==='review'){
      if(!['confirmed','disputed'].includes(data.status))return response({error:'Invalid status'},400);
      await rest('rpc/family_review_claim',{method:'POST',body:JSON.stringify({p_token_id:app.id,p_claim_id:data.claim_id,p_status:data.status})});
      return response({ok:true});
    }
    return response({error:'Unknown action'},404);
  }catch(e){console.error('Family bridge failed',String(e).replace(/[a-f0-9]{64}/g,'[redacted]'));return response({error:'The source database could not complete this request. Refresh before retrying.'},409)}
});

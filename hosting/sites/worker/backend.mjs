// Server-only, read-only access. The credential is supplied by hosting secrets.
export async function readFamilyBackend(env, fetcher=fetch) {
 const project=env.FAMILY_SUPABASE_PROJECT;
 if(!/^[a-z]{20}$/.test(project||'')||!/^[a-f0-9]{64}$/.test(env.FAMILY_READ_TOKEN||''))throw new Error('backend_configuration');
 const response=await fetcher(`https://${project}.supabase.co/functions/v1/family-read`,{
  method:'POST',redirect:'manual',signal:AbortSignal.timeout(15000),
  headers:{'Authorization':`Bearer ${env.FAMILY_READ_TOKEN}`,'Content-Type':'application/json'},body:'{}'
 });
 if(!response.ok)throw new Error(response.status===401?'backend_authorization':`backend_http_${response.status}`);
 const snapshot=await response.json();
 if(snapshot.tree?.id!==env.FAMILY_TREE_ID||!['people','claims','sources','contributors'].every(k=>Array.isArray(snapshot[k])))throw new Error('backend_response');
 if(snapshot.people.length>10000||snapshot.claims.length>10000)throw new Error('backend_limit');
 return snapshot;
}

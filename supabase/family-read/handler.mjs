// No browser access, user-supplied SQL, write operation or selectable collection.
export function createReadHandler(base,key,fetcher=fetch) {
 const answer=(data,status)=>Response.json(data,{status,headers:{'Cache-Control':'private, no-store','X-Content-Type-Options':'nosniff'}});
 return async request=>{
  if(request.method!=='POST')return answer({error:'Method not allowed'},405);
  const match=(request.headers.get('Authorization')||'').match(/^Bearer ([a-f0-9]{64})$/);
  if(!match)return answer({error:'Unauthorized'},401);
  if(Number(request.headers.get('Content-Length')||0)>1024)return answer({error:'Request too large'},413);
  try {
   const raw=await request.text();
   if(raw.length>1024)return answer({error:'Request too large'},413);
   const input=JSON.parse(raw);
   if(!input||typeof input!=='object'||Array.isArray(input)||Object.keys(input).length)return answer({error:'No arguments accepted'},400);
   const digest=[...new Uint8Array(await crypto.subtle.digest('SHA-256',new TextEncoder().encode(match[1])))].map(x=>x.toString(16).padStart(2,'0')).join('');
   const response=await fetcher(`${base}/rest/v1/rpc/family_read_snapshot`,{
    method:'POST',redirect:'error',signal:AbortSignal.timeout(12000),
    headers:{apikey:key,...(key.startsWith('eyJ')?{Authorization:`Bearer ${key}`}:{}) ,'Content-Type':'application/json'},
    body:JSON.stringify({p_token_hash:digest})
   });
   if(!response.ok){const result=await response.json().catch(()=>({}));return answer({error:result.code==='28000'?'Unauthorized':'Database unavailable'},result.code==='28000'?401:502)}
   return answer(await response.json(),200);
  } catch {return answer({error:'Request could not be completed'},502)}
 };
}

export class AccountError extends Error {constructor(message,status=400){super(message);this.status=status}}
export function accountToken(request){const match=(request.headers.get('cookie')||'').match(/(?:^|;\s*)family_access=([^;]+)/);return match?.[1]||''}
function accountBase(env){if(!/^[a-z]{20}$/.test(env.FAMILY_SUPABASE_PROJECT||'')||!env.FAMILY_PUBLISHABLE_KEY)throw new AccountError('Account sign-in is not configured yet.',503);return `https://${env.FAMILY_SUPABASE_PROJECT}.supabase.co`}
export async function familyRpc(env,token,name,args={},fetcher=fetch){
 if(!token)throw new AccountError('Sign in with your family email and password.',401);
 const actions=['family_account','family_request_access','family_manage_access','family_user_snapshot'];
 if(!actions.includes(name))throw new AccountError('Unknown account action.');
 const r=await fetcher(accountBase(env)+'/rest/v1/rpc/'+name,{method:'POST',redirect:'manual',signal:AbortSignal.timeout(15000),headers:{apikey:env.FAMILY_PUBLISHABLE_KEY,Authorization:'Bearer '+token,'Content-Type':'application/json'},body:JSON.stringify(args)});
 const data=await r.json().catch(()=>null);
 if(!r.ok){if(r.status===401)throw new AccountError('Your session expired. Please sign in again.',401);if(r.status===403)throw new AccountError('Your verified family email needs administrator approval.',403);throw new AccountError(data?.code==='23505'?'This person or email is already registered.':data?.code==='23503'?'Choose a person who is already in the family tree.':data?.code==='P0001'?(data.message||'This account action is unavailable.'):'The account service could not complete this request.',400)}
 return data;
}
export async function familyAccount(request,env,fetcher=fetch){
 const token=accountToken(request);if(!token)return null;
 const records=await familyRpc(env,token,'family_account',{},fetcher);const m=records?.[0];
 if(!m)return {status:'unregistered'};
 return {...m,first_name:m.email.split('@')[0],last_name:'',password_account:true};
}
export async function passwordAction(request,env,action,body,fetcher=fetch){
 const base=accountBase(env),headers={apikey:env.FAMILY_PUBLISHABLE_KEY,'Content-Type':'application/json'};
 if(action==='logout')return {body:{ok:true},cookies:['family_access=; Path=/; Secure; HttpOnly; SameSite=Lax; Max-Age=0','family_refresh=; Path=/; Secure; HttpOnly; SameSite=Strict; Max-Age=0']};
 if(!['login','signup','refresh'].includes(action))throw new AccountError('Unknown sign-in action.');
 let args,path;
 if(action==='refresh'){
  const refresh=(request.headers.get('cookie')||'').match(/(?:^|;\s*)family_refresh=([^;]+)/)?.[1];
  if(!refresh)throw new AccountError('Sign in again.',401);args={refresh_token:refresh};path='/auth/v1/token?grant_type=refresh_token';
 }else{
  const email=String(body.email||'').trim().toLowerCase(),password=String(body.password||'');
  if(!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)||email.length>254||password.length>128||password.length<(action==='signup'?12:1))throw new AccountError(action==='signup'?'Enter a valid email and a password of at least 12 characters.':'Enter your email and password.');
  args={email,password};path=action==='login'?'/auth/v1/token?grant_type=password':'/auth/v1/signup?redirect_to='+encodeURIComponent(new URL(request.url).origin+'/');
 }
 const response=await fetcher(base+path,{method:'POST',redirect:'manual',signal:AbortSignal.timeout(15000),headers,body:JSON.stringify(args)});
 const result=await response.json().catch(()=>({}));
 if(!response.ok)throw new AccountError(result.error_code==='email_not_confirmed'?'Verify your email using the confirmation message, then sign in here.':result.error_code==='over_email_send_rate_limit'?'Email delivery is temporarily limited. Please wait before trying again.':result.error_code==='email_address_not_authorized'?'Email delivery must be configured before this account can be created.':'Sign-in failed. Check your email and password, or verify your confirmation email.',response.status===429?429:401);
 if(!result.access_token)return {body:{ok:true,confirmation_required:true,message:'Check your email and confirm the address. Then return to this page and sign in with your password.'},cookies:[]};
 if(!/^[A-Za-z0-9_.-]+$/.test(result.access_token)||!/^[A-Za-z0-9_.-]+$/.test(result.refresh_token||''))throw new AccountError('The sign-in service returned an invalid session.',502);
 return {body:{ok:true},cookies:[`family_access=${result.access_token}; Path=/; Secure; HttpOnly; SameSite=Lax; Max-Age=${Math.min(Number(result.expires_in)||3600,3600)}`,`family_refresh=${result.refresh_token}; Path=/; Secure; HttpOnly; SameSite=Strict; Max-Age=2592000`]};
}

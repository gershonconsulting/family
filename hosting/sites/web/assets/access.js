export function initAccess({state,app,$,api,esc,brand,heading,full,restart}) {
 function form(root,message='') {
  let mode='login';
  const draw=()=>{
   root.innerHTML=`<div class="card"><h2>${mode==='login'?'Family account sign-in':'Create your family password'}</h2><p>Use the email registered for your person in the family tree. Email verification and administrator approval are required.</p><form id="family-password-form"><label>Email<input name="email" type="email" autocomplete="email" maxlength="254" required value="${esc(state.session?.member?.email||state.session?.account?.email||'')}"></label><label>Password<input name="password" type="password" autocomplete="${mode==='login'?'current-password':'new-password'}" minlength="${mode==='login'?1:12}" maxlength="128" required></label><p class="form-error" role="status">${esc(message)}</p><div class="form-actions"><button type="button" id="change-account-mode">${mode==='login'?'Create my password':'I already have a password'}</button><button class="primary">${mode==='login'?'Sign in':'Create account'}</button></div></form></div>`;
   $('#change-account-mode',root).onclick=()=>{mode=mode==='login'?'signup':'login';message='';draw()};
   $('#family-password-form',root).onsubmit=async e=>{
    e.preventDefault();const button=$('button.primary',e.target);button.disabled=true;
    try{const result=await api('auth/'+mode,Object.fromEntries(new FormData(e.target)));$('input[name=password]',root).value='';if(result.confirmation_required){message=result.message;mode='login';draw()}else await restart()}
    catch(err){$('.form-error',root).textContent=err.message}finally{button.disabled=false}
   };
  };draw();
 }
 async function signOut(){await api('auth/logout',{});await restart()}
 function renderLogin(message='') {
  app.innerHTML=`<main class="login"><section class="login-copy">${brand()}<div class="eyebrow">OUR PRIVATE FAMILY WORKSPACE</div><h1>Our family.<br>One shared story.</h1><p>Only verified family emails approved by the administrator can open the tree.</p><div id="family-account-content"></div></section><section class="login-art" aria-hidden="true"><div class="mini-tree">${['Family','Roots','Stories','Sources','People','History'].map(x=>`<div>${x}</div>`).join('')}</div><h2>A little closer, across generations.</h2></section></main>`;
  const root=$('#family-account-content'),account=state.session?.account;
  if(account&&account.status!=='approved'){
   const explanations={eligible:'Your email is linked to a family member. Request approval to join.',pending:'Your verified email is waiting for administrator approval.',unregistered:'Ask the administrator to link your email to your person in the family tree.',denied:'Your request was declined. Contact the administrator.',revoked:'Your access was revoked. Contact the administrator.'};
   root.innerHTML=`<div class="card"><h2>Family access</h2><p>${esc(explanations[account.status]||'Administrator approval is required.')}</p><p role="status" id="account-status">${esc(message)}</p>${account.status==='eligible'?'<button class="primary" id="request-membership">Request approval</button>':''}<button id="refresh-membership">Check approval</button><button id="account-signout">Sign out</button></div>`;
   if($('#request-membership'))$('#request-membership').onclick=async()=>{try{await api('account/request',{});await restart()}catch(e){$('#account-status').textContent=e.message}};
   $('#refresh-membership').onclick=restart;$('#account-signout').onclick=signOut;
  }else form(root,message);
 }
 async function adminView() {
  const root=$('#view');root.innerHTML=heading('Family access','Link an existing family member’s email, then approve their verified request.')+'<div class="content"><div id="family-admin-content"></div></div>';
  const body=$('#family-admin-content');
  if(!state.session?.account||state.session.account.role!=='admin'){
   body.innerHTML='<div class="screen-note">Use your registered administrator email to create a password, verify the confirmation email, then sign in here.</div><div id="admin-account-form"></div>';
   form($('#admin-account-form'));return;
  }
  let members;
  try{members=await api('admin/access',{action:'list'})}catch(e){body.innerHTML=`<div class="screen-note">${esc(e.message)}</div>`;return}
  const registered=new Set(members.map(m=>m.person_id));
  const name=id=>full(state.people.find(p=>p.id===id))||'Family member';
  body.innerHTML=`<div class="card"><h2>Register a family email</h2><p>This links an email to a person already in the tree. The person must verify that email and request access before you can approve them.</p><form id="link-family-email"><label>Person in the tree<select name="person_id" required><option value="">Choose a family member</option>${state.people.filter(p=>!registered.has(p.id)).map(p=>`<option value="${esc(p.id)}">${esc(full(p))}</option>`).join('')}</select></label><label>Known email address<input type="email" name="email" maxlength="254" autocomplete="off" required></label><p class="form-error" role="alert"></p><button class="primary">Register email</button></form></div><div class="card"><h2>Registered family access</h2><p>Only approved, verified accounts can read family records. Google Contacts matching will supply suggested addresses in the next feature.</p><p id="access-result" role="status"></p><div class="table-wrap"><table><thead><tr><th>Family member</th><th>Registered email</th><th>Status</th><th>Decision</th></tr></thead><tbody>${members.map(m=>`<tr><td>${esc(name(m.person_id))}${m.role==='admin'?' · Administrator':''}</td><td>${esc(m.email)}</td><td>${esc(m.status)}</td><td>${m.role==='admin'?'Owner':m.status==='pending'?`<button class="primary" data-membership="${esc(m.id)}" data-decision="approve">Approve</button> <button data-membership="${esc(m.id)}" data-decision="deny">Decline</button>`:m.status==='approved'?`<button data-membership="${esc(m.id)}" data-decision="revoke">Revoke access</button>`:'Email verification and request required'}</td></tr>`).join('')}</tbody></table></div></div>`;
  $('#link-family-email').onsubmit=async e=>{e.preventDefault();const button=$('button',e.target);button.disabled=true;try{await api('admin/access',{action:'link',...Object.fromEntries(new FormData(e.target))});await adminView()}catch(err){$('.form-error',e.target).textContent=err.message}finally{button.disabled=false}};
  body.onclick=async e=>{const b=e.target.closest('[data-decision]');if(!b)return;b.disabled=true;try{await api('admin/access',{action:b.dataset.decision,id:b.dataset.membership});await adminView()}catch(err){$('#access-result').textContent=err.message;b.disabled=false}};
 }
 return {renderLogin,adminView,signOut};
}

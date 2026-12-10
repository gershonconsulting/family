<?php
declare(strict_types=1);
function oauthStart(bool $contacts): never {
    if(!env('GOOGLE_CLIENT_ID') || !env('GOOGLE_CLIENT_SECRET')) fail('Google sign-in is not configured yet.',503);
    if($contacts) member();
    $_SESSION['oauth_state']=bin2hex(random_bytes(32)); $_SESSION['oauth_at']=time(); $_SESSION['oauth_contacts']=$contacts;
    $_SESSION['pkce']=bin2hex(random_bytes(48));
    $challenge=rtrim(strtr(base64_encode(hash('sha256',$_SESSION['pkce'],true)),'+/','-_'),'=');
    $params=['client_id'=>env('GOOGLE_CLIENT_ID'),'redirect_uri'=>rtrim(env('APP_URL'),'/').'/auth/callback','response_type'=>'code','state'=>$_SESSION['oauth_state'],'scope'=>'openid email profile'.($contacts?' https://www.googleapis.com/auth/contacts.readonly':''),'code_challenge'=>$challenge,'code_challenge_method'=>'S256','prompt'=>$contacts?'consent':'select_account'];
    header('Location: https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query($params)); exit;
}
function oauthCallback(): never {
    if(!isset($_GET['state'],$_SESSION['oauth_state'])||!hash_equals($_SESSION['oauth_state'],(string)$_GET['state'])||time()-($_SESSION['oauth_at']??0)>600) fail('Sign-in expired. Please try again.',403);
    $contacts=$_SESSION['oauth_contacts']??false; $verifier=$_SESSION['pkce']; unset($_SESSION['oauth_state'],$_SESSION['pkce'],$_SESSION['oauth_at']);
    if(isset($_GET['error'])||empty($_GET['code'])) fail('Google sign-in was cancelled.');
    $tokens=httpJson('https://oauth2.googleapis.com/token',['code'=>(string)$_GET['code'],'client_id'=>env('GOOGLE_CLIENT_ID'),'client_secret'=>env('GOOGLE_CLIENT_SECRET'),'redirect_uri'=>rtrim(env('APP_URL'),'/').'/auth/callback','grant_type'=>'authorization_code','code_verifier'=>$verifier]);
    // UserInfo is fetched directly over TLS with the server-exchanged access token.
    $info=httpJson('https://openidconnect.googleapis.com/v1/userinfo',null,['Authorization: Bearer '.$tokens['access_token']]);
    if(empty($info['email_verified'])||empty($info['sub'])||empty($info['email'])) fail('Google email verification is required.',403);
    $email=strtolower($info['email']);
    if($contacts) {
        $m=member(); if($m['google_sub']!==$info['sub']) fail('Connect contacts using your signed-in Google account.',403);
        $scope=explode(' ',$tokens['scope']??'');
        if(!in_array('https://www.googleapis.com/auth/contacts.readonly',$scope,true)) fail('Contacts access was not granted. You can still invite by email.');
    } else {
        $m=one('SELECT * FROM members WHERE google_sub=?',[$info['sub']]);
        if(!$m) {
            $reserved=one("SELECT * FROM members WHERE email=? AND role='admin' AND google_sub IS NULL",[$email]);
            if($reserved) {
                query('UPDATE members SET google_sub=? WHERE id=? AND google_sub IS NULL',[$info['sub'],$reserved['id']]);
                $m=one('SELECT * FROM members WHERE google_sub=?',[$info['sub']]);
            }
        }
        if(!$m) {
            $invite=isset($_SESSION['invite_hash']) ? one('SELECT * FROM invitations WHERE token_hash=?',[$_SESSION['invite_hash']]) : null;
            if(!$invite || !in_array($invite['status'],['queued','sent'],true)||$invite['expires_at']<time()) fail('A valid family invitation is required.',403);
            if(!hash_equals($invite['email'],$email)) fail('Use the Google account matching the invited email address.',403);
            $m=transaction(function()use($invite,$email,$info){
                // Conditional state change makes acceptance one-time, including concurrent callbacks.
                $s=query("UPDATE invitations SET status='accepted',accepted_at=? WHERE id=? AND status IN ('queued','sent') AND expires_at>?",[time(),$invite['id'],time()]);
                if($s->rowCount()!==1) fail('Invitation has already been used.',409);
                $id=uid(); query('INSERT INTO members (id,person_id,email,google_sub,role,created_at) VALUES (?,?,?,?,?,?)',[$id,$invite['person_id'],$email,$info['sub'],'member',time()]);
                return one('SELECT * FROM members WHERE id=?',[$id]);
            });
        }
        session_regenerate_id(true); $_SESSION['member_id']=$m['id']; unset($_SESSION['invite_hash']);
    }
    // No refresh token is requested or stored. Contacts permission is optional and short-lived.
    if(str_contains($tokens['scope']??'','contacts.readonly')) { $_SESSION['google_access']=$tokens['access_token']; $_SESSION['google_expires']=time()+min((int)($tokens['expires_in']??3600),3600); }
    header('Location: /'.($contacts?'#contacts':'')); exit;
}
function googleContacts(): array {
    if(empty($_SESSION['google_access'])||($_SESSION['google_expires']??0)<time()) fail('Connect Google Contacts to continue.',409);
    $contacts=[]; $page='';
    do {
        $params=['personFields'=>'names,emailAddresses','pageSize'=>1000]; if($page) $params['pageToken']=$page;
        $result=httpJson('https://people.googleapis.com/v1/people/me/connections?'.http_build_query($params),null,['Authorization: Bearer '.$_SESSION['google_access']]);
        foreach($result['connections']??[] as $p) foreach($p['emailAddresses']??[] as $email) $contacts[]=['name'=>$p['names'][0]['displayName']??'','email'=>$email['value']??''];
        $page=$result['nextPageToken']??'';
        if(count($contacts)>20000) fail('Too many contacts. Use the email invitation form for now.',413);
    } while($page);
    return $contacts;
}

<?php
declare(strict_types=1);
foreach(['bootstrap','permissions','invitations','auth','import','archive'] as $module) require dirname(__DIR__).'/app/'.$module.'.php';
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';
if(PHP_SAPI==='cli-server' && is_file(__DIR__.$path) && $path!=='/index.php') return false;
header('Cache-Control: no-store'); header('X-Robots-Tag: noindex, nofollow'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
ini_set('session.use_strict_mode','1');
session_set_cookie_params(['httponly'=>true,'secure'=>env('APP_ENV','production')==='production','samesite'=>'Lax','path'=>'/']);
session_start(); $_SESSION['csrf']??=bin2hex(random_bytes(32));
try {
    $method=$_SERVER['REQUEST_METHOD'];
    if($method==='POST') {
        if(!hash_equals($_SESSION['csrf'],$_SERVER['HTTP_X_CSRF_TOKEN']??'')) fail('Your session changed. Refresh and try again.',403);
        if((int)($_SERVER['CONTENT_LENGTH']??0)>5*1024*1024) fail('Request exceeds 5 MB.',413);
    }
    if($path==='/health') jsonResponse(['status'=>'ok','app'=>'attia.net','version'=>'0.2.0']);
    if($path==='/api/session') {
        $m=isset($_SESSION['member_id'])?one('SELECT m.id,m.person_id,m.role,p.first_name,p.last_name FROM members m JOIN people p ON p.id=m.person_id WHERE m.id=?',[$_SESSION['member_id']]):null;
        jsonResponse(['member'=>$m,'csrf'=>$_SESSION['csrf'],'demo'=>demo(),'archive'=>archiveEnabled(),'archive_live'=>archiveLive(),'google_configured'=>(bool)env('GOOGLE_CLIENT_ID')]);
    }
    if($path==='/api/local'&&$method==='POST'){
        if(env('APP_ENV')!=='review'||!archiveEnabled()||!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true))fail('Not found.',404);
        $d=input();$expected=env('LOCAL_REVIEW_TOKEN');if(!$expected||!is_string($d['token']??null)||!hash_equals($expected,$d['token']))fail('This private review link is invalid.',403);
        $m=one('SELECT id FROM members WHERE person_id=?',[env('FAMILY_OWNER_PERSON_ID')]);if(!$m)fail('Owner review has not been prepared.',503);
        session_regenerate_id(true);$_SESSION['member_id']=$m['id'];jsonResponse(['ok'=>true]);
    }
    if($path==='/api/demo' && $method==='POST') {
        if(!demo()||!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)) fail('Not found.',404);
        $m=one("SELECT id FROM members WHERE email='alex@example.com'"); if(!$m) fail('Demo has not been initialized.',503);
        session_regenerate_id(true); $_SESSION['member_id']=$m['id']; jsonResponse(['ok'=>true]);
    }
    if($path==='/api/logout' && $method==='POST') { $_SESSION=[]; session_destroy(); jsonResponse(['ok'=>true]); }
    if($path==='/api/invitation' && $method==='POST') {
        $data=input(); $token=$data['token']??''; if(!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token)) fail('Invalid invitation.');
        $i=one('SELECT i.*,p.first_name FROM invitations i JOIN people p ON p.id=i.person_id WHERE token_hash=?',[hash('sha256',$token)]);
        if(!$i||!in_array($i['status'],['queued','sent'],true)||$i['expires_at']<time()) fail('This invitation is invalid, expired or already used.',410);
        if(($data['action']??'')==='decline') {
            transaction(function()use($i){ query("UPDATE invitations SET status='declined' WHERE id=?",[$i['id']]); if(!one('SELECT email FROM suppressions WHERE email=?',[$i['email']])) query('INSERT INTO suppressions (email,created_at) VALUES (?,?)',[$i['email'],time()]); query("UPDATE outbox SET status='cancelled',html_body='',text_body='' WHERE invitation_id=?",[$i['id']]); });
            jsonResponse(['declined'=>true]);
        }
        $_SESSION['invite_hash']=$i['token_hash']; jsonResponse(['name'=>$i['first_name'],'expires_at'=>$i['expires_at']]);
    }
    if($path==='/auth/google') oauthStart(($_GET['contacts']??'')==='1');
    if($path==='/auth/callback') oauthCallback();
    if(str_starts_with($path,'/api/')) {
        $m=member();
        if(archiveEnabled())archiveRoutes($path,$method,$m);
        if($path==='/api/tree' && $method==='GET') {
            $people=rows('SELECT * FROM people ORDER BY last_name,first_name'); $ids=editableIds($m);
            foreach($people as &$p) $p['can_edit']=$m['role']==='admin'||in_array($p['id'],$ids,true); unset($p);
            jsonResponse(['people'=>$people,'relationships'=>rows('SELECT * FROM relationships'),'self_id'=>$m['person_id']]);
        }
        if($path==='/api/people' && $method==='POST') {
            $data=input(); $anchor=(string)($data['anchor_id']??''); requireEdit($m,$anchor);
            if(!one('SELECT id FROM people WHERE id=?',[$anchor])) fail('Relative not found.',404);
            $kind=$data['relation']??''; if(!in_array($kind,['child','sibling','partner'],true)) fail('Choose a relationship.');
            if($kind!=='child' && $m['role']!=='admin' && $anchor!==$m['person_id']) fail('Add a sibling or partner from your own profile, or ask an administrator.',403);
            $parents=rows("SELECT from_id FROM relationships WHERE to_id=? AND kind='parent'",[$anchor]); if($kind==='sibling'&&!$parents) fail('A parent must be linked before adding a sibling.');
            $p=personData($data); $id=uid();
            transaction(function()use($p,$id,$m,$kind,$anchor,$parents){
                query('INSERT INTO people (id,first_name,last_name,maiden_name,hebrew_name,birth_date,death_date,birth_place,notes) VALUES (?,?,?,?,?,?,?,?,?)',[$id,...array_values($p)]);
                $links=$kind==='sibling'?array_map(fn($r)=>[$r['from_id'],$id,'parent'],$parents):[[$anchor,$id,$kind==='child'?'parent':'partner']];
                foreach($links as $link) query('INSERT INTO relationships (id,from_id,to_id,kind) VALUES (?,?,?,?)',[uid(),...$link]);
                audit($m,'person.created',$id,null,$p);
            }); jsonResponse(['id'=>$id],201);
        }
        if(preg_match('~^/api/people/([a-zA-Z0-9_-]+)$~D',$path,$match) && $method==='POST') {
            $id=$match[1]; requireEdit($m,$id); $old=one('SELECT * FROM people WHERE id=?',[$id]); if(!$old) fail('Person not found.',404);
            $data=input(); $p=personData($data);
            transaction(function()use($p,$id,$m,$old,$data){
                $s=query('UPDATE people SET first_name=?,last_name=?,maiden_name=?,hebrew_name=?,birth_date=?,death_date=?,birth_place=?,notes=?,version=version+1 WHERE id=? AND version=?',[...array_values($p),$id,(int)($data['version']??0)]);
                if($s->rowCount()!==1) fail('Someone updated this profile. Refresh and review their changes before saving.',409);
                audit($m,'person.updated',$id,$old,$p);
            }); jsonResponse(['ok'=>true]);
        }
        if($path==='/api/invitations') {
            if($method==='POST') { if(demo()) fail('Demo mode does not send invitations.'); $d=input(); jsonResponse(queueInvitation($m,(string)($d['person_id']??''),(string)($d['email']??'')),201); }
            jsonResponse(rows('SELECT i.id,i.person_id,i.email,i.status,i.expires_at,i.created_at,p.first_name,p.last_name FROM invitations i JOIN people p ON p.id=i.person_id'.($m['role']==='admin'?'':' WHERE i.invited_by=?').' ORDER BY i.created_at DESC',$m['role']==='admin'?[]:[$m['id']]));
        }
        if($path==='/api/contacts' && $method==='POST') {
            if(demo()) jsonResponse(contactMatches([['name'=>'Morgan Laurent','email'=>'morgan@example.com'],['name'=>'Camille Laurent','email'=>'camille@example.com'],['name'=>'Lou Marten','email'=>'lou@example.com']]));
            jsonResponse(contactMatches(googleContacts()));
        }
        if($path==='/api/access') {
            if($method==='POST') {
                $d=input(); $id=(string)($d['person_id']??''); if(!one('SELECT id FROM people WHERE id=?',[$id])) fail('Person not found.',404);
                if(canEdit($m,$id)) fail('You already have editing access.');
                if(one("SELECT id FROM access_requests WHERE member_id=? AND person_id=? AND status='pending'",[$m['id'],$id])) fail('Your request is already pending.');
                $reason=trim((string)($d['reason']??'')); if(strlen($reason)>2000) fail('Request is too long.');
                query('INSERT INTO access_requests (id,member_id,person_id,reason,status,created_at) VALUES (?,?,?,?,?,?)',[uid(),$m['id'],$id,$reason,'pending',time()]); jsonResponse(['ok'=>true],201);
            }
            $requests=rows('SELECT a.*,p.first_name,p.last_name,mp.first_name AS requester_first,mp.last_name AS requester_last FROM access_requests a JOIN people p ON p.id=a.person_id JOIN members m ON m.id=a.member_id JOIN people mp ON mp.id=m.person_id ORDER BY a.created_at DESC');
            jsonResponse(array_values(array_filter($requests,fn($r)=>$r['member_id']===$m['id']||$m['role']==='admin')));
        }
        if(preg_match('~^/api/access/([a-f0-9]{32})$~D',$path,$match) && $method==='POST') {
            admin($m); $d=input(); if(!is_bool($d['approve']??null)) fail('Choose approve or decline.'); $approve=$d['approve'];
            transaction(function()use($match,$m,$approve){
                $r=one('SELECT * FROM access_requests WHERE id=?',[$match[1]]); if(!$r||$r['status']!=='pending') fail('Request is no longer pending.',409);
                query('UPDATE access_requests SET status=?,decided_by=? WHERE id=?',[$approve?'approved':'declined',$m['id'],$r['id']]);
                if($approve&&!one('SELECT id FROM grants WHERE member_id=? AND person_id=?',[$r['member_id'],$r['person_id']])) query('INSERT INTO grants (id,member_id,person_id) VALUES (?,?,?)',[uid(),$r['member_id'],$r['person_id']]);
                audit($m,'access.'.($approve?'approved':'declined'),$r['person_id'],null,['member_id'=>$r['member_id']]);
            }); jsonResponse(['ok'=>true]);
        }
        if($path==='/api/activity') jsonResponse(rows('SELECT a.id,a.action,a.person_id,a.created_at,p.first_name,p.last_name,mp.first_name AS author FROM audit_log a LEFT JOIN people p ON p.id=a.person_id JOIN members m ON m.id=a.member_id JOIN people mp ON mp.id=m.person_id ORDER BY a.created_at DESC LIMIT 50'));
        if($path==='/api/members') { admin($m); jsonResponse(rows('SELECT m.id,m.role,m.created_at,p.first_name,p.last_name FROM members m JOIN people p ON p.id=m.person_id')); }
        if($path==='/api/import/preview' && $method==='POST') {
            admin($m); if(demo()) fail('Import is disabled in the example tree.');
            if(!isset($_FILES['file'])||$_FILES['file']['error']!==UPLOAD_ERR_OK||!is_uploaded_file($_FILES['file']['tmp_name'])) fail('Select a CSV under 5 MB.');
            $parsed=parseCsv($_FILES['file']['tmp_name']); $_SESSION['import']=$parsed; $_SESSION['import_at']=time();
            jsonResponse(['count'=>count($parsed['records']),'people'=>array_slice($parsed['records'],0,10),'possible_duplicates'=>$parsed['possible_duplicates']]);
        }
        if($path==='/api/import/commit' && $method==='POST') {
            admin($m); if(demo()) fail('Import is disabled in demo mode.'); $d=input();
            if(!isset($_SESSION['import'])||time()-($_SESSION['import_at']??0)>900) fail('Preview expired. Upload the CSV again.');
            if($_SESSION['import']['possible_duplicates']&&!($d['acknowledge_duplicates']??false)) fail('Review possible duplicate names first.');
            $parsed=$_SESSION['import'];
            transaction(function()use($parsed,$m){
                foreach($parsed['records'] as $r) {
                    if(one('SELECT id FROM people WHERE id=?',[$r['id']])) fail('An imported ID already exists. Import never overwrites people.',409);
                    query('INSERT INTO people (id,first_name,last_name,maiden_name,hebrew_name,birth_date,death_date,birth_place,notes) VALUES (?,?,?,?,?,?,?,?,?)',[$r['id'],...array_values(personData($r))]);
                }
                $seen=[]; foreach($parsed['edges'] as [$from,$to,$kind]) { if($kind==='partner'&&strcmp($from,$to)>0) [$from,$to]=[$to,$from]; $key="$from:$to:$kind"; if(isset($seen[$key])) continue; $seen[$key]=true; query('INSERT INTO relationships (id,from_id,to_id,kind) VALUES (?,?,?,?)',[uid(),$from,$to,$kind]); }
                audit($m,'import.completed',$m['person_id'],null,['count'=>count($parsed['records'])]);
            }); unset($_SESSION['import']); jsonResponse(['ok'=>true]);
        }
        fail('Endpoint not found.',404);
    }
    if($path!=='/' && $path!=='/index.php') fail('Page not found.',404);
    header('Content-Type: text/html; charset=utf-8'); readfile(__DIR__.'/app.html');
} catch(AppError $e) {
    if(str_starts_with($path,'/api/')) jsonResponse(['error'=>$e->getMessage()],$e->getCode()?:400);
    http_response_code($e->getCode()?:400); echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>Attia Family</title><p>'.escape($e->getMessage()).'</p><a href="/">Return to Attia Family</a></html>';
} catch(Throwable $e) {
    error_log('Family application error: '.get_class($e));
    if(str_starts_with($path,'/api/')) jsonResponse(['error'=>'The application is unavailable. Please try again later.'],500);
    http_response_code(500); echo 'The application is unavailable. Please try again later.';
}

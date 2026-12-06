<?php
declare(strict_types=1);
function escape(string $s): string { return htmlspecialchars($s,ENT_QUOTES,'UTF-8'); }
function invitationEmail(string $name,string $inviter,string $url,string $decline): array {
    $subject=$inviter.' invites you to the family tree';
    $text="Hello $name,\n\n$inviter invites you to our private family tree. Discover your family and help complete your branch.\n\nJoin your family: $url\n\nSign in with the Google account for this email address. This invitation expires in 30 days. You can view the family and edit your own profile, siblings and descendants. Other profiles require access.\n\nDecline this invitation: $decline\n\nIf you do not know the sender, ignore or decline this email.\nAttia Family";
    $html='<html lang="en"><body style="margin:0;background:#f4f7fc;font:16px/1.6 Arial,sans-serif;color:#20304a"><table role="presentation" width="100%"><tr><td align="center" style="padding:40px 16px"><table role="presentation" style="max-width:560px;background:white;border-radius:16px;padding:36px"><tr><td><p style="color:#2364dd;font-weight:bold">ATTIA · FAMILY</p><h1 style="font-size:28px">Your story is part of ours.</h1><p>Hello '.escape($name).',</p><p>'.escape($inviter).' invites you to our private family tree. Reconnect with your relatives and help complete your branch.</p><p style="padding:16px 0"><a style="background:#2364dd;color:white;padding:14px 24px;border-radius:8px;text-decoration:none" href="'.escape($url).'">Join your family</a></p><p>Sign in with the Google account for this email address. Your invitation expires in 30 days.</p><p>You can edit your profile, siblings and descendants. Request access to edit other profiles.</p><hr style="border:0;border-top:1px solid #e5eaf2"><p style="font-size:14px">Not expecting this invitation? <a href="'.escape($decline).'">Decline</a>. If the button does not work, open:<br>'.escape($url).'</p></td></tr></table></td></tr></table></body></html>';
    return [$subject,$text,$html];
}
function queueInvitation(array $m,string $personId,string $email): array {
    $email=strtolower(trim($email));
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>254) fail('Enter a valid email address.');
    $person=one('SELECT * FROM people WHERE id=?',[$personId]); if(!$person) fail('Person not found.',404);
    // Any member may invite a known relative. Inviting never grants editing rights or links the inviter to that person.
    if(one('SELECT email FROM suppressions WHERE email=?',[$email])) fail('This address has declined invitations.');
    if(one('SELECT id FROM members WHERE email=? OR person_id=?',[$email,$personId])) fail('This person or email has already joined.');
    $old=one('SELECT id,status FROM invitations WHERE person_id=? OR email=?',[$personId,$email]);
    if($old) fail('An invitation already exists. Ask an administrator to review it.');
    if((int)query('SELECT COUNT(*) FROM invitations WHERE invited_by=? AND created_at>?',[$m['id'],time()-86400])->fetchColumn()>=50) fail('Daily invitation limit reached.',429);
    $token=bin2hex(random_bytes(32)); $id=uid(); $now=time();
    $inviter=one('SELECT first_name,last_name FROM people WHERE id=?',[$m['person_id']]);
    $base=rtrim(env('APP_URL','http://127.0.0.1:8080'),'/');
    // A URL fragment avoids putting the bearer token into web-server access logs.
    [$subject,$text,$html]=invitationEmail($person['first_name'],$inviter['first_name'].' '.$inviter['last_name'],$base.'/#invite='.$token,$base.'/#decline='.$token);
    transaction(function()use($id,$personId,$email,$m,$token,$now,$subject,$text,$html){
        query('INSERT INTO invitations (id,person_id,email,invited_by,token_hash,status,expires_at,created_at) VALUES (?,?,?,?,?,?,?,?)',[$id,$personId,$email,$m['id'],hash('sha256',$token),'queued',$now+30*86400,$now]);
        query('INSERT INTO outbox (id,invitation_id,recipient,subject,html_body,text_body,status,available_at,created_at) VALUES (?,?,?,?,?,?,?,?,?)',[uid(),$id,$email,$subject,$html,$text,'pending',$now,$now]);
        audit($m,'invitation.queued',$personId,null,['invitation_id'=>$id]);
    });
    return ['id'=>$id,'status'=>'queued'];
}
function contactMatches(array $contacts): array {
    $people=rows('SELECT id,first_name,last_name,maiden_name FROM people'); $results=[];
    foreach($contacts as $contact) {
        $name=(string)($contact['name']??''); $email=strtolower(trim((string)($contact['email']??'')));
        if(!filter_var($email,FILTER_VALIDATE_EMAIL)) continue;
        $n=normalized($name); if($n==='') continue; $tokens=explode(' ',$n); sort($tokens); $n=implode(' ',$tokens);
        $candidates=[];
        foreach($people as $p) {
            $best=0;
            foreach(array_filter([$p['last_name'],$p['maiden_name']]) as $surname) {
                $parts=explode(' ',normalized($p['first_name'].' '.$surname)); sort($parts); $full=implode(' ',$parts);
                $score=1-levenshtein(substr($n,0,250),substr($full,0,250))/max(strlen($n),strlen($full),1); $best=max($best,$score);
            }
            if($best>=0.65) $candidates[]=['person_id'=>$p['id'],'name'=>$p['first_name'].' '.$p['last_name'],'score'=>round($best*100)];
        }
        usort($candidates,fn($a,$b)=>$b['score']<=>$a['score']);
        if($candidates) $results[]=['name'=>$name,'email'=>$email,'candidates'=>array_slice($candidates,0,3)];
    }
    return $results;
}

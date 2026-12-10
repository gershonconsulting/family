<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
if(demo()) exit("Email sending is disabled in demo mode.\n");
$dir=env('PRIVATE_DIR',dirname(__DIR__).'/data'); if(!is_dir($dir)) mkdir($dir,0700,true);
$lock=fopen($dir.'/mail-worker.lock','c'); if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)) exit("Worker already active.\n");
if(env('MAIL_TRANSPORT')!=='resend'||!env('RESEND_API_KEY')||!env('MAIL_FROM')) exit("Configure the email provider first.\n");
// One server/cron worker, up to 20 messages per invocation. Retry window < provider's 24h idempotency retention.
foreach(rows("SELECT o.*,i.status AS invitation_status,i.expires_at FROM outbox o JOIN invitations i ON i.id=o.invitation_id WHERE o.status IN ('pending','retry') AND o.available_at<=? ORDER BY o.created_at LIMIT 20",[time()]) as $job) {
    if(!in_array($job['invitation_status'],['queued','sent'],true)||$job['expires_at']<time()||one('SELECT email FROM suppressions WHERE email=?',[$job['recipient']])) { query("UPDATE outbox SET status='cancelled',html_body='',text_body='' WHERE id=?",[$job['id']]); continue; }
    if($job['attempts']>=6||time()-$job['created_at']>20*3600) { query("UPDATE outbox SET status='failed',last_error='Retry window exceeded',html_body='',text_body='' WHERE id=?",[$job['id']]); query("UPDATE invitations SET status='failed' WHERE id=? AND status='queued'",[$job['invitation_id']]); continue; }
    $ch=curl_init('https://api.resend.com/emails');
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_TIMEOUT=>20,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.env('RESEND_API_KEY'),'Content-Type: application/json','Idempotency-Key: invitation/'.$job['id']],CURLOPT_POSTFIELDS=>json_encode(['from'=>env('MAIL_FROM'),'to'=>[$job['recipient']],'subject'=>$job['subject'],'html'=>$job['html_body'],'text'=>$job['text_body']])]);
    $body=curl_exec($ch); $code=curl_getinfo($ch,CURLINFO_RESPONSE_CODE); curl_close($ch); $response=json_decode($body?:'{}',true);
    if($code>=200&&$code<300&&!empty($response['id'])) {
        transaction(function()use($job,$response){ query("UPDATE outbox SET status='sent',provider_id=?,attempts=attempts+1,html_body='',text_body='',last_error=NULL WHERE id=?",[$response['id'],$job['id']]); query("UPDATE invitations SET status='sent' WHERE id=? AND status='queued'",[$job['invitation_id']]); });
    } else {
        $retry=$code===0||$code===429||$code>=500;
        query('UPDATE outbox SET status=?,attempts=attempts+1,available_at=?,last_error=? WHERE id=?',[$retry?'retry':'failed',time()+min(3600,60*(2**(int)$job['attempts'])),'Provider HTTP '.$code,$job['id']]);
        if(!$retry) query("UPDATE invitations SET status='failed' WHERE id=? AND status='queued'",[$job['invitation_id']]);
    }
    usleep(600000);
}
echo "Mail queue processed.\n";

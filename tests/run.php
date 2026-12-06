<?php
declare(strict_types=1);
putenv('APP_ENV=demo'); putenv('DB_DSN=sqlite::memory:');
$argv=['setup.php','--demo']; require dirname(__DIR__).'/bin/setup.php';
require dirname(__DIR__).'/app/invitations.php'; require dirname(__DIR__).'/app/import.php';
$checks=0;
function check(bool $ok,string $label): void { global $checks; if(!$ok) throw new RuntimeException('FAIL: '.$label); $checks++; echo "PASS: $label\n"; }
function rejects(callable $fn,string $label): void { try{$fn();}catch(AppError $e){check(true,$label);return;}check(false,$label); }
$m=one("SELECT * FROM members WHERE id='demo-member'");
check(canEdit($m,'p6'),'Member can edit self');
check(canEdit($m,'p8'),'Member can edit a sibling');
check(canEdit($m,'p9')&&canEdit($m,'p10'),'Member can edit descendants');
check(!canEdit($m,'p3')&&!canEdit($m,'p1'),'Ancestors remain read-only');
check(!canEdit($m,'p4')&&!canEdit($m,'p12'),'Other branches and sibling descendants remain read-only');
check(!canEdit($m,'p7'),'Partnership alone does not grant editing');
query('INSERT INTO grants (id,member_id,person_id) VALUES (?,?,?)',[uid(),$m['id'],'p4']);
check(canEdit($m,'p4')&&!canEdit($m,'p3'),'Explicit grant affects only approved profile');
rejects(fn()=>personData(['first_name'=>'A','last_name'=>'B','birth_date'=>'2023-02-30']),'Invalid calendar dates rejected');
rejects(fn()=>personData(['first_name'=>'A','last_name'=>'B','birth_date'=>'2000','death_date'=>'1999']),'Inconsistent life dates rejected');
$matches=contactMatches([['name'=>'Laurent Morgan','email'=>'morgan@example.com'],['name'=>'Lou Marten','email'=>'lou@example.com'],['name'=>'Stranger Unknown','email'=>'unknown@example.com']]);
check(count($matches)===2&&(int)$matches[0]['candidates'][0]['score']===100,'Name order normalized and unknown contacts excluded');
check($matches[1]['candidates'][0]['person_id']==='p7','Typo produces a suggestion, not an identity assignment');
$invite=queueInvitation($m,'p3','morgan@example.com');
$row=one('SELECT * FROM invitations WHERE id=?',[$invite['id']]); $job=one('SELECT * FROM outbox WHERE invitation_id=?',[$invite['id']]);
check($row['status']==='queued'&&strlen($row['token_hash'])===64,'Invitation stored with hashed bearer token');
check(str_contains($job['text_body'],'/#invite=')&&str_contains($job['text_body'],'/#decline='),'Invitation includes accept and decline flows');
check(query("SELECT COUNT(*) FROM members WHERE person_id='p3'")->fetchColumn()===0,'Queued invitation never creates an account');
rejects(fn()=>queueInvitation($m,'p3','other@example.com'),'Duplicate person invitation prevented');
rejects(fn()=>queueInvitation($m,'p4','morgan@example.com'),'Duplicate email invitation prevented');
query('INSERT INTO suppressions (email,created_at) VALUES (?,?)',['declined@example.com',time()]);
rejects(fn()=>queueInvitation($m,'p4','declined@example.com'),'Declined email remains suppressed');
rejects(fn()=>queueInvitation($m,'p4',"bad\r\n@example.com"),'Malformed email rejected');
$before=query('SELECT COUNT(*) FROM people')->fetchColumn();
try{transaction(function(){query("INSERT INTO people (id,first_name,last_name,notes) VALUES ('rollback','A','B','')");fail('Abort');});}catch(AppError $e){}
check(query('SELECT COUNT(*) FROM people')->fetchColumn()===$before,'Failed transactions roll back');
$file=tempnam(sys_get_temp_dir(),'family-test-');
file_put_contents($file,"Person ID,First Name,Last Name,Father ID,Mother ID,Spouse ID,Birth Date\na,Parent,Example,,,,1960\nb,Child,Example,a,,,1990\n");
$csv=parseCsv($file); check(count($csv['records'])===2&&$csv['edges']===[['a','b','parent']],'CSV preserves source IDs and relationships');
file_put_contents($file,"Person ID,First Name,Last Name,Father ID\na,A,Example,b\nb,B,Example,a\n");
rejects(fn()=>parseCsv($file),'Cyclic ancestry rejected');
file_put_contents($file,"Person ID,First Name,Last Name,Father ID\na,A,Example,missing\n");
rejects(fn()=>parseCsv($file),'Missing parent references rejected'); unlink($file);
check(str_contains(invitationEmail('<script>','<b>','https://example.com','https://example.com')[2],'&lt;script&gt;'),'Email HTML escapes family content');
echo "$checks checks passed.\n";

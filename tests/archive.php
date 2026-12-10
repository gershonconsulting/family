<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
require dirname(__DIR__).'/app/archive.php';
$n=0;function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;echo "PASS: $label\n";}
$snapshot=['tree'=>['id'=>'tree'],'people'=>[['id'=>'a'],['id'=>'b']],'claims'=>[],'sources'=>[]];
function fact(string $id,string $person,string $predicate,?string $value,string $status='proposed',?string $related=null):array{return ['id'=>$id,'subject_person_id'=>$person,'predicate'=>$predicate,'claim_kind'=>$related?'relationship':'attribute','value_text'=>$value,'related_person_id'=>$related,'primary_source_id'=>'source-'.$id,'created_at'=>'2026-12-01T00:00:00+00:00','status'=>$status];}
$snapshot['claims']=[fact('1','a','display_name','Example Ancestor'),fact('2','a','given_names','Example'),fact('3','a','family_name','Ancestor'),fact('4','a','birth_date','1900'),fact('5','a','birth_date','1901'),fact('6','a','parent_of',null,'proposed','b'),fact('7','a','parent_of',null,'confirmed','b'),fact('8','b','deceased','true'),fact('9','b','parent_of',null,'disputed','a')];
$t=archiveTree($snapshot);$a=$t['people'][0];$b=$t['people'][1];
check(count($t['people'])===2,'Sourced identities remain distinct');
check(count($t['relationships'])===1,'Repeated relationship evidence creates one visual link');
check(count($t['relationships'][0]['claim_ids'])===2,'Both sources stay attached to a visual relationship');
check($t['relationships'][0]['status']==='confirmed','Confirmed evidence is reflected on the link');
check($a['field_claims']['birth_date']['conflicting'],'Contradictory dates remain flagged');
check($a['birth_date']==='1900','Unreviewed conflicting evidence never silently replaces the earlier source');
$snapshot['claims'][4]['status']='confirmed';$t=archiveTree($snapshot);
check($t['people'][0]['birth_date']==='1901','Explicitly confirmed evidence is preferred');
check(count($t['people'][0]['field_claims']['birth_date']['values'])===2,'Confirming one value preserves the alternative');
check($b['deceased']===true,'Death without a known date is retained');
check($a['deceased']===false&&$a['death_date']==='','Unknown death status does not invent a date');
check(count($t['relationships'])===1,'Disputed parent links cannot introduce a projected ancestry cycle');
check($a['revision']==='2026-12-01T00:00:00+00:00','Database revision is retained for stale-edit checks');
echo "$n archive checks passed.\n";

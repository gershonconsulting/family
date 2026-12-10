<?php
declare(strict_types=1);
// Two-step import: parse/preview, then transactional commit. Original source IDs preserve links.
function parseCsv(string $path): array {
    $f=fopen($path,'r'); $head=fgetcsv($f,0,',','"',''); if(!$head) fail('Empty CSV.');
    $head=array_map(fn($s)=>normalized(ltrim($s,"\xEF\xBB\xBF")),$head);
    $aliases=['id'=>['id','person id','individual id'],'first_name'=>['first name','given name','first_name'],'last_name'=>['last name','surname','last_name'],'maiden_name'=>['maiden name','birth surname'],'hebrew_name'=>['hebrew name'],'birth_date'=>['birth date','date of birth'],'death_date'=>['death date','date of death'],'birth_place'=>['birth place','place of birth'],'notes'=>['notes','biography'],'father_id'=>['father id'],'mother_id'=>['mother id'],'spouse_id'=>['spouse id']];
    $map=[]; foreach($aliases as $key=>$names) foreach($names as $name) { $i=array_search(normalized($name),$head,true); if($i!==false) { $map[$key]=$i; break; } }
    if(!isset($map['id'],$map['first_name'],$map['last_name'])) fail('CSV requires Person ID, First Name and Last Name columns. Use the documented template.');
    $records=[]; $seen=[]; $nameCounts=[];
    while(($row=fgetcsv($f,0,',','"',''))!==false) {
        if($row===[null]) continue; if(count($records)>=5000) fail('Import is limited to 5,000 people.');
        $r=[]; foreach($aliases as $key=>$_) $r[$key]=isset($map[$key]) ? trim($row[$map[$key]]??'') : '';
        if(!preg_match('/^[a-zA-Z0-9_-]{1,64}$/D',$r['id'])||isset($seen[$r['id']])) fail('Person IDs must be unique and use letters, digits, hyphens or underscores (64 characters maximum).');
        $clean=personData($r); $r=array_merge($r,$clean); $seen[$r['id']]=true;
        $key=normalized($r['first_name'].' '.$r['last_name']); $nameCounts[$key]=($nameCounts[$key]??0)+1; $records[]=$r;
    }
    fclose($f); if(!$records) fail('CSV contains no people.');
    $edges=[];
    foreach($records as $r) foreach(['father_id','mother_id','spouse_id'] as $key) {
        if(!$r[$key]) continue; if(!isset($seen[$r[$key]])||$r[$key]===$r['id']) fail('Invalid relationship for '.$r['id'].'.');
        $from=$key==='spouse_id'?$r['id']:$r[$key]; $to=$key==='spouse_id'?$r[$key]:$r['id'];
        $edges[]=[$from,$to,$key==='spouse_id'?'partner':'parent'];
    }
    $parents=[]; foreach($edges as [$from,$to,$kind]) if($kind==='parent') $parents[$from][]=$to;
    $visiting=[]; $done=[];
    $visit=function($id)use(&$visit,&$visiting,&$done,$parents){ if(isset($visiting[$id])) fail('Parent relationships contain a cycle.'); if(isset($done[$id])) return; $visiting[$id]=true; foreach($parents[$id]??[] as $child) $visit($child); unset($visiting[$id]); $done[$id]=true; };
    foreach(array_keys($seen) as $id) $visit($id);
    return ['records'=>$records,'edges'=>$edges,'possible_duplicates'=>array_keys(array_filter($nameCounts,fn($n)=>$n>1))];
}

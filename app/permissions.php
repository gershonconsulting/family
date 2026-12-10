<?php
declare(strict_types=1);
// Horizontal means actual siblings (a shared parent), never an entire generation.
// Descendants are those of the member, not automatically those of their siblings.
function editableIds(array $m): array {
    $edges=rows("SELECT from_id,to_id FROM relationships WHERE kind='parent'");
    $allowed=[$m['person_id']=>true]; $parents=[];
    foreach($edges as $e) if ($e['to_id']===$m['person_id']) $parents[]=$e['from_id'];
    foreach($edges as $e) if (in_array($e['from_id'],$parents,true)) $allowed[$e['to_id']]=true;
    $queue=[$m['person_id']]; $visited=[];
    while($queue) {
        $p=array_shift($queue); if(isset($visited[$p])) continue; $visited[$p]=true;
        foreach($edges as $e) if($e['from_id']===$p) { $allowed[$e['to_id']]=true; $queue[]=$e['to_id']; }
    }
    foreach(rows('SELECT person_id FROM grants WHERE member_id=?',[$m['id']]) as $g) $allowed[$g['person_id']]=true;
    return array_keys($allowed);
}
function canEdit(array $m,string $personId): bool { return $m['role']==='admin' || in_array($personId,editableIds($m),true); }
function requireEdit(array $m,string $personId): void { if (!canEdit($m,$personId)) fail('This person is outside your editing branch. Request access first.',403); }
function personData(array $data): array {
    $clean=[];
    foreach(['first_name'=>120,'last_name'=>120,'maiden_name'=>120,'hebrew_name'=>120,'birth_date'=>10,'death_date'=>10,'birth_place'=>240,'notes'=>10000] as $k=>$max) {
        $v=$data[$k]??''; if(!is_string($v)||mb_strlen($v)>$max) fail('Invalid '.$k.'.'); $clean[$k]=trim($v);
    }
    if ($clean['first_name']==='' || $clean['last_name']==='') fail('First and last name are required.');
    foreach(['birth_date','death_date'] as $k) if($clean[$k]!=='' && (!preg_match('/^\d{4}(-\d{2}-\d{2})?$/D',$clean[$k]) || (strlen($clean[$k])===10 && !checkdate((int)substr($clean[$k],5,2),(int)substr($clean[$k],8,2),(int)substr($clean[$k],0,4))))) fail('Use a year or YYYY-MM-DD for dates.');
    if($clean['birth_date'] && $clean['death_date'] && $clean['death_date']<$clean['birth_date']) fail('Death cannot precede birth.');
    return $clean;
}

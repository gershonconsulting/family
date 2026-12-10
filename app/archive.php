<?php
declare(strict_types=1);

function archiveEnabled(): bool { return env('FAMILY_ARCHIVE')==='1'; }
function archiveLive(): bool { return (bool)env('FAMILY_BRIDGE_KEY'); }
function archiveRequest(string $action,array $payload=[]): array {
    if(!archiveLive()) fail('This working copy is read-only until its private database connection is enabled.',503);
    $ch=curl_init(env('FAMILY_BRIDGE_URL'));
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_TIMEOUT=>30,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_HTTPHEADER=>[
        'Content-Type: application/json','Authorization: Bearer '.env('FAMILY_PLATFORM_JWT'),'apikey: '.env('FAMILY_PLATFORM_JWT'),'X-Family-Key: '.env('FAMILY_BRIDGE_KEY')
    ],CURLOPT_POSTFIELDS=>json_encode(['action'=>$action,...$payload],JSON_THROW_ON_ERROR)]);
    $body=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
    $result=json_decode($body?:'',true);
    if($code<200||$code>=300||!is_array($result)) fail($code===409?'The database could not save this change. Refresh the profile, check the source and try again.':'The private family database is unavailable. Please try again.', $code===409?409:503);
    return $result;
}
function archiveSnapshot(): array {
    static $snapshot;
    if(!$snapshot){
        if(archiveLive()) $snapshot=archiveRequest('snapshot');
        else {
            $path=env('PRIVATE_DIR',dirname(__DIR__).'/data').'/archive-snapshot.json';
            if(!is_file($path)) fail('The family archive has not been prepared.',503);
            $snapshot=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        }
    }
    return $snapshot;
}
function archiveTree(array $snapshot): array {
    $byId=[]; $claimsByPerson=[];
    foreach($snapshot['people'] as $p) $byId[$p['id']]=['id'=>$p['id'],'first_name'=>'','last_name'=>'','maiden_name'=>'','hebrew_name'=>'','birth_date'=>'','death_date'=>'','birth_place'=>'','notes'=>'','deceased'=>false,'revision'=>'','version'=>1,'can_edit'=>archiveLive(),'source_ids'=>[],'review_count'=>0,'field_claims'=>[]];
    $fieldMap=['given_names'=>'first_name','family_name'=>'last_name','birth_surname'=>'maiden_name','birth_date'=>'birth_date','death_date'=>'death_date','birth_place'=>'birth_place','notes'=>'notes'];
    $relations=[];$attributes=[];
    foreach($snapshot['claims'] as $c){
        if(!isset($byId[$c['subject_person_id']]))continue;
        $p=&$byId[$c['subject_person_id']];$id=$p['id'];
        if(strcmp($c['created_at'],$p['revision'])>0)$p['revision']=$c['created_at'];
        $p['source_ids'][$c['primary_source_id']]=true;
        if($c['status']!=='confirmed')$p['review_count']++;
        if($c['status']==='rejected')continue;
        if($c['claim_kind']==='attribute'){
            $attributes[$id][$c['predicate']][]=$c;
        }elseif($c['predicate']==='parent_of'&&$c['status']!=='disputed'&&isset($byId[$c['related_person_id']])){
            $key=$id.':'.$c['related_person_id'];
            $relations[$key]??=['id'=>$c['id'],'from_id'=>$id,'to_id'=>$c['related_person_id'],'kind'=>'parent','claim_ids'=>[],'status'=>'proposed'];
            $relations[$key]['claim_ids'][]=$c['id'];if($c['status']==='confirmed')$relations[$key]['status']='confirmed';
        }
        unset($p);
    }
    foreach($byId as $id=>&$p){
        foreach($attributes[$id]??[] as $predicate=>$claims){
            // Prefer explicitly confirmed evidence. Otherwise show the earliest source,
            // preserving alternatives in the evidence panel rather than silently replacing it.
            usort($claims,fn($a,$b)=>(($b['status']==='confirmed')<=>($a['status']==='confirmed'))?:($a['status']==='confirmed'?strcmp($b['created_at'],$a['created_at']):strcmp($a['created_at'],$b['created_at']))?:strcmp($a['id'],$b['id']));
            $values=array_values(array_unique(array_column($claims,'value_text')));
            $p['field_claims'][$predicate]=['claim_ids'=>array_column($claims,'id'),'values'=>$values,'conflicting'=>count($values)>1];
            $eligible=array_values(array_filter($claims,fn($c)=>$c['status']!=='disputed'));
            if(!$eligible)continue;
            $claims=$eligible;
            if(isset($fieldMap[$predicate]))$p[$fieldMap[$predicate]]=$claims[0]['value_text']??'';
            if($predicate==='display_name')$p['display_name']=$claims[0]['value_text'];
            if($predicate==='deceased')$p['deceased']=$claims[0]['value_text']==='true';
        }
        // Display literal chart names until a sourced name contribution is confirmed.
        $p['display_name']??=trim($p['first_name'].' '.$p['last_name'])?:'Name not recorded';
        $p['source_ids']=array_keys($p['source_ids']);
    }unset($p);
    return ['people'=>array_values($byId),'relationships'=>array_values($relations),'self_id'=>env('FAMILY_OWNER_PERSON_ID'),'archive'=>true,'live'=>archiveLive(),'tree'=>$snapshot['tree'],'sources'=>$snapshot['sources'],'claim_count'=>count($snapshot['claims'])];
}
function archiveRoutes(string $path,string $method,array $m): void {
    if(str_starts_with($path,'/api/import/'))fail('Source imports for the consolidated archive are reviewed separately so provenance and earlier versions are preserved.');
    $snap=archiveSnapshot();
    if($path==='/api/tree')jsonResponse(archiveTree($snap));
    if($path==='/api/sources'){
        $map=[];foreach($snap['contributors'] as $c)$map[$c['id']]=$c['display_name'];
        $sources=$snap['sources'];
        $files=json_decode(@file_get_contents(env('PRIVATE_DIR',dirname(__DIR__).'/data').'/source-files.json')?:'{}',true);
        foreach($sources as &$s){$s['contributor']=$map[$s['contributor_id']]??'Contributor not recorded';$s['claim_count']=count(array_filter($snap['claims'],fn($c)=>$c['primary_source_id']===$s['id']));$s['file_available']=isset($files[$s['id']]);$s['extraction_status']=$files[$s['id']]['extraction_status']??'needs_review';}unset($s);jsonResponse($sources);
    }
    if(preg_match('~^/api/sources/([a-f0-9-]{36})/file$~D',$path,$match)){
        if(!array_filter($snap['sources'],fn($s)=>$s['id']===$match[1]))fail('Source not found.',404);
        $dir=realpath(env('PRIVATE_DIR',dirname(__DIR__).'/data'));$map=json_decode(file_get_contents($dir.'/source-files.json'),true);
        $f=isset($map[$match[1]])?realpath($dir.'/'.$map[$match[1]]['path']):false;
        if(!$f||!str_starts_with($f,$dir.DIRECTORY_SEPARATOR)||strtolower(pathinfo($f,PATHINFO_EXTENSION))!=='pdf')fail('Original source is unavailable.',404);
        header('Content-Type: application/pdf');header('Content-Disposition: inline; filename="family-source.pdf"');readfile($f);exit;
    }
    if(preg_match('~^/api/evidence/([a-f0-9-]{36})$~D',$path,$match)){
        $claims=array_values(array_filter($snap['claims'],fn($c)=>$c['subject_person_id']===$match[1]||$c['related_person_id']===$match[1]));jsonResponse(['claims'=>$claims,'sources'=>$snap['sources'],'contributors'=>$snap['contributors']]);
    }
    if($path==='/api/review'){
        if($method==='POST'){admin($m);$d=input();jsonResponse(archiveRequest('review',['claim_id'=>(string)($d['claim_id']??''),'status'=>(string)($d['status']??'')]));}
        jsonResponse(['claims'=>array_values(array_filter($snap['claims'],fn($c)=>$c['status']!=='confirmed'&&$c['status']!=='rejected')),'sources'=>$snap['sources']]);
    }
    if(preg_match('~^/api/people/([a-f0-9-]{36})$~D',$path,$match)&&$method==='POST'){
        admin($m);$d=input();$tree=archiveTree($snap);$p=null;foreach($tree['people'] as $r)if($r['id']===$match[1])$p=$r;
        if(!$p)fail('Person not found.',404);
        if(($d['revision']??'')!==$p['revision'])fail('Someone added new evidence. Refresh and review it before saving.',409);
        $clean=personData($d);$map=['first_name'=>'given_names','last_name'=>'family_name','maiden_name'=>'birth_surname','birth_date'=>'birth_date','death_date'=>'death_date','birth_place'=>'birth_place','notes'=>'notes'];$changes=[];
        foreach($map as $field=>$predicate)if($clean[$field]!==$p[$field])$changes[]=['predicate'=>$predicate,'value'=>$clean[$field],'source_id'=>$d['source_id']??''];
        if(!$changes)jsonResponse(['ok'=>true]);
        $result=archiveRequest('append',['person_id'=>$p['id'],'revision'=>$p['revision'],'changes'=>$changes]);jsonResponse($result);
    }
    if($path==='/api/activity'){
        $people=[];foreach(archiveTree($snap)['people'] as $p)$people[$p['id']]=$p;
        $contributors=[];foreach($snap['contributors'] as $c)$contributors[$c['id']]=$c['display_name'];
        $changes=array_values(array_filter($snap['claims'],fn($c)=>$c['entered_by_contributor_id']!==null));
        usort($changes,fn($a,$b)=>strcmp($b['created_at'],$a['created_at']));
        jsonResponse(array_map(fn($c)=>['id'=>$c['id'],'action'=>'evidence.added','person_id'=>$c['subject_person_id'],'created_at'=>strtotime($c['created_at']),'first_name'=>$people[$c['subject_person_id']]['display_name']??'','last_name'=>'','author'=>$contributors[$c['entered_by_contributor_id']]??'Family contributor'],array_slice($changes,0,50)));
    }
    if(in_array($path,['/api/invitations','/api/contacts','/api/people','/api/access'],true)&&$method==='POST')fail('The real-data review version supports sourced edits. Family invitations, contacts and relationship changes will be enabled after sign-in and permissions are configured.');
}

<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
require dirname(__DIR__).'/app/permissions.php';
require dirname(__DIR__).'/app/import.php';
require dirname(__DIR__).'/app/invitations.php';
// Bootstrap the private CSV and reserve the initial administrator email.
$email=strtolower(env('BOOTSTRAP_ADMIN_EMAIL')); $csv=$argv[1]??''; $personId=$argv[2]??'';
if(!filter_var($email,FILTER_VALIDATE_EMAIL)||!is_file($csv)||!$personId) exit("Set BOOTSTRAP_ADMIN_EMAIL; supply private CSV path and admin Person ID.\n");
if(query('SELECT COUNT(*) FROM members')->fetchColumn()>0) exit("Administrator bootstrap only works on a new database.\n");
$parsed=parseCsv($csv); $person=null; foreach($parsed['records'] as $r) if($r['id']===$personId) $person=$r;
if(!$person) exit("Admin person was not found in CSV.\n");
transaction(function()use($parsed,$personId,$email){
    foreach($parsed['records'] as $r) query('INSERT INTO people (id,first_name,last_name,maiden_name,hebrew_name,birth_date,death_date,birth_place,notes) VALUES (?,?,?,?,?,?,?,?,?)',[$r['id'],...array_values(personData($r))]);
    $seen=[]; foreach($parsed['edges'] as [$from,$to,$kind]) { if($kind==='partner'&&strcmp($from,$to)>0) [$from,$to]=[$to,$from]; $key="$from:$to:$kind"; if(isset($seen[$key])) continue; $seen[$key]=true; query('INSERT INTO relationships (id,from_id,to_id,kind) VALUES (?,?,?,?)',[uid(),$from,$to,$kind]); }
    // Empty google_sub reserves this identity until the verified first Google sign-in.
    query('INSERT INTO members (id,person_id,email,role,created_at) VALUES (?,?,?,?,?)',[uid(),$personId,$email,'admin',time()]);
});
echo "Private tree imported; administrator email reserved for first verified Google sign-in.\n";

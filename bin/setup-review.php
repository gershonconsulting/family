<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
require dirname(__DIR__).'/app/archive.php';
if(env('APP_ENV')!=='review'||!archiveEnabled())exit("Explicit private review configuration required.\n");
db()->exec(file_get_contents(dirname(__DIR__).'/app/schema.sql'));
$tree=archiveTree(archiveSnapshot());
transaction(function()use($tree){
 foreach($tree['people'] as $p){
  if(!one('SELECT id FROM people WHERE id=?',[$p['id']]))query('INSERT INTO people (id,first_name,last_name,birth_date,death_date,birth_place,notes) VALUES (?,?,?,?,?,?,?)',[$p['id'],$p['first_name'],$p['last_name'],$p['birth_date'],$p['death_date'],$p['birth_place'],$p['notes']]);
 }
 $id=env('FAMILY_OWNER_PERSON_ID');
 if(!one('SELECT id FROM members WHERE person_id=?',[$id]))query('INSERT INTO members (id,person_id,email,role,created_at) VALUES (?,?,?,?,?)',[uid(),$id,'local-owner@review.invalid','admin',time()]);
});
echo count($tree['people'])." sourced profiles ready for private review.\n";

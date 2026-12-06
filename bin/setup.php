<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
require dirname(__DIR__).'/app/permissions.php';
if(!is_dir(dirname(__DIR__).'/data')) mkdir(dirname(__DIR__).'/data',0700,true);
db()->exec(file_get_contents(dirname(__DIR__).'/app/schema.sql'));
echo "Schema ready.\n";
if(in_array('--demo',$argv,true)) {
    if(!demo()) exit("APP_ENV=demo is required.\n");
    if(query('SELECT COUNT(*) FROM people')->fetchColumn()>0) exit("Database is not empty; nothing changed.\n");
    transaction(function(){
        // Entirely fictional demonstration family, unrelated to the owner's genealogy.
        $people=[['p1','Henri','Laurent','1938','2019','Lyon'],['p2','Rose','Laurent','1941','','Nice'],['p3','Morgan','Laurent','1963','','Paris'],['p4','Camille','Laurent','1965','','Lyon'],['p5','Sophie','Martin','1968','','Bordeaux'],['p6','Alex','Laurent','1988','','Paris'],['p7','Lou','Martin','1990','','Lille'],['p8','Emma','Laurent','1992','','Paris'],['p9','Noah','Laurent','2016','','Lyon'],['p10','Jules','Laurent','2020','','Lyon'],['p11','Lucas','Petit','1989','','Tours'],['p12','Alice','Petit','2019','','Tours']];
        foreach($people as [$id,$first,$last,$birth,$death,$place]) query('INSERT INTO people (id,first_name,last_name,birth_date,death_date,birth_place,notes) VALUES (?,?,?,?,?,?,?)',[$id,$first,$last,$birth,$death,$place,'Fictional example profile.']);
        foreach([['p1','p2','partner'],['p1','p3','parent'],['p2','p3','parent'],['p1','p4','parent'],['p2','p4','parent'],['p3','p5','partner'],['p3','p6','parent'],['p5','p6','parent'],['p3','p8','parent'],['p5','p8','parent'],['p6','p7','partner'],['p6','p9','parent'],['p7','p9','parent'],['p6','p10','parent'],['p7','p10','parent'],['p8','p11','partner'],['p8','p12','parent'],['p11','p12','parent']] as $edge) query('INSERT INTO relationships (id,from_id,to_id,kind) VALUES (?,?,?,?)',[uid(),...$edge]);
        query('INSERT INTO members (id,person_id,email,role,created_at) VALUES (?,?,?,?,?)',['demo-member','p6','alex@example.com','member',time()]);
    }); echo "Fictional demo initialized.\n";
}

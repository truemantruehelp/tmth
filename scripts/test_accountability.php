<?php
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../includes/accountability.php';
if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) {
    echo "Tests require PDO SQLite. No production data is used.\n";
    exit(2);
}
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role,status,is_guest);
INSERT INTO users VALUES (1,'admin','active',0),(2,'admin','active',0),(3,'admin','inactive',0);");
$sql = file_get_contents(__DIR__.'/../sql/accountability.sql');
$sql = str_replace('INT AUTO_INCREMENT PRIMARY KEY','INTEGER PRIMARY KEY',$sql);
$db->exec(preg_replace(['/ ENGINE=.*?;/','/,\s*INDEX \([^)]+\)/'],[';',''],$sql));
function verifyHub($ok) { if (!$ok) throw new Exception('Unexpected result'); }
function deniedHub($fn) {
    try { $fn(); } catch (InvalidArgumentException $e) { return; }
    throw new Exception('Expected rejection');
}
$case = ['topic'=>'Safeguarding','agree'=>'yes','message'=>'Private report'];
deniedHub(fn()=>hubReceive($db,'concerns',$case));
$db->exec('INSERT INTO tmth_concern_reviewers VALUES(1),(3)');
verifyHub(hubReviewer($db,1) && !hubReviewer($db,2) && !hubReviewer($db,3));
verifyHub(strlen(hubReceive($db,'concerns',$case))===16);
deniedHub(fn()=>hubReceive($db,'partners',$case));
$partner = ['topic'=>'Training','organization'=>'Example','contact'=>'admin@example.org']+$case;
hubReceive($db,'partners',$partner);
$action = ['id'=>1,'revision'=>1,'state'=>'In review','note'=>'Triage'];
deniedHub(fn()=>hubAction($db,'concerns',2,$action));
deniedHub(fn()=>hubAction($db,'partners',2,$action));
hubAction($db,'concerns',1,$action);
deniedHub(fn()=>hubAction($db,'concerns',1,$action));
verifyHub((int)$db->query('SELECT COUNT(*) FROM tmth_inquiry_actions')->fetchColumn()===1);
$draft = ['action'=>'draft','topic'=>'policy','title'=>'Test','body'=>'Private draft','version_label'=>'v1','review_on'=>'2028-01-01'];
$today = '2027-01-01';
hubPublish($db,1,$draft,$today);
$publish = ['action'=>'publish','checked'=>'yes','id'=>1];
deniedHub(fn()=>hubPublish($db,1,$publish,$today));
deniedHub(fn()=>hubPublish($db,2,$publish,'2028-01-01'));
hubPublish($db,2,$publish,$today);
verifyHub($db->query('SELECT state FROM tmth_publications')->fetchColumn()==='published');
hubPublish($db,1,['action'=>'archive','id'=>1],$today);
verifyHub($db->query('SELECT state FROM tmth_publications')->fetchColumn()==='archived');
echo "Accountability workflow tests passed\n";

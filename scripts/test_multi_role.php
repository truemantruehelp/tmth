<?php
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/accounting.php';
require_once __DIR__.'/../includes/new_applicant_stories.php';
$dsn=getenv('TMTH_ROLE_TEST_DSN')?:'sqlite::memory:';
if ($dsn!=='sqlite::memory:' && (!str_starts_with($dsn,'mysql:') || !preg_match('/(?:^|;)dbname=tmth_roles_test(?:;|$)/',substr($dsn,6)))) {
    throw new RuntimeException('Use an empty database named tmth_roles_test.');
}
$pdo=new PDO($dsn,getenv('TMTH_ROLE_TEST_USER')?:null,getenv('TMTH_ROLE_TEST_PASSWORD')?:null);
$sqlite=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite';
if (!$sqlite && $pdo->query('SHOW TABLES')->fetchColumn()) throw new RuntimeException('Test database is not empty.');
$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
if ($sqlite) $pdo->exec('PRAGMA foreign_keys=ON');
$pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,status TEXT,is_guest INTEGER,email TEXT,password TEXT);
CREATE TABLE tmth_accountants(user_id INTEGER PRIMARY KEY);
CREATE TABLE tmth_ops_hr(user_id INTEGER PRIMARY KEY);
CREATE TABLE tmth_applicant_story_staff(user_id INTEGER PRIMARY KEY,granted_by INTEGER);
CREATE TABLE tmth_program_staff(user_id INTEGER PRIMARY KEY,program TEXT);
CREATE TABLE tmth_ops_records(staff_user INTEGER,kind TEXT,state TEXT,payload TEXT);");
$sql=file_get_contents(__DIR__.'/../sql/multi_role.sql');
if ($sqlite) {
    $sql=str_replace(['BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY',' ON UPDATE CURRENT_TIMESTAMP'],['INTEGER PRIMARY KEY',''],$sql);
    $sql=preg_replace(['/ ENGINE=.*?;/','/,\s*INDEX \([^)]+\)/'],[';',''],$sql);
}
$pdo->exec($sql);$pdo->exec($sql); // idempotent additive migration
$insert=$pdo->prepare('INSERT INTO users VALUES(?,?,?,?,?,?)');
foreach ([[1,'admin','active',0],[2,'user','active',0],[3,'user','active',1],[4,'user','inactive',0],[5,'user','active',0],[6,'admin','active',0]] as $u) {
    $insert->execute([...$u,'person'.$u[0].'@example.org',password_hash('a-test-password-123',PASSWORD_DEFAULT)]);
}
$pdo->exec("INSERT INTO tmth_accountants VALUES(2);
INSERT INTO tmth_ops_hr VALUES(1),(2);
INSERT INTO tmth_program_staff VALUES(5,'gp');
INSERT INTO tmth_applicant_story_staff VALUES(5,1);");
$pdo->prepare('INSERT INTO tmth_ops_records VALUES(?,?,?,?)')->execute([2,'employees','Active',json_encode(['email'=>'person2@example.org'])]);
function check($v,string $message): void { if (!$v) throw new RuntimeException($message); }
function rejected(callable $fn): void { try {$fn();} catch (InvalidArgumentException $e) {return;} throw new RuntimeException('Unauthorized action accepted'); }
function signAs(int $id,string $loginRole='user'): void {
    global $pdo;
    $_SESSION=['user_id'=>$id,'password_authenticated'=>true,'user_role'=>$loginRole];
    if ($loginRole==='admin') $_SESSION['tmth_admin_grant']=tmthAdminGrant($pdo,$id);
}
function switchAs(string $role): void { global $pdo; tmthRoleSwitch($pdo,$role,tmthRoleToken()); }
signAs(1,'admin');
check(isAdmin() && tmthActiveRole($pdo)==='admin','Existing admin');
check(tmthAssignedRoles($pdo,2)===['hr','accountant','employee','donor'],'Legacy roles preserved');
check(tmthAssignedRoles($pdo,5)===['donor','gp','applicant_stories'],'Legacy doctor and applicant staff preserved');
check(tmthAssignedRoles($pdo,3)===[] && tmthAssignedRoles($pdo,4)===[],'Guest and inactive denied');
foreach (['chairman','board','volunteer'] as $role) tmthRoleManage($pdo,2,$role,true,'Clinic project');
rejected(fn()=>tmthRoleManage($pdo,3,'accountant',true));
rejected(fn()=>tmthRoleManage($pdo,4,'chairman',true));
rejected(fn()=>tmthRoleManage($pdo,1,'admin',false));
rejected(fn()=>tmthRoleManage($pdo,5,'admin',true));
check(count(tmthAssignedRoles($pdo,2))===7,'Multiple simultaneous assignments');
check(tmthRoleQuery($pdo,"SELECT assignment FROM tmth_role_overrides WHERE user_id=2 AND role_key='volunteer'")->fetchColumn()==='Clinic project','Volunteer assignment');
signAs(2);
check(tmthActiveRole($pdo)==='accountant' && accountingAccess($pdo)==='accountant','Existing accountant default');
$token=tmthRoleToken();
rejected(fn()=>tmthRoleSwitch($pdo,'admin',$token));
rejected(fn()=>tmthRoleSwitch($pdo,'hr','wrong-token'));
rejected(fn()=>tmthRoleManage($pdo,2,'admin',true));
switchAs('hr');
check(tmthRoleIs($pdo,'hr') && accountingAccess($pdo)===null && !isAdmin(),'No union of privileges');
rejected(fn()=>tmthRoleSwitch($pdo,'accountant',$token));
switchAs('employee');
check(tmthRoleIs($pdo,'employee'),'Employee role');
switchAs('chairman');check(!isAdmin() && !programAccess($pdo),'Chairman not admin');
switchAs('board');check(!isAdmin() && !accountingAccess($pdo),'Board not accountant');
switchAs('volunteer');check(!isAdmin(),'Volunteer not admin');
switchAs('donor');check(!isAdmin() && !programAccess($pdo),'Donor not staff');
$session2=$_SESSION;
signAs(1,'admin');
tmthRoleManage($pdo,2,'donor',false);
tmthRoleManage($pdo,2,'employee',false);
tmthRoleManage($pdo,2,'accountant',false);
$_SESSION=$session2;
check(tmthActiveRole($pdo)===null,'Active role revoked immediately');
rejected(fn()=>switchAs('employee'));
rejected(fn()=>switchAs('accountant'));
switchAs('hr');check(tmthRoleIs($pdo,'hr'),'Other roles unaffected');
$session2=$_SESSION;
signAs(1,'admin');
tmthRoleManage($pdo,2,'admin',true);
$_SESSION=$session2;
rejected(fn()=>switchAs('admin'));
signAs(2,'admin');
check(isAdmin(),'Admin after new authentication');
$oldAdmin=$_SESSION;
signAs(1,'admin');
tmthRoleManage($pdo,2,'admin',false);
tmthRoleManage($pdo,2,'admin',true);
$_SESSION=$oldAdmin;
check(!isAdmin(),'Revoked then regranted admin requires fresh MFA login');
signAs(5);check(programAccess($pdo)==='gp','Doctor login preserved');
switchAs('applicant_stories');check(tmthApplicantPermissions($pdo)['staff'] && programAccess($pdo)===null,'Programme isolation');
signAs(3);check(!tmthSessionRoles($pdo),'Guest database flag enforced');
signAs(2,'admin');$_SESSION['guest_user']=true;check(!isAdmin(),'Guest session denied');
signAs(1,'admin');switchAs('donor');check(!isAdmin() && !accountingAccess($pdo),'Admin explicitly operating as donor');
switchAs('admin');
check((int)$pdo->query("SELECT COUNT(*) FROM tmth_role_audit WHERE event_name='role_switch'")->fetchColumn()>=8,'Switch audit recorded');
check((int)$pdo->query("SELECT COUNT(*) FROM tmth_role_audit WHERE event_name='role_revoked'")->fetchColumn()===4,'Revocation audit recorded');
$pdo->exec('DROP TABLE tmth_role_audit');
try { tmthRoleManage($pdo,1,'chairman',true); throw new RuntimeException('Grant succeeded without audit'); } catch (PDOException $e) {}
check(!in_array('chairman',tmthAssignedRoles($pdo,1),true),'Grant rolled back on audit failure');
echo "Multi-role, isolation, revocation and audit tests passed\n";

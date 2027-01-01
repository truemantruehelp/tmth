<?php
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/ops_views.php';
if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) exit("PDO SQLite required\n");
// SQLite serializes writes and has no row-lock clause.
$db=new class('sqlite::memory:') extends PDO {
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        return parent::prepare(str_replace(' FOR UPDATE','',$query),$options);
    }
};
$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role,status,is_guest);
INSERT INTO users VALUES (1,'admin','active',0),(2,'admin','active',0),(3,'admin','active',0);
CREATE TABLE tmth_completed_activities(completed_on);
CREATE TABLE tmth_ledger(id INTEGER PRIMARY KEY,entry_date,amount,kind,category,posted_at,reversal_at,reversal_date);
INSERT INTO tmth_ledger VALUES(1,'2026-03-22','25.99','expense','Travel',1,1,'2026-03-24'),
(2,'2026-03-22','50','donation','Clinic',1,null,null),(3,'2026-03-23','10.55','expense','Travel',1,null,null);");
foreach (['payment_method','reference','notes','campaign_id','campaign_title','donor_id','donation_id','receipt_key','submission_key','created_by','posted_by','reversal_by','reversal_reason'] as $field) {
    $db->exec("ALTER TABLE tmth_ledger ADD COLUMN $field");
}
$sql=file_get_contents(__DIR__.'/../sql/operations.sql');
$sql=str_replace(['INT AUTO_INCREMENT PRIMARY KEY',' ON UPDATE CURRENT_TIMESTAMP'],['INTEGER PRIMARY KEY',''],$sql);
$db->exec(preg_replace(['/ ENGINE=.*?;/','/,\s*INDEX \([^)]+\)/'],[';',''],$sql));
$db->exec('INSERT INTO tmth_ops_hr VALUES (1),(2)');
function opsAssert($valid,string $case): void { if (!$valid) throw new Exception($case); }
function opsReject($fn): void {
    try { $fn(); } catch (InvalidArgumentException $e) { return; }
    throw new Exception('Invalid operation accepted');
}
function opsChange($kind,$id,$state,$data=[],$actor=1) {
    global $db;
    $r=opsGet($db,$kind,$id);
    return opsSave($db,$kind,$actor,['id'=>$id,'revision'=>$r['revision'],'state'=>$state,'reason'=>'Checked']+$data+opsData($r));
}
$vacancy=['title'=>'Coordinator','team'=>'Local services','location'=>'Narayanganj','contract'=>'Full time','salary'=>'20000 BDT',
    'description'=>'Coordinate clinics','criteria'=>"Clinic coordination\nExcel",'end'=>'2099-01-01','state'=>'Open'];
opsReject(fn()=>opsSave($db,'jobs',3,$vacancy));
$job=opsSave($db,'jobs',1,$vacancy);
$app=['parent'=>$job,'name'=>'Test','email'=>'test@example.org','cv'=>'I organized a clinic. I use Excel.',
    'motivation'=>'Community work','consent'=>'yes','state'=>'Hired'];
$a=opsSave($db,'applications',null,$app);
opsAssert(opsGet($db,'applications',$a)['state']==='Applied','Injected state');
opsReject(fn()=>opsSave($db,'applications',null,$app));
opsReject(fn()=>opsChange('applications',$a,'Interview',['interview'=>'2026-01-01T12:10']));
opsChange('applications',$a,'Shortlisted');
opsChange('applications',$a,'Interview',['interview'=>'2026-01-01T12:10']);
opsChange('applications',$a,'Offered',['offer'=>'Agreed','feedback'=>'Verified']);
opsReject(fn()=>opsChange('applications',$a,'Hired'));
opsChange('applications',$a,'Hired',['accepted'=>'signed-01','start'=>'2026-01-01']);
opsReject(fn()=>opsChange('applications',$a,'Hired'));
$emp=$db->query("SELECT id FROM tmth_ops_records WHERE kind='employees'")->fetchColumn();
$db->exec("ALTER TABLE users ADD COLUMN email VARCHAR(180);
INSERT INTO users(id,role,status,is_guest,email) VALUES (4,'user','active',0,'test@example.org'),(5,'user','active',0,'other@example.org')");
opsReject(fn()=>opsChange('employees',$emp,'Active',['account'=>'5','confirm_account'=>'yes']));
opsChange('employees',$emp,'Active',['account'=>'4','confirm_account'=>'yes','salary'=>'20000']);
opsAssert(opsEmployee($db,4)!==null && opsEmployee($db,5)===null,'Employee link');
$request=['type'=>'Annual','start'=>'2026-05-02','end'=>'2026-05-04'];
opsRequestLeave($db,4,$request);
opsReject(fn()=>opsRequestLeave($db,4,$request));
opsReject(fn()=>opsRequestLeave($db,5,$request));
opsAssert(payrollMonth($db,'2026-03')[1]['Unprepared']===2000000,'Salary preview');
opsAssert(!payrollMonth($db,'2025-12')[0],'Before start date');
ob_start();
opsForm('pay',['parent'=>$emp,'period'=>'2026-03','base'=>'20000'],'test',[],[$emp=>'Test Employee',999=>'Another Employee']);
$form=ob_get_clean();
opsAssert(str_contains($form,'Test Employee') && !str_contains($form,'Another Employee') &&
    str_contains($form,'type="hidden" name="parent" value="'.$emp.'"'),'Prefilled salary stays with selected employee');
$pay=opsSave($db,'pay',1,['parent'=>$emp,'state'=>'Draft','period'=>'2026-03','base'=>'20000','extras'=>'50.03','deductions'=>'42']);
opsReject(fn()=>opsChange('pay',$pay,'Approved'));
opsChange('pay',$pay,'Approved',[],2);
opsReject(fn()=>opsSave($db,'pay',1,['id'=>$pay,'revision'=>1,'state'=>'Draft','reason'=>'Old tab']+opsData(opsGet($db,'pay',$pay))));
$receipt=['payment'=>'salary-1','method'=>'cash','paid_on'=>'2026-03-30'];
opsReject(fn()=>opsChange('pay',$pay,'Paid',['payment'=>'salary-1']));
opsReject(fn()=>opsChange('pay',$pay,'Paid',['base'=>'999']+$receipt));
opsReject(fn()=>opsChange('pay',$pay,'Paid',['paid_on'=>'2099-01-01']+$receipt));
opsChange('pay',$pay,'Paid',$receipt);
opsAssert(payrollMonth($db,'2026-03')[1]['Paid']===2000803,'Paid totals');
$ledger=opsData(opsGet($db,'pay',$pay))['ledger'];
opsAssert(opsBalance($db,'2026-01-01','2026-12-31','Salaries')['expenses']===2000803,'Posted payroll');
opsReject(fn()=>opsSave($db,'pay',1,['parent'=>$emp,'state'=>'Draft','period'=>'2026-03','base'=>'20000','extras'=>'0','deductions'=>'0']));
opsReject(fn()=>opsChange('pay',$pay,'Paid',$receipt));
opsReject(fn()=>opsChange('pay',$pay,'Draft'));
$next=opsSave($db,'pay',1,['parent'=>$emp,'state'=>'Draft','period'=>'2026-04','base'=>'21000','extras'=>'0','deductions'=>'0']);
opsChange('pay',$next,'Approved',[],2);
opsReject(fn()=>opsChange('pay',$next,'Paid',$receipt));
opsAssert(opsGet($db,'pay',$next)['state']==='Approved','Duplicate receipt rolled back');
$db->exec("CREATE TRIGGER reject_salary BEFORE INSERT ON tmth_ledger BEGIN SELECT RAISE(ABORT,'ledger unavailable'); END");
opsReject(fn()=>opsChange('pay',$next,'Paid',['payment'=>'salary-2']+$receipt));
$db->exec('DROP TRIGGER reject_salary');
opsAssert(opsGet($db,'pay',$next)['state']==='Approved','Ledger failure rolled back');
$bank=['state'=>'Matched','ledger'=>'1','event'=>'Reversal','day'=>'2026-03-24','reference'=>'B1','amount'=>'25.99'];
opsReject(fn()=>opsSave($db,'bank',1,['amount'=>'25.98']+$bank));
opsSave($db,'bank',1,$bank);
opsReject(fn()=>opsSave($db,'bank',1,['reference'=>'B2']+$bank));
opsAssert(opsBalance($db,'2026-01-01','2026-12-31','Travel')['expenses']===1055,'Budget');
opsAssert(opsAnnual($db,'2026')['Net movement']==='BDT -19,968.58','Year total');
$db->beginTransaction();
accountingUpdate($db,'reverse',$ledger,2,'Cancelled voucher');
$db->commit();
opsAssert(opsGet($db,'pay',$pay)['state']==='Draft','Reversed salary requires fresh approval');
opsChange('pay',$pay,'Approved',[],2);
opsChange('pay',$pay,'Paid',$receipt);
$v=opsSave($db,'volunteers',null,['name'=>'Test','email'=>'v@example.org','skills'=>'Mentoring','consent'=>'yes']);
opsSave($db,'service',1,['parent'=>$v,'state'=>'Verified','title'=>'Tutoring','day'=>'2026-02-02','hours'=>'2.5','supervisor'=>'Test']);
opsAssert(opsAnnual($db,'2026')['Verified volunteer hours']==='2.50','Volunteer service');
opsSave($db,'meetings',1,['title'=>'Meeting','when'=>'2026-03-01T10:00','venue'=>'Office','agenda'=>'Report','chair'=>'Example','state'=>'Approved','attendance'=>'Test','minutes'=>'Done']);
opsAssert((int)opsAnnual($db,'2026')['Meetings with approved minutes']===1,'Minutes');
opsAssert(opsEvidence('Excel',$app['cv'])[0][1]==='I use Excel.','Evidence');
opsAssert(opsCode('12345678901234567890',1)==='287082','RFC 6238');
opsAssert(opsBase32('foobar')==='MZXW6YTBOI','Base32');
putenv('TMTH_MFA_KEY='.bin2hex(random_bytes(32)));
$secret=random_bytes(20);
$code=opsCode($secret,intdiv(time(),30));
opsEnroll($db,1,$secret,$code);
$admin=['id'=>1,'role'=>'admin'];
opsAssert(!opsLoginCheck($db,$admin,$code),'Code reuse');
$db->exec('UPDATE tmth_ops_mfa SET last_tick=0');
opsAssert(opsLoginCheck($db,$admin,$code),'Correct code');
echo "Operations tests passed\n";

<?php
require_once __DIR__.'/includes/config.php';
require_once __DIR__.'/includes/ops_views.php';
hubHeaders();
header("Content-Security-Policy: default-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
if (!isLoggedIn() || empty($_SESSION['password_authenticated']) || isGuestUser()) redirect('login.php');
if (!tmthRoleIs($pdo,'employee')) { http_response_code(403); exit('Select your Employee role first.'); }
$user=(int)$_SESSION['user_id'];
$error='';
$tabs=['leave'=>'Leave','pay'=>'Payslips','attendance'=>'Attendance'];
$view=filter_input(INPUT_GET,'view')?:'leave';
if (!isset($tabs[$view])) { http_response_code(404); exit('Unavailable.'); }
try {
    $employee=opsEmployee($pdo,$user);
    if (!$employee) { http_response_code(403); exit('Ask HR to verify your account before using the employee portal.'); }
    $d=opsData($employee);
    $token=hubToken('staff-'.$user);
    if ($_SERVER['REQUEST_METHOD']==='POST' && $view==='leave') {
        try {
            opsRequestLeave($pdo,$user,$_POST);
            unset($_SESSION['hub_token']['staff-'.$user]);
            redirect('employee.php');
        } catch (InvalidArgumentException $e) { $error=$e->getMessage(); }
    }
    $id=(int)filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
    $q="SELECT * FROM tmth_ops_records WHERE parent_id=? AND kind=?";
    if ($view==='pay') $q.=" AND state='Paid'";
    $args=[$employee['id'],$view];
    if ($id) { $q.=' AND id=?'; $args[]=$id; }
    $rows=hubQuery($pdo,$q.' ORDER BY id DESC',$args)->fetchAll(PDO::FETCH_ASSOC);
    if ($id && !$rows) { http_response_code(404); exit('Record unavailable.'); }
} catch (Throwable $e) { http_response_code(503); exit('Staff records temporarily unavailable.'); }
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>TMTH · Employee portal</title><link rel="stylesheet" href="assets/css/accountability.css"><link rel="stylesheet" href="assets/css/operations.css"></head>
<body><main><div class="brand"><a href="roles.php">Switch role</a><a href="logout.php">Log out</a></div>
<header><small>TMTH · Employee #<?= (int)$employee['id'] ?></small><h1><?= opsEscape($d['name']) ?></h1>
<p><?= opsEscape($d['role'].' · '.$d['team'].' · '.$employee['state']) ?></p></header>
<nav><?php foreach ($tabs as $k=>$name): ?><a href="?view=<?= $k ?>" <?= $view===$k?'aria-current="page"':'' ?>><?= $name ?></a><?php endforeach; ?></nav>
<?php if ($error): ?><div role="alert" class="notice"><?= opsEscape($error) ?></div><?php endif; ?>
<?php if ($view==='leave'): ?>
<details <?= $error?'open':'' ?>><summary>Request leave</summary><form method="post">
<input type="hidden" name="token" value="<?= $token ?>">
<label>Type of leave<input name="type" maxlength="180" required></label>
<div class="fields"><label>First day<input type="date" name="start" required></label><label>Last day<input type="date" name="end" required></label></div>
<label>Coverage plan (optional, exclude medical details)<textarea name="notes" maxlength="800"></textarea></label>
<button>Submit request</button></form></details><?php endif; ?>
<?php if (!$rows): ?><section>No records available.</section><?php endif; ?>
<?php foreach ($rows as $r): $data=opsData($r); ?>
<article><span class="tag"><?= opsEscape($r['state']) ?></span>
<?php if ($view==='pay'): ?>
<h2>Payslip · <?= opsEscape($data['period']) ?></h2>
<?php unset($data['payment']); opsPrintData('pay',$data); ?>
<strong>Net <?= opsBdt(opsMoney($data['base'])+opsMoney($data['extras'])-opsMoney($data['deductions'])) ?></strong>
<?php if (!$id): ?><p><a href="?view=pay&amp;id=<?= (int)$r['id'] ?>">Open individual payslip</a></p>
<?php else: ?><button id="print">Save as PDF</button><script src="assets/js/accountability-print.js"></script><?php endif; ?>
<?php else: unset($data['notes']); opsPrintData($view,$data); endif; ?></article>
<?php endforeach; ?></main></body></html>

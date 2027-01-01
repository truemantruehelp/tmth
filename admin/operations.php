<?php
require_once __DIR__.'/../includes/config.php';
require_once __DIR__.'/../includes/ops_views.php';
hubHeaders();
header("Content-Security-Policy: default-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
$hrMode=tmthRoleIs($pdo,'hr');
if (!isAdmin() && !$hrMode) { http_response_code(403); exit('Administrator or HR sign-in required.'); }
$actor=(int)$_SESSION['user_id'];
$schema=opsSchema();
$kind=filter_input(INPUT_GET,'view')?:'home';
if ($hrMode && $kind!=='home' && !in_array($kind,OPS_HR,true)) { http_response_code(403); exit('HR register access only.'); }
$special=['home'=>'Operations and HR','annual'=>'Annual report','security'=>'Account security','audit'=>'Operations audit','ledger'=>'Ledger review'];
$today=accountingToday();
$id=(int)filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
$year=filter_input(INPUT_GET,'year')?:substr($today,0,4);
if (!preg_match('/^20[0-9]{2}$/D',$year)) { http_response_code(400); exit('Invalid year.'); }
$error='';
$page=max(1,min(100000,(int)filter_input(INPUT_GET,'page',FILTER_VALIDATE_INT)));
$offset=($page-1)*30;
$token=hubToken("ops-$actor-$kind");
$flash=$_SESSION['ops_flash'][$actor]??'';
unset($_SESSION['ops_flash'][$actor]);
try {
    $hr=(bool)hubQuery($pdo,'SELECT user_id FROM tmth_ops_hr WHERE user_id=?',[$actor])->fetchColumn();
    $adminHr=in_array($kind,OPS_HR,true);
    if ((!isset($schema[$kind]) && !isset($special[$kind])) || ($adminHr && !$hr)) {
        http_response_code(403); exit('Register unavailable. HR access must be assigned separately.');
    }
    $title=$special[$kind]??$schema[$kind][0];
    $record=$id && isset($schema[$kind])?opsGet($pdo,$kind,$id):[];
    $values=$record?opsData($record):[];
    $parents=[];
    $recordName='';
    if ($kind==='security') {
        $enabled=(bool)hubQuery($pdo,'SELECT user_id FROM tmth_ops_mfa WHERE user_id=?',[$actor])->fetchColumn();
        $ready=true;
        try { opsKey(); } catch (RuntimeException $e) { $ready=false; }
        if (!$enabled && $ready) {
            if (($_SESSION['ops_enroll'][$actor]['expires']??0)<time()) {
                $_SESSION['ops_enroll'][$actor]=['secret'=>random_bytes(20),'expires'=>time()+600];
            }
            $secret=$_SESSION['ops_enroll'][$actor]['secret'];
        }
    }
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        try {
            if ($kind==='security' && isset($secret)) {
                $hash=hubQuery($pdo,'SELECT password FROM users WHERE id=?',[$actor])->fetchColumn();
                if (!password_verify((string)filter_input(INPUT_POST,'password'),$hash)) throw new InvalidArgumentException('Check your current password.');
                opsEnroll($pdo,$actor,$secret,(string)filter_input(INPUT_POST,'code'));
                unset($_SESSION['ops_enroll'][$actor]);
                $_SESSION['ops_flash'][$actor]='Authenticator enabled. Use a fresh code at your next login.';
                redirect('operations.php?view=security');
            }
            if (!isset($schema[$kind]) || (int)($_POST['id']??0)!==$id) throw new InvalidArgumentException('Unknown action.');
            if ($hrMode && $kind==='pay' && ($_POST['state']??'')!=='Draft') throw new InvalidArgumentException('Switch to an authorized Administrator role to approve or finalize payroll.');
            $saved=opsSave($pdo,$kind,$actor,$_POST);
            $_SESSION['ops_flash'][$actor]='Saved record #'.$saved;
            redirect("operations.php?view=$kind&id=$saved");
        } catch (InvalidArgumentException $e) {
            $error=$e->getMessage();
            if (isset($schema[$kind])) $values=array_filter($_POST,'is_string')+$values;
        }
    }
    if ($kind==='home') {
        $counts=[];
        foreach (hubQuery($pdo,'SELECT kind,state,COUNT(*) AS total FROM tmth_ops_records'.($hrMode?' WHERE kind IN ('.implode(',',array_fill(0,count(OPS_HR),'?')).')':'').' GROUP BY kind,state',$hrMode?OPS_HR:[]) as $r) {
            $counts[$r['kind']][$r['state']]=(int)$r['total'];
        }
    } elseif ($kind==='audit') {
        $where=$hr?'':' WHERE kind NOT IN ('.implode(',',array_fill(0,count(OPS_HR),'?')).')';
        $list=hubQuery($pdo,"SELECT * FROM tmth_ops_events$where ORDER BY id DESC LIMIT 31 OFFSET $offset",$hr?[]:OPS_HR)->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($kind==='ledger') {
        $events=accountingEvents();
        $list=hubQuery($pdo,"SELECT e.id,e.event_date,e.event,e.kind,e.category,
            CASE WHEN e.event='Posting' THEN e.posted_by ELSE e.reversal_by END AS actor,
            CASE WHEN e.kind='expense' THEN -e.movement ELSE e.movement END AS signed_amount,
            r.id AS match_id FROM ($events) e LEFT JOIN tmth_ops_records r
            ON r.kind='bank' AND r.state='Matched' AND r.unique_ref=CONCAT('bank:',e.id,':',e.event)
            ORDER BY e.event_date DESC,e.id DESC,e.event DESC LIMIT 31 OFFSET $offset")->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($kind==='annual') {
        $metrics=opsAnnual($pdo,$year);
    } elseif (isset($schema[$kind])) {
        $parentKind=$schema[$kind][3]??null;
        if ($parentKind) {
            foreach (hubQuery($pdo,'SELECT id,payload FROM tmth_ops_records WHERE kind=? ORDER BY id DESC',[$parentKind]) as $p) $parents[$p['id']]=opsTitle($p);
        }
        if ($id) {
            $recordName=opsTitle($record);
            if ($adminHr) opsAudit($pdo,$actor,$kind,$id,'Opened HR record');
            $history=hubQuery($pdo,"SELECT * FROM tmth_ops_events WHERE kind=? AND record_id=? AND event_name<>'Opened HR record' ORDER BY id DESC",[$kind,$id])->fetchAll(PDO::FETCH_ASSOC);
            $children=hubQuery($pdo,'SELECT * FROM tmth_ops_records WHERE parent_id=? ORDER BY id DESC',[$id])->fetchAll(PDO::FETCH_ASSOC);
            if ($kind==='applications') $job=opsData(opsGet($pdo,'jobs',$record['parent_id']));
            if ($kind==='budgets') {
                $data=opsData($record);
                $spent=opsBalance($pdo,$data['year'].'-01-01',$data['year'].'-12-31',$data['category'])['expenses'];
            }
            if ($kind==='bank') $movement=opsMovement($pdo,opsData($record));
        } else {
            if ($kind==='pay') {
                $month=filter_input(INPUT_GET,'month')?:substr($today,0,7);
                if (!workflowDate($month.'-01')) throw new InvalidArgumentException('Invalid month.');
                [$salaryRows,$salaryTotals]=payrollMonth($pdo,$month);
                $values+=['period'=>$month,'extras'=>'0','deductions'=>'0'];
            }
            if ($kind==='employees' && !$hrMode && ($source=(int)filter_input(INPUT_GET,'volunteer',FILTER_VALIDATE_INT))) {
                $volunteer=opsGet($pdo,'volunteers',$source);
                $values+=array_intersect_key(opsData($volunteer),array_flip(['name','email','phone']));
            }
            $filter=filter_input(INPUT_GET,'status')?:'';
            $args=[$kind];
            $where='kind=?';
            if (in_array($filter,$schema[$kind][1],true)) { $where.=' AND state=?'; $args[]=$filter; }
            $parentFilter=(int)filter_input(INPUT_GET,'parent',FILTER_VALIDATE_INT);
            if ($parentKind && $parentFilter) {
                $where.=' AND parent_id=?';
                $args[]=$parentFilter;
                if ($kind==='pay') {
                    $profile=opsData(opsGet($pdo,'employees',$parentFilter));
                    $values+=['base'=>$profile['salary']??''];
                }
                $values['parent']=$values['parent']??$parentFilter;
            }
            $list=hubQuery($pdo,"SELECT * FROM tmth_ops_records WHERE $where ORDER BY id DESC LIMIT 31 OFFSET $offset",$args)->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch (InvalidArgumentException $e) {
    http_response_code(404); exit('Record unavailable.');
} catch (Throwable $e) {
    error_log('TMTH operations unavailable: '.get_class($e));
    http_response_code(503); exit('Operations temporarily unavailable. Check migrations and server configuration.');
}
$hints=[
    'applications'=>'Review each CV before deciding. Move from Applied to Shortlisted, Interview, Offered and Hired. Record the interview time, assessment, terms and signed acceptance. No automatic messages are sent.',
    'employees'=>'Add existing employees here. Accepted hires appear under Onboarding. Employee records do not grant login access.',
    'jobs'=>'Publish by choosing Open. Job terms are fixed after publication. Close the role or update the deadline as needed.',
    'bank'=>'Enter each statement line once. Match a ledger entry and event with the exact signed amount. Use a separate line for a reversal.',
    'budgets'=>'One budget per Accounting expense category and year. Save a draft for independent approval. Closed budgets are locked.',
    'pay'=>'One record per employee per month. A different HR-authorized administrator must approve the draft. After paying externally, select Paid and enter the date, method and unique reference to post the net salary to Accounting.',
    'meetings'=>'Record attendance and minutes before marking a meeting held. Use the meeting record to add resolutions.',
    'service'=>'Verified hours count toward the annual report.',
    'partners'=>'Record due diligence, agreement obligations and dates before marking an MoU signed.',
    'ledger'=>'Review postings and reversals, who recorded them and whether each movement has a matching bank line. Cash transactions may have no bank line.',
    'security'=>'Protect administrator sign-in with a six-digit authenticator code.',
    'audit'=>'New operations records, status changes, HR detail views and administrator verification events. HR details are restricted.',
    'annual'=>'Internal working report from recorded activity and posted accounts. Verify totals before sharing.'
];
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= opsEscape($title) ?> · TMTH</title>
<link rel="stylesheet" href="../assets/css/accountability.css"><link rel="stylesheet" href="../assets/css/operations.css"></head>
<body><main>
<div class="brand"><a href="operations.php"><img src="../assets/images/tmth-mark.png" width="40" alt="">TMTH Operations</a><a href="../roles.php">Switch role</a></div>
<header><small><?= $hrMode ? "HR Manager" : "Administration" ?> · <?= $today ?></small><h1><?= opsEscape($title) ?></h1>
<p><?= opsEscape($hints[$kind]??'Manage team records, decisions and follow-up dates in one place.') ?></p></header>
<?php if ($flash): ?><div class="notice" role="status"><?= opsEscape($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="notice" role="alert">Check this entry — <?= opsEscape($error) ?></div><?php endif; ?>
<?php if ($kind==='home'): ?>
<?php if (!$hrMode): ?><nav><a href="../join.php">Public applications</a><a href="board_committee.php">Board</a><a href="accounting.php">Accounting</a><a href="accountability.php?view=partners">Partner proposals</a><a href="ngo_roadmap.php">NGO Roadmap</a></nav><?php endif; ?>
<?php if (!$hr): ?><p class="notice warn">Recruitment and employee data require separate HR access. See the Operations setup guide.</p><?php endif; ?>
<?php foreach (OPS_GROUPS as $group=>$kinds):
    if (($hrMode && !in_array($kinds[0],OPS_HR,true)) || (!$hr && in_array($kinds[0],OPS_HR,true))) continue; ?>
<h2><?= $group ?></h2><div class="grid">
<?php foreach ($kinds as $k): ?>
<a class="metric tile" href="?view=<?= $k ?>"><span><?= $special[$k]??$schema[$k][0] ?></span><b><?= isset($schema[$k])?array_sum($counts[$k]??[]):'Open' ?></b>
<small><?= isset($schema[$k]) ? ($counts[$k][$schema[$k][1][0]]??0).' · '.$schema[$k][1][0] : 'View details' ?></small></a>
<?php endforeach; ?></div><?php endforeach; ?>
<?php else: ?>
<nav><a href="operations.php">← All operations</a>
<?php foreach (OPS_GROUPS as $group=>$kinds) if (in_array($kind,$kinds,true)) foreach ($kinds as $k): ?>
<a href="?view=<?= $k ?>" <?= $k===$kind?'aria-current="page"':'' ?>><?= $special[$k]??$schema[$k][0] ?></a>
<?php endforeach; ?></nav>
<?php if ($kind==='security'): ?>
<section><h2>Two-factor authentication</h2>
<?php if ($enabled): ?><span class="tag">Enabled</span><p>Enter your code with your password on the login page. Contact the server owner for recovery.</p>
<?php elseif (!$ready): ?><p>Set up the private server key and PHP Sodium before enrolling. Your existing sign-in continues to work.</p>
<?php else: ?>
<p>In your authenticator app add a time-based account called TMTH. Enter this private setup key. Keep it off shared screens.</p>
<code><?= opsBase32($secret) ?></code><form method="post"><input type="hidden" name="token" value="<?= $token ?>">
<label>Current password<input type="password" name="password" required autocomplete="current-password"></label>
<label>Current code<input inputmode="numeric" name="code" pattern="[0-9]{6}" required autocomplete="one-time-code"></label>
<button>Enable two-factor authentication</button></form><?php endif; ?></section>
<?php elseif ($kind==='annual'): ?>
<form class="tools"><input type="hidden" name="view" value="annual"><label>Calendar year<input name="year" type="number" min="2000" max="2099" value="<?= $year ?>"></label><button>Generate</button></form>
<section><h2>TrueManTrueHelp · <?= $year ?> annual report</h2><p>Internal draft · Bangladesh calendar year · Generated <?= $today ?></p>
<div class="grid"><?php foreach ($metrics as $label=>$v): ?><div class="metric"><?= $label ?><b><?= $v ?></b></div><?php endforeach; ?></div>
<p>Financial totals include posted ledger movements and reversals on their respective dates. Payroll and grants appear in financial totals only when posted to Accounting.</p>
<p>Management review __________________ &nbsp; Date ______________</p></section>
<?php elseif ($kind==='ledger'): ?>
<section class="rows">
<?php if (!$list): ?><p class="entry">No movements on this page.</p><?php endif; ?>
<?php foreach (array_slice($list,0,30) as $e): ?><div class="entry"><div>
<strong><?= opsEscape('#'.$e['id'].' · '.$e['event'].' · '.$e['category']) ?></strong>
<small><?= opsEscape($e['event_date'].' · Admin #'.$e['actor'].' · '.$e['kind']) ?></small></div>
<strong><?= opsBdt(opsMoney($e['signed_amount'])) ?></strong>
<?php if ($e['match_id']): ?><a href="?view=bank&amp;id=<?= (int)$e['match_id'] ?>">Matched #<?= (int)$e['match_id'] ?></a>
<?php else: ?><a href="?view=bank">No linked line</a><?php endif; ?></div>
<?php endforeach; ?></section>
<?php elseif ($kind==='audit'): ?>
<section class="rows"><?php foreach (array_slice($list,0,30) as $e): ?><div class="entry"><div>
<strong><?= opsEscape($e['kind'].' #'.$e['record_id'].' · '.$e['event_name']) ?></strong>
<small><?= opsEscape($e['created_at']) ?> · <?= $e['actor_id']?'Account #'.(int)$e['actor_id']:'Public application' ?></small>
<?= opsEscape($e['detail']) ?></div></div><?php endforeach; ?></section>
<?php else: ?>
<?php if (isset($salaryRows)) require __DIR__.'/../includes/payroll_month.php'; ?>
<?php if ($record): ?>
<article><div class="line"><span class="tag"><?= opsEscape($record['state']) ?></span><strong><?= opsEscape($recordName) ?></strong></div>
<?php if ($parentKind): ?><p><a href="?view=<?= $parentKind ?>&amp;id=<?= (int)$record['parent_id'] ?>"><?= opsEscape($parents[$record['parent_id']]) ?></a></p><?php endif; ?>
<?php opsPrintData($kind,opsData($record)); ?>
<?php if ($kind==='volunteers' && $hr && !$hrMode): ?>
<a href="?view=employees&amp;volunteer=<?= $id ?>#salary-form">Create employee from volunteer</a>
<?php elseif ($kind==='applications'): ?>
<h2>CV evidence assistant</h2><p>Local TF-IDF text matching highlights the closest passage for each requirement. Verify its meaning and read the entire application. Missing keywords do not establish a lack of skill.</p>
<?php foreach (opsEvidence($job['criteria'],opsData($record)['cv']) as [$criterion,$excerpt]): ?>
<p><strong><?= opsEscape($criterion) ?></strong><br><?= opsEscape($excerpt??'No overlapping terms. Review manually.') ?></p>
<?php endforeach; elseif ($kind==='budgets'): ?>
<p>Posted expenses <strong><?= opsBdt($spent) ?></strong> · Remaining <strong><?= opsBdt(opsMoney($data['amount'])-$spent) ?></strong></p>
<?php elseif ($kind==='bank'): ?><p>Ledger movement <?= isset($movement)?opsBdt($movement):'unavailable' ?></p>
<?php elseif ($kind==='pay'): $pay=opsData($record); ?>
<a href="?view=pay&amp;month=<?= opsEscape($pay['period']) ?>">View month</a>
<?php if (isset($pay['ledger'])): ?><p>Posted salary expense #<?= (int)$pay['ledger'] ?></p><?php endif; ?>
<h2>Payslip · Net <?= opsBdt(opsMoney($pay['base'])+opsMoney($pay['extras'])-opsMoney($pay['deductions'])) ?></h2>
<?php elseif ($kind==='service' && $record['state']==='Verified'): ?>
<h2>Volunteer service certificate</h2><p>TMTH confirms the service recorded above. Authorized signature __________________</p>
<?php endif; ?></article>
<?php if ($children): ?><section class="no-print"><h2>Linked records</h2>
<?php foreach ($children as $child): ?><p><a href="?view=<?= opsEscape($child['kind']) ?>&amp;id=<?= (int)$child['id'] ?>"><?= opsEscape($schema[$child['kind']][0].' · '.opsTitle($child).' · '.$child['state']) ?></a></p><?php endforeach; ?></section><?php endif; ?>
<div class="line no-print"><?php foreach ($schema as $childKind=>$s) if (($s[3]??'')===$kind): ?>
<a href="?view=<?= $childKind ?>&amp;parent=<?= $id ?>"><?= $s[0] ?> →</a>
<?php endif; ?></div>
<details class="no-print"><summary>Action history</summary><?php foreach ($history as $e): ?>
<p><?= opsEscape($e['created_at'].' · '.$e['event_name'].' · '.($e['actor_id']?'Admin #'.$e['actor_id']:'Public application')) ?><br><?= opsEscape($e['detail']) ?></p>
<?php endforeach; ?></details>
<?php endif; ?>
<?php if (!($id && in_array($record['state'],['Paid','Hired','Withdrawn','Declined'],true) && in_array($kind,['applications','pay'],true))): ?>
<details id="salary-form" <?= $error || (!$id && (!empty($parentFilter) || isset($volunteer)))?'open':'' ?>><summary><?= $id?'Update record':'Add record' ?></summary>
<p>Fields marked * are required. Avoid medical, identity and bank account numbers.</p>
<?php opsForm($kind,$values,$token,$record,$parents); ?></details>
<?php endif; ?>
<?php if (!$id): ?>
<?php if ($kind==='pay'): ?><h2>Payroll history · All months</h2><?php endif; ?>
<form class="tools"><input type="hidden" name="view" value="<?= $kind ?>">
<?php if ($parentKind): ?><label>Related record<select name="parent"><option value="">All</option>
<?php foreach ($parents as $pid=>$name): ?><option value="<?= $pid ?>" <?= $pid===$parentFilter?'selected':'' ?>><?= opsEscape($name) ?></option><?php endforeach; ?></select></label><?php endif; ?>
<label>Filter by status<select name="status"><option value="">All</option>
<?php foreach ($schema[$kind][1] as $option): ?><option <?= $filter===$option?'selected':'' ?>><?= $option ?></option><?php endforeach; ?></select></label><button>Filter</button></form>
<section class="rows"><?php if (!$list): ?><p class="entry">No matching records.</p><?php endif; ?>
<?php foreach (array_slice($list,0,30) as $item): $d=opsData($item); $due=$d['next']??$d['end']??null; ?>
<div class="entry"><div><a href="?view=<?= $kind ?>&amp;id=<?= (int)$item['id'] ?>"><?= opsEscape(opsTitle($item)) ?></a>
<small><?= opsEscape($parents[$item['parent_id']]??'') ?> · Updated <?= opsEscape($item['updated_at']) ?></small></div>
<div class="line"><?php if ($due): ?><span class="tag <?= $due<=$today?'warn':'' ?>"><?= opsEscape($due) ?></span><?php endif; ?>
<span class="tag"><?= opsEscape($item['state']) ?></span></div></div>
<?php endforeach; ?></section><?php endif; endif; ?>
<?php if (isset($list)): ?><div class="line">
<?php foreach ([-1=>'Previous',1=>'Next'] as $delta=>$label) if ($delta<0?$page>1:count($list)>30): ?>
<a href="?<?= opsEscape(http_build_query(['view'=>$kind,'status'=>$filter??'','parent'=>$parentFilter??0,'page'=>$page+$delta])) ?>"><?= $label ?></a>
<?php endif; ?></div><?php endif; ?>
<?php if ($kind==='annual'||$record): ?><button id="print">Print or save PDF</button><script src="../assets/js/accountability-print.js"></script><?php endif; ?>
<?php endif; ?></main></body></html>

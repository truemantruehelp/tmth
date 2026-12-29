<?php
require_once __DIR__.'/includes/config.php';
require_once __DIR__.'/includes/ops_views.php';
hubHeaders();
header("Content-Security-Policy: default-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
$tabs=['applications'=>'Careers','volunteers'=>'Volunteer','members'=>'Membership'];
$kind=filter_input(INPUT_GET,'type')?:'applications';
if (!isset($tabs[$kind])) { http_response_code(404); exit('Unknown application.'); }
$jobs=$kind==='applications';
$jobId=(int)filter_input(INPUT_GET,'job',FILTER_VALIDATE_INT);
$token=hubToken('join-'.$kind.'-'.$jobId);
$success=$_SESSION['ops_joined'][$kind]??false;
unset($_SESSION['ops_joined'][$kind]);
$error='';
$open=[];
try {
    if ($jobs && hubQuery($pdo,"SELECT u.id FROM users u JOIN tmth_ops_hr h ON h.user_id=u.id WHERE u.status='active' AND u.role='admin' AND COALESCE(u.is_guest,0)=0 LIMIT 1")->fetchColumn()) {
        foreach (hubQuery($pdo,"SELECT id,payload FROM tmth_ops_records WHERE kind='jobs' AND state='Open' ORDER BY id DESC") as $row) {
            $info=opsData($row);
            if ($info['end']>=accountingToday()) $open[$row['id']]=$info;
        }
    }
    if ($jobId && !isset($open[$jobId])) { http_response_code(404); exit('Vacancy unavailable.'); }
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        if ($jobs && !$jobId) throw new InvalidArgumentException('Choose an open job.');
        if (time()-($_SESSION['ops_last'][$kind]??0)<60) throw new InvalidArgumentException('Wait one minute between submissions.');
        opsSave($pdo,$kind,null,['parent'=>$jobId]+$_POST);
        $_SESSION['ops_last'][$kind]=time();
        $_SESSION['ops_joined'][$kind]=true;
        unset($_SESSION['hub_token']['join-'.$kind.'-'.$jobId]);
        redirect('join.php?type='.$kind);
    }
} catch (InvalidArgumentException $e) {
    $error=$e->getMessage();
    if (strpos($error,'Duplicate')===0) $error='Unable to submit. Check whether you already applied.';
} catch (Throwable $e) {
    http_response_code(503); exit('Applications are temporarily unavailable.');
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Join TMTH · <?= $tabs[$kind] ?></title><link rel="stylesheet" href="assets/css/accountability.css"><link rel="stylesheet" href="assets/css/operations.css"></head>
<body><main><div class="brand"><a href="index.php"><img src="assets/images/tmth-mark.png" width="42" alt="">TrueManTrueHelp</a><a href="index.php">Home</a></div>
<header><small>Bangladesh · Join TMTH</small><h1><?= $tabs[$kind] ?></h1><p><?= $jobs?'Explore open positions and apply directly to our team.':'Tell us how you would like to contribute to community projects.' ?></p></header>
<nav><?php foreach ($tabs as $k=>$name): ?><a href="?type=<?= $k ?>" <?= $kind===$k?'aria-current="page"':'' ?>><?= $name ?></a><?php endforeach; ?></nav>
<?php if ($success): ?><div class="notice" role="status">Application received. TMTH can contact you using the information you provided.</div><?php endif; ?>
<?php if ($error): ?><div class="notice" role="alert">Check your application — <?= opsEscape($error) ?></div><?php endif; ?>
<?php if ($jobs && !$jobId): ?>
<?php if (!$open): ?><section>No vacancies are open today. You can still volunteer or apply for membership.</section><?php endif; ?>
<?php foreach ($open as $id=>$job): ?>
<article><span class="tag">Apply by <?= opsEscape($job['end']) ?></span><h2><?= opsEscape($job['title']) ?></h2>
<p><?= opsEscape($job['team'].' · '.$job['location'].' · '.$job['contract']) ?></p>
<p><?= opsEscape($job['salary']) ?></p><a href="?job=<?= (int)$id ?>">View role and apply →</a></article>
<?php endforeach; else: ?>
<?php if ($jobs): ?><article><h2><?= opsEscape($open[$jobId]['title']) ?></h2><?php opsPrintData('jobs',$open[$jobId]); ?></article><?php endif; ?>
<section><h2>Application</h2><p><?= $jobs?'Designated HR administrators review your application. Local text analysis highlights CV passages related to job requirements. People decide who advances.':'TMTH administrators review these applications.' ?> Avoid identity numbers, photos, medical details and banking data. Fields marked * are required.</p>
<?php opsForm($kind,['parent'=>$jobId]+array_filter($_POST,'is_string'),$token,[],[],true); ?></section>
<?php endif; ?></main></body></html>

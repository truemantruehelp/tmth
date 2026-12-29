<?php
require_once __DIR__.'/includes/config.php';
require_once __DIR__.'/includes/ops_views.php';
hubHeaders();
$role=tmthActiveRole($pdo);
if (!in_array($role,['chairman','board','volunteer'],true)) { http_response_code(403); exit('Choose an authorized workspace.'); }
$label=tmthRoleLabels()[$role];
$metrics=[];$assignment='';$error='';
try {
    if ($role==='volunteer') {
        $assignment=(string)tmthRoleQuery($pdo,"SELECT assignment FROM tmth_role_overrides WHERE user_id=? AND role_key='volunteer' AND enabled=1",[(int)$_SESSION['user_id']])->fetchColumn();
    } else {
        $metrics=opsAnnual($pdo,substr(accountingToday(),0,4));
        // Board oversight is aggregate-only; no individual HR/medical/donor records.
        unset($metrics['Employee starts']);
    }
} catch (Throwable $e) { $error='Some dashboard information is temporarily unavailable.'; }
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= programEscape($label) ?> · TMTH</title><link rel="stylesheet" href="assets/css/accountability.css"><link rel="stylesheet" href="assets/css/operations.css"><link rel="stylesheet" href="assets/css/roles.css"></head>
<body><main><div class="brand"><a href="roles.php">Switch role</a><a href="logout.php">Sign out</a></div><header><h1><?= programEscape($label) ?> dashboard</h1><p>Welcome, <?= programEscape((string)$_SESSION['user_name']) ?></p></header>
<?php if ($error): ?><p class="notice" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
<?php if ($role==='volunteer'): ?><section><h2>Your assignment</h2><p><?= nl2br(programEscape($assignment?:'No assignment has been recorded. Contact your coordinator.')) ?></p></section>
<nav><a href="campaigns.php">Projects</a><a href="join.php">Volunteer opportunities</a><a href="accountability.php">Impact reports</a></nav>
<?php else: ?><section><h2><?= substr(accountingToday(),0,4) ?> · <?= $role==='chairman'?'Executive overview':'Governance oversight' ?></h2>
<div class="grid"><?php foreach ($metrics as $name=>$value): ?><div class="metric"><?= programEscape((string)$name) ?><b><?= programEscape((string)$value) ?></b></div><?php endforeach; ?></div>
<p>Read-only aggregate reporting. Financial figures include posted movements and reversals; this role does not confer transaction approval or access to individual records.</p></section>
<nav><a href="accountability.php">Published reports</a><a href="campaigns.php">Projects</a></nav><?php endif; ?>
</main></body></html>

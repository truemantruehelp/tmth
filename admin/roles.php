<?php
require_once __DIR__.'/../includes/config.php';
require_once __DIR__.'/../includes/accountability.php';
hubHeaders();
if (!isAdmin()) { http_response_code(403); exit('Administrator access required.'); }
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
$error='';$notice='';$user=null;$roles=[];$audit=[];$assignment='';
try {
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        if (!is_string($_POST['token']??null) || !hash_equals(tmthRoleToken(),$_POST['token'])) { http_response_code(403); exit('Refresh the page and try again.'); }
        $action=(string)filter_input(INPUT_POST,'action');
        if (!in_array($action,['grant','revoke'],true) || !$id) throw new InvalidArgumentException('Choose an account and action.');
        tmthRoleManage($pdo,$id,(string)filter_input(INPUT_POST,'role'),$action==='grant',trim((string)filter_input(INPUT_POST,'assignment')));
        $_SESSION['role_manage_notice']='Role change saved.';
        header('Location: roles.php?id='.$id,true,303);exit;
    }
    if ($id) {
        $user=tmthRoleQuery($pdo,'SELECT id,name,email,status,is_guest FROM users WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC);
        if (!$user) throw new InvalidArgumentException('Account not found.');
        $roles=tmthAssignedRoles($pdo,$id);
        $assignment=(string)tmthRoleQuery($pdo,"SELECT assignment FROM tmth_role_overrides WHERE user_id=? AND role_key='volunteer' AND enabled=1",[$id])->fetchColumn();
    }
    $audit=tmthRoleQuery($pdo,'SELECT * FROM tmth_role_audit ORDER BY id DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC);
    $notice=$_SESSION['role_manage_notice']??'';
    unset($_SESSION['role_manage_notice']);
} catch (InvalidArgumentException $e) { http_response_code(422);$error=$e->getMessage(); }
catch (Throwable $e) { http_response_code(503);$error='Role administration unavailable. Check database migrations.'; error_log('TMTH role admin failure'); }
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Role administration · TMTH</title><link rel="stylesheet" href="../assets/css/accountability.css"><link rel="stylesheet" href="../assets/css/operations.css"><link rel="stylesheet" href="../assets/css/roles.css"></head><body><main>
<div class="brand"><a href="users.php">Users</a><a href="../roles.php">Switch role</a><a href="index.php">Admin dashboard</a></div>
<header><h1>Role administration</h1><p>Assign or revoke individual roles without replacing the account or its other permissions.</p></header>
<?php if ($error): ?><p class="notice" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
<?php if ($notice): ?><p class="notice" role="status"><?= programEscape($notice) ?></p><?php endif; ?>
<form method="get" class="tools"><label>Account ID<input type="number" name="id" min="1" value="<?= $id?:'' ?>" required></label><button>Find account</button><a href="users.php">Find users</a></form>
<?php if ($user): ?><section><h2><?= programEscape($user['name']) ?> · #<?= $id ?></h2><p><?= programEscape((string)$user['email']) ?> · <?= programEscape($user['status']) ?></p>
<p>Available roles: <?= programEscape(implode(', ',array_map(fn($r)=>tmthRoleLabels()[$r],$roles))?:'None') ?></p>
<form method="post" action="?id=<?= $id ?>"><input type="hidden" name="token" value="<?= programEscape(tmthRoleToken()) ?>"><label>Role<select name="role" required><?php foreach (tmthRoleLabels() as $key=>$label): ?><option value="<?= $key ?>"><?= programEscape($label) ?><?= in_array($key,$roles,true)?' (assigned)':'' ?></option><?php endforeach; ?></select></label>
<label>Volunteer assignment (only used when granting Volunteer)<textarea name="assignment" maxlength="500"><?= programEscape($assignment) ?></textarea></label>
<div class="line"><button name="action" value="grant">Grant / update</button><button name="action" value="revoke">Revoke</button></div></form>
<p>Employee role requires a verified HR record. Newly promoted administrators must sign in again for MFA protection. Legacy Doctor/Trainer accounts cannot also be administrators.</p></section><?php endif; ?>
<section><h2>Recent activity</h2><div class="role-table-wrap"><table class="role-table"><thead><tr><th>Date/time (database)</th><th>Actor ID</th><th>Active role</th><th>Event</th><th>Target ID</th><th>Detail</th></tr></thead><tbody>
<?php foreach ($audit as $r): ?><tr><?php foreach (['created_at','actor_id','active_role','event_name','target_id','detail'] as $k): ?><td><?= programEscape((string)$r[$k]) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div></section></main></body></html>

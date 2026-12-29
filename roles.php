<?php
require_once __DIR__.'/includes/config.php';
require_once __DIR__.'/includes/accountability.php';
hubHeaders();
if (!isLoggedIn() || empty($_SESSION['password_authenticated']) || isGuestUser()) redirect('login.php');
$error='';
$roles=tmthSessionRoles($pdo);
$active=tmthActiveRole($pdo);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        tmthRoleSwitch($pdo,(string)filter_input(INPUT_POST,'role'),(string)filter_input(INPUT_POST,'token'));
        header('Location: '.tmthRoleDestination(tmthActiveRole($pdo)),true,303);
        exit;
    } catch (InvalidArgumentException $e) { http_response_code(403); $error=$e->getMessage(); }
    catch (Throwable $e) { http_response_code(503); $error='Role switching is temporarily unavailable. Contact your administrator.'; }
}
$labels=tmthRoleLabels();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Switch role · TMTH</title><link rel="stylesheet" href="assets/css/accountability.css"><link rel="stylesheet" href="assets/css/operations.css"><link rel="stylesheet" href="assets/css/roles.css"></head>
<body><main><div class="brand"><a href="index.php"><img src="assets/images/tmth-mark.png" width="40" alt=""> True Man True Help</a><a href="logout.php">Sign out</a></div>
<header><h1>Choose your workspace</h1><p>Signed in as <?= programEscape((string)$_SESSION['user_name']) ?>. Only assigned roles are shown.</p></header>
<?php if ($error): ?><p class="notice" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
<?php if (!$roles): ?><section><p>No roles are available. Contact an administrator. If recently promoted, sign out and sign in again.</p></section><?php endif; ?>
<div class="role-grid"><?php foreach ($roles as $role): ?>
<section class="role-card"><h2><?= programEscape($labels[$role]) ?></h2>
<?php if ($active===$role): ?><p>Current workspace</p><a class="role-action" href="<?= programEscape(tmthRoleDestination($role)) ?>">Continue</a>
<?php else: ?><form method="post"><input type="hidden" name="token" value="<?= programEscape(tmthRoleToken()) ?>"><input type="hidden" name="role" value="<?= programEscape($role) ?>"><button>Switch to <?= programEscape($labels[$role]) ?></button></form><?php endif; ?>
</section><?php endforeach; ?></div></main></body></html>

<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';

requireProgramAccess($pdo, true);
header('Cache-Control: no-store, private');
$_SESSION['tmth_manage_users_token'] ??= bin2hex(random_bytes(32));

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (isset($_GET['id']) && !$id) {
    http_response_code(404);
    exit('User not found.');
}
$values = ['name' => '', 'email' => '', 'phone' => '', 'status' => 'active'];
$isSelf = $id === (int) $_SESSION['user_id'];
$error = '';

try {
    if ($id) {
        $query = $pdo->prepare('SELECT name,email,phone,address,status,role,is_guest,password FROM users WHERE id=?');
        $query->execute([$id]);
        $target = $query->fetch(PDO::FETCH_ASSOC);
        if (!$target) {
            http_response_code(404);
            exit('User not found.');
        }
        $values = array_intersect_key($target, $values);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['tmth_manage_users_token'], (string) filter_input(INPUT_POST, 'token'))) {
            http_response_code(403);
            exit('Refresh the form and try again.');
        }
        foreach (array_keys($values) as $field) {
            $values[$field] = trim((string) filter_input(INPUT_POST, $field));
        }
        if ($isSelf) {
            $values['status'] = 'active';
        }
        $password = (string) filter_input(INPUT_POST, 'password');
        $status = $values['status'];
        $guest = !empty($target['is_guest']);

        if (!preg_match('/\A[^\p{C}]{1,100}\z/u', $values['name']) ||
            strlen($values['email']) > 100 ||
            (!$id && $values['email'] === '') ||
            ($values['email'] !== '' && !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) ||
            ($values['phone'] !== '' && !preg_match('/\A\+?[0-9]{7,19}\z/', $values['phone'])) ||
            !in_array($status, ['active', 'inactive'], true)) {
            throw new InvalidArgumentException('Check the name, email, phone and status.');
        }
        if ((!$id || $password !== '') &&
            (strlen($password) < 12 || strlen($password) > 72 || strpos($password, "\0") !== false)) {
            throw new InvalidArgumentException('Use a password between 12 and 72 bytes.');
        }
        if (($target['role']??'user')==='admin' && ($guest || $values['email']==='' ||
            ($password==='' && password_verify('123456',$target['password']??'')))) {
            throw new InvalidArgumentException('Administrators need a registered account with an email and personal password.');
        }
        $email = $values['email'] === '' ? null : $values['email'];
        $phone = $values['phone'] === '' ? null : $values['phone'];
        $hash = $password === '' ? null : password_hash($password, PASSWORD_DEFAULT);

        $pdo->beginTransaction();
        tmthLockAdmins($pdo);
        if ($id) {
            $target=tmthRoleQuery($pdo,'SELECT role,status FROM users WHERE id=? FOR UPDATE',[$id])->fetch(PDO::FETCH_ASSOC);
            if (!$target) throw new InvalidArgumentException('User not found.');
            $save = $pdo->prepare('UPDATE users SET name = ?, email = ?, phone = ?, status = ?,
                                          password = COALESCE(?, password) WHERE id = ?');
            $save->execute([$values['name'], $email, $phone, $status, $hash, $id]);
        } else {
            $save = $pdo->prepare('INSERT INTO users (name, email, phone, role, status, password, is_guest)
                                   VALUES (?, ?, ?, ?, ?, ?, 0)');
            $save->execute([$values['name'], $email, $phone, 'user', $status, $hash]);
            $id = (int) $pdo->lastInsertId();
        }
        tmthRoleAudit($pdo,(int)$_SESSION['user_id'],'admin',isset($target)?'account_updated':'account_created',$id,$status);
        if (isset($target) && $target['status']!==$status) {
            // A reactivated admin must authenticate again.
            if ($target['role']==='admin') tmthRoleOverride($pdo,$id,'admin',true,bin2hex(random_bytes(24)),(int)$_SESSION['user_id']);
        }
        $pdo->commit();
        if ($isSelf) {
            $_SESSION['user_name'] = $values['name'];
            $_SESSION['user_email'] = $email;
        }
        $_SESSION['tmth_manage_users_message'] = 'User account saved.';
        header('Location: roles.php?id='.$id, true, 303);
        exit;
    }
} catch (InvalidArgumentException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(422);
    $error = $exception->getMessage();
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $duplicate = (int) ($exception->errorInfo[1] ?? 0) === 1062;
    http_response_code($duplicate ? 409 : 503);
    $error = $duplicate ? 'That email address or phone number is already in use.' : 'User management is temporarily unavailable.';
    if (!$duplicate) error_log('TMTH user management database operation failed');
}

$page_title = $id ? 'Edit user' : 'Create user';
require __DIR__ . '/header.php';
?>
<div class="card shadow-sm">
    <div class="card-body">
        <h1 class="h4"><?= programEscape($page_title) ?></h1>
        <?php if (!empty($target['address'])): ?>
            <p><strong>Address:</strong> <?= programEscape($target['address']) ?></p>
        <?php endif; ?>
        <?php if ($error !== ''): ?><p class="alert alert-danger" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
        <form method="post" class="row g-3" autocomplete="off">
            <input type="hidden" name="token" value="<?= programEscape($_SESSION['tmth_manage_users_token']) ?>">
            <div class="col-md-6">
                <label class="form-label" for="name">Full name</label>
                <input class="form-control" id="name" name="name" maxlength="100" required value="<?= programEscape($values['name']) ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="email">Email</label>
                <input class="form-control" id="email" type="email" name="email" maxlength="100" <?= $id ? '' : 'required' ?> value="<?= programEscape($values['email'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="phone">Phone</label>
                <input class="form-control" id="phone" type="tel" name="phone" maxlength="20" value="<?= programEscape($values['phone'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="password"><?= $id ? 'New password (leave blank to keep current password)' : 'Password (at least 12 characters)' ?></label>
                <input class="form-control" id="password" type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" <?= $id ? '' : 'required' ?>>
            </div>
            <div class="col-md-6"><p>Roles are managed separately after saving the account. Existing assignments remain unchanged.</p><?php if ($id): ?><a href="roles.php?id=<?= (int)$id ?>">Manage assigned roles</a><?php endif; ?></div>
            <div class="col-md-6">
                <label class="form-label" for="status">Status</label>
                <select class="form-select" id="status" name="status" <?= $isSelf ? 'disabled' : 'required' ?>>
                    <option value="active" <?= $values['status'] === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="inactive" <?= $values['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                </select>
            </div>
            <div class="col-12">
                <button class="btn btn-primary" type="submit">Save account</button>
                <a class="btn btn-outline-secondary" href="users.php">Back to users</a>
            </div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>

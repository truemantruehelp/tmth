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
$roles = ['user' => 'User', 'admin' => 'Administrator', 'gp' => 'Doctor', 'training' => 'Trainer', 'applicant_stories' => 'Applicant story staff'];
$values = ['name' => '', 'email' => '', 'phone' => '', 'role' => 'user', 'status' => 'active'];
$isSelf = $id === (int) $_SESSION['user_id'];
$error = '';

try {
    if ($id) {
        $query = $pdo->prepare('SELECT u.name, u.email, u.phone, u.address, u.status, u.role, u.is_guest,
                                       s.program, (applicant_staff.user_id IS NOT NULL) AS applicant_story_staff, u.password
                                FROM users u
                                LEFT JOIN tmth_program_staff s ON s.user_id = u.id
                                LEFT JOIN tmth_applicant_story_staff applicant_staff ON applicant_staff.user_id = u.id
                                WHERE u.id = ?');
        $query->execute([$id]);
        $target = $query->fetch(PDO::FETCH_ASSOC);
        if (!$target) {
            http_response_code(404);
            exit('User not found.');
        }
        $values = array_intersect_key($target, $values);
        $values['role'] = $target['role'] === 'admin' ? 'admin' : (!empty($target['applicant_story_staff']) ? 'applicant_stories' : ($target['program'] ?? 'user'));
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
            $values['role'] = 'admin';
            $values['status'] = 'active';
        }
        $password = (string) filter_input(INPUT_POST, 'password');
        $role = $values['role'];
        $status = $values['status'];
        $guest = !empty($target['is_guest']);

        if (!preg_match('/\A[^\p{C}]{1,100}\z/u', $values['name']) ||
            strlen($values['email']) > 100 ||
            (!$id && $values['email'] === '') ||
            ($values['email'] !== '' && !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) ||
            ($values['phone'] !== '' && !preg_match('/\A\+?[0-9]{7,19}\z/', $values['phone'])) ||
            !isset($roles[$role]) || !in_array($status, ['active', 'inactive'], true)) {
            throw new InvalidArgumentException('Check the name, email, phone, role and status.');
        }
        if ((!$id || $password !== '') &&
            (strlen($password) < 12 || strlen($password) > 72 || strpos($password, "\0") !== false)) {
            throw new InvalidArgumentException('Use a password between 12 and 72 bytes.');
        }
        if ($role !== 'user' && ($guest || $values['email'] === '' ||
            ($password === '' && password_verify('123456', $target['password'] ?? '')))) {
            throw new InvalidArgumentException('Staff need a registered account with an email address and their own password.');
        }

        $accountRole = $role === 'admin' ? 'admin' : 'user';
        $email = $values['email'] === '' ? null : $values['email'];
        $phone = $values['phone'] === '' ? null : $values['phone'];
        $hash = $password === '' ? null : password_hash($password, PASSWORD_DEFAULT);

        $pdo->beginTransaction();
        if ($id) {
            $save = $pdo->prepare('UPDATE users SET name = ?, email = ?, phone = ?, role = ?, status = ?,
                                          password = COALESCE(?, password) WHERE id = ?');
            $save->execute([$values['name'], $email, $phone, $accountRole, $status, $hash, $id]);
        } else {
            $save = $pdo->prepare('INSERT INTO users (name, email, phone, role, status, password, is_guest)
                                   VALUES (?, ?, ?, ?, ?, ?, 0)');
            $save->execute([$values['name'], $email, $phone, $accountRole, $status, $hash]);
            $id = (int) $pdo->lastInsertId();
        }
        if (in_array($role, ['gp', 'training'], true)) {
            $assignment = $pdo->prepare('INSERT INTO tmth_program_staff (user_id, program) VALUES (?, ?)
                                         ON DUPLICATE KEY UPDATE program = ?');
            $assignment->execute([$id, $role, $role]);
        } else {
            $assignment = $pdo->prepare('DELETE FROM tmth_program_staff WHERE user_id = ?');
            $assignment->execute([$id]);
        }

        if ($role === 'applicant_stories') {
            $storyAssignment = $pdo->prepare('INSERT INTO tmth_applicant_story_staff (user_id, granted_by)
                VALUES (?, ?) ON DUPLICATE KEY UPDATE granted_by = VALUES(granted_by)');
            $storyAssignment->execute([$id, (int) $_SESSION['user_id']]);
        } else {
            $storyAssignment = $pdo->prepare('DELETE FROM tmth_applicant_story_staff WHERE user_id = ?');
            $storyAssignment->execute([$id]);
        }
        $pdo->commit();
        if ($isSelf) {
            $_SESSION['user_name'] = $values['name'];
            $_SESSION['user_email'] = $email;
        }
        $_SESSION['tmth_manage_users_message'] = 'User account saved.';
        header('Location: users.php', true, 303);
        exit;
    }
} catch (InvalidArgumentException $exception) {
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
            <div class="col-md-6">
                <label class="form-label" for="role">Role</label>
                <select class="form-select" id="role" name="role" <?= $isSelf ? 'disabled' : 'required' ?>>
                    <?php foreach ($roles as $value => $label): ?>
                        <option value="<?= programEscape($value) ?>" <?= $values['role'] === $value ? 'selected' : '' ?>><?= programEscape($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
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

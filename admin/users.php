<?php
// admin/users.php
require_once '../includes/config.php';
require_once '../includes/program_access.php';
requireProgramAccess($pdo, true);

$_SESSION['tmth_manage_users_token'] ??= bin2hex(random_bytes(32));
$success = $_SESSION['tmth_manage_users_message'] ?? null;
unset($_SESSION['tmth_manage_users_message']);

$page_title = "Manage Users";


// Remove an unused account or deactivate an account with records to retain.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user'])) {
    if (!hash_equals($_SESSION['tmth_manage_users_token'], (string) filter_input(INPUT_POST, 'token'))) {
        http_response_code(403);
        exit('Refresh the page and try again.');
    }
    $user_id = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$user_id) {
        http_response_code(422);
        exit('Select a valid account.');
    }

    if ($user_id === (int) $_SESSION['user_id']) {
        $error = 'You cannot remove your own account.';
    } else {
        try {
            $pdo->beginTransaction();
            tmthLockAdmins($pdo);
            $lock = $pdo->prepare('SELECT id,role FROM users WHERE id = ? FOR UPDATE');
            $lock->execute([$user_id]);
            $locked=$lock->fetch(PDO::FETCH_ASSOC);
            if (!$locked) {
                $pdo->rollBack();
                $error = 'User not found.';
            } else {
                $retain = $locked['role']==='admin';
                if ($retain) tmthRoleOverride($pdo,$user_id,'admin',true,bin2hex(random_bytes(24)),(int)$_SESSION['user_id']);
                $relatedRecords = [
                    'donations' => 'donor_id',
                    'tmth_program_staff' => 'user_id',
                    'tmth_role_overrides' => 'user_id',
                    'tmth_accountants' => 'user_id',
                    'tmth_ops_hr' => 'user_id',
                    'tmth_ops_records' => 'staff_user',
                    'tmth_gp_doctor_profiles' => 'user_id',
                    'tmth_gp_encounters' => 'doctor_id',
                    'tmth_training_reviews' => 'reviewer_id',
                    'tmth_gp_service_certificates' => 'doctor_id',
                ];
                foreach ($relatedRecords as $table => $column) {
                    try {
                        $records = $pdo->prepare("SELECT 1 FROM $table WHERE $column = ? LIMIT 1");
                        $records->execute([$user_id]);
                        if ($records->fetchColumn()) {
                            $retain = true;
                            break;
                        }
                    } catch (PDOException $exception) {
                        // Programme tables may be absent on an older installation.
                        if ($table === 'donations' || $exception->getCode() !== '42S02') {
                            throw $exception;
                        }
                    }
                }

                if (!$retain) {
                    try {
                        $delete = $pdo->prepare('DELETE FROM users WHERE id = ?');
                        $delete->execute([$user_id]);
                    } catch (PDOException $exception) {
                        // Other modules can add foreign keys that restrict deletion.
                        if (!in_array((int) ($exception->errorInfo[1] ?? 0), [1217, 1451], true)) {
                            throw $exception;
                        }
                        $retain = true;
                    }
                }

                if ($retain) {
                    $deactivate = $pdo->prepare("UPDATE users SET status = 'inactive' WHERE id = ?");
                    $deactivate->execute([$user_id]);
                    try {
                        $close = $pdo->prepare("UPDATE tmth_gp_enrollments
                            SET status = 'declined', reviewed_at = CURRENT_TIMESTAMP
                            WHERE user_id = ? AND status = 'pending'");
                        $close->execute([$user_id]);
                    } catch (PDOException $exception) {
                        if ($exception->getCode() !== '42S02') {
                            throw $exception;
                        }
                    }
                }

                tmthRoleAudit($pdo,(int)$_SESSION['user_id'],'admin',$retain?'account_deactivated':'account_deleted',$user_id);
                $pdo->commit();
                error_log('TMTH admin user removal: account=' . $user_id . ' action=' . ($retain ? 'deactivated' : 'deleted'));
                $_SESSION['tmth_manage_users_message'] = $retain
                    ? 'Account deactivated. Linked records have been preserved.'
                    : 'User deleted successfully.';
                header('Location: users.php', true, 303);
                exit;
            }
        } catch (InvalidArgumentException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error=$exception->getMessage();
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('TMTH admin user removal failed: account=' . $user_id . ' SQLSTATE=' . $exception->getCode()
                . ' driver=' . (int) ($exception->errorInfo[1] ?? 0));
            $error = 'The account could not be removed. The database error was logged.';
        }
    }
}

// Get users with filters
$role_filter = $_GET['role'] ?? '';
$status_filter = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';

$where_conditions = [];
$params = [];

if ($role_filter) {
    $where_conditions[] = "role = ?";
    $params[] = $role_filter;
}

if ($status_filter) {
    $where_conditions[] = "status = ?";
    $params[] = $status_filter;
}

if ($search) {
    $where_conditions[] = "(name LIKE ? OR email LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$where_sql = $where_conditions ? "WHERE " . implode(" AND ", $where_conditions) : "";

try {
    $stmt = $pdo->prepare("
        SELECT u.id, u.name, u.email, u.phone, u.role, u.status, u.created_at,
               CASE WHEN applicant_staff.user_id IS NOT NULL THEN 'applicant_stories' ELSE s.program END AS program,
               (SELECT COUNT(*) FROM donations WHERE donor_id = u.id) as donation_count,
               (SELECT SUM(amount) FROM donations WHERE donor_id = u.id AND status = 'completed') as total_donated
        FROM users u
        LEFT JOIN tmth_program_staff s ON s.user_id = u.id
        LEFT JOIN tmth_applicant_story_staff applicant_staff ON applicant_staff.user_id = u.id
        $where_sql
        ORDER BY u.created_at DESC
    ");
    $stmt->execute($params);
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $users = [];
    error_log("Users query error: " . $e->getMessage());
}

// Get stats
$total_users = $pdo->query("SELECT COUNT(*) as count FROM users")->fetch(PDO::FETCH_ASSOC)['count'];
$total_admins = $pdo->query("SELECT COUNT(*) as count FROM users WHERE role = 'admin'")->fetch(PDO::FETCH_ASSOC)['count'];
$active_users = $pdo->query("SELECT COUNT(*) as count FROM users WHERE status = 'active'")->fetch(PDO::FETCH_ASSOC)['count'];
$regular_users = $total_users - $total_admins;
include __DIR__ . "/header.php";
?>

<p><a class="btn btn-primary" href="edit_user.php">Create user</a></p>

<!-- Stats Cards with Gradient Backgrounds -->
<div class="row mb-4">
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card stats-card revenue-card shadow-lg border-0">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-white text-uppercase mb-1">
                            Total Users</div>
                        <div class="h2 mb-0 font-weight-bold text-white"><?php echo $total_users; ?></div>
                        <div class="mt-2 text-white-50 small">
                            <i class="fas fa-users me-1"></i>
                            <span><?php echo $active_users; ?> active</span>
                        </div>
                    </div>
                    <div class="col-auto">
                        <div class="icon-circle bg-white-20">
                            <i class="fas fa-users text-white"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card stats-card donations-card shadow-lg border-0">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-white text-uppercase mb-1">
                            Active Users</div>
                        <div class="h2 mb-0 font-weight-bold text-white"><?php echo $active_users; ?></div>
                        <div class="mt-2 text-white-50 small">
                            <i class="fas fa-user-check me-1"></i>
                            <span><?php echo number_format(($active_users/max(1, $total_users))*100, 1); ?>% active rate</span>
                        </div>
                    </div>
                    <div class="col-auto">
                        <div class="icon-circle bg-white-20">
                            <i class="fas fa-user-check text-white"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card stats-card campaigns-card shadow-lg border-0">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-white text-uppercase mb-1">
                            Administrators</div>
                        <div class="h2 mb-0 font-weight-bold text-white"><?php echo $total_admins; ?></div>
                        <div class="mt-2 text-white-50 small">
                            <i class="fas fa-user-shield me-1"></i>
                            <span>System administrators</span>
                        </div>
                    </div>
                    <div class="col-auto">
                        <div class="icon-circle bg-white-20">
                            <i class="fas fa-user-shield text-white"></i>
                        </div>
                    </div>
                </div>
            </div>
</div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card stats-card users-card shadow-lg border-0">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-white text-uppercase mb-1">
                            Regular Users</div>
                        <div class="h2 mb-0 font-weight-bold text-white"><?php echo $regular_users; ?></div>
                        <div class="mt-2 text-white-50 small">
                            <i class="fas fa-user me-1"></i>
                            <span>Registered donors</span>
                        </div>
                    </div>
                    <div class="col-auto">
                        <div class="icon-circle bg-white-20">
                            <i class="fas fa-user text-white"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Alerts -->
<?php if(isset($success)): ?>
    <div class="alert alert-success alert-dismissible fade show shadow-sm border-0" role="alert">
        <div class="d-flex align-items-center">
            <i class="fas fa-check-circle me-2"></i>
            <div><?php echo $success; ?></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if(isset($error)): ?>
    <div class="alert alert-danger alert-dismissible fade show shadow-sm border-0" role="alert">
        <div class="d-flex align-items-center">
            <i class="fas fa-exclamation-circle me-2"></i>
            <div><?php echo $error; ?></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Filters -->
<div class="card shadow border-0 mb-4">
    <div class="card-header bg-gradient-info text-white py-3 border-0">
        <h6 class="m-0 font-weight-bold"><i class="fas fa-filter me-2"></i>Filters</h6>
    </div>
    <div class="card-body">
        <form method="GET" class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Account type</label>
                <select name="role" class="form-select">
                    <option value="">All account types</option>
                    <option value="admin" <?php echo $role_filter == 'admin' ? 'selected' : ''; ?>>Administrator</option>
                    <option value="user" <?php echo $role_filter == 'user' ? 'selected' : ''; ?>>User</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="">All Status</option>
                    <option value="active" <?php echo $status_filter == 'active' ? 'selected' : ''; ?>>Active</option>
                    <option value="inactive" <?php echo $status_filter == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Search</label>
                <input type="text" name="search" class="form-control" placeholder="Search by name or email" value="<?php echo htmlspecialchars($search); ?>">
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-primary me-2"><i class="fas fa-search me-1"></i> Apply Filters</button>
                <a href="users.php" class="btn btn-secondary"><i class="fas fa-times me-1"></i> Clear</a>
            </div>
        </form>
    </div>
</div>

<!-- Users Table -->
<div class="card shadow border-0">
    <div class="card-header bg-gradient-primary text-white py-3 d-flex justify-content-between align-items-center border-0">
        <h6 class="m-0 font-weight-bold"><i class="fas fa-users me-2"></i>All Users</h6>
        <span class="badge bg-white text-primary"><?php echo count($users); ?> users</span>
    </div>
    <div class="card-body">
        <?php if(empty($users)): ?>
            <div class="text-center py-5">
                <i class="fas fa-users fa-4x text-muted mb-3"></i>
                <h5 class="text-muted">No Users Found</h5>
                <p class="text-muted">No users match your current filters.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover" id="usersTable">
                    <thead class="thead-light">
                        <tr>
                            <th>User</th>
                            <th>Contact</th>
                            <th>Account type</th>
                            <th>Status</th>
                            <th>Donations</th>
                            <th>Total Donated</th>
                            <th>Joined</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($users as $user): ?>
                        <tr class="hover-effect">
                            <td>
                                <div class="d-flex align-items-center">
                                    <img src="https://ui-avatars.com/api/?name=<?php echo urlencode($user['name']); ?>&background=4361ee&color=fff" 
                                         class="rounded-circle me-3" width="45" height="45">
                                    <div>
                                        <strong class="text-dark"><?php echo htmlspecialchars($user['name']); ?></strong>
                                        <br>
                                        <small class="text-muted">ID: <?php echo $user['id']; ?></small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="text-dark"><?php echo htmlspecialchars($user['email'] ?? ''); ?></div>
                                <?php if($user['phone']): ?>
                                    <small class="text-muted"><?php echo htmlspecialchars($user['phone']); ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge bg-primary rounded-pill"><?= $user['role']==='admin'?'Administrator':'Regular account' ?></span>
                                <a href="roles.php?id=<?= (int)$user['id'] ?>">Assigned roles</a>
                            </td>
                            <td>
                                <span class="badge bg-<?php echo $user['status'] == 'active' ? 'success' : 'secondary'; ?> rounded-pill">
                                    <?php echo ucfirst($user['status']); ?>
                                </span>
                            </td>
                            <td class="text-center">
                                <span class="fw-bold text-dark"><?php echo $user['donation_count']; ?></span>
                            </td>
                            <td class="text-success fw-bold">
                                ৳<?php echo number_format($user['total_donated'] ?? 0, 0); ?>
                            </td>
                            <td>
                                <small class="text-muted"><?php echo date('M j, Y', strtotime($user['created_at'])); ?></small>
                            </td>
                            <td>
                                <div class="btn-group btn-group-sm">
                                    <a class="btn btn-outline-primary" href="roles.php?id=<?= (int) $user['id'] ?>">Roles</a><a class="btn btn-outline-warning" href="edit_user.php?id=<?= (int) $user['id'] ?>">Edit</a>
                                    <?php if ((int) $user['id'] !== (int) $_SESSION['user_id']): ?>
                                        <button type="button" class="btn btn-outline-danger"
                                                data-delete-id="<?= (int) $user['id'] ?>"
                                                data-delete-name="<?= programEscape($user['name']) ?>"
                                                data-delete-email="<?= programEscape($user['email'] ?? '') ?>"
                                                data-delete-donations="<?= (int) $user['donation_count'] ?>">Remove</button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteUserModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-gradient-danger text-white">
                <h5 class="modal-title"><i class="fas fa-exclamation-triangle me-2"></i>Remove user</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Remove this account?</p>
                <div class="alert alert-warning">
                    An unused account is permanently deleted. An account with linked records is deactivated to preserve its history.
                </div>
                <div class="card border-warning mb-3">
                    <div class="card-body">
                        <p><strong>User Name:</strong> <span id="deleteUserName"></span></p>
                        <p><strong>Email:</strong> <span id="deleteUserEmail"></span></p>
                        <p><strong>Donations Made:</strong> <span id="deleteUserDonations"></span></p>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="POST" id="deleteUserForm">
                    <input type="hidden" name="delete_user" value="1">
                    <input type="hidden" name="token" value="<?= programEscape($_SESSION['tmth_manage_users_token']) ?>">
                    <input type="hidden" name="user_id" id="deleteUserId">
                    <button type="submit" class="btn btn-danger">Remove user</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.querySelectorAll('[data-delete-id]').forEach(button => {
    button.addEventListener('click', () => {
        const account = button.dataset;
        document.getElementById('deleteUserId').value = account.deleteId;
        document.getElementById('deleteUserName').textContent = account.deleteName;
        document.getElementById('deleteUserEmail').textContent = account.deleteEmail;
        document.getElementById('deleteUserDonations').textContent = account.deleteDonations;
        new bootstrap.Modal(document.getElementById('deleteUserModal')).show();
    });
});
</script>

<style>
:root {
    --primary-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    --success-gradient: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
    --info-gradient: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);
    --warning-gradient: linear-gradient(135deg, #fa709a 0%, #fee140 100%);
    --dark-gradient: linear-gradient(135deg, #434343 0%, #000000 100%);
}

body {
    background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
    min-height: 100vh;
}

.stats-card {
    color: white;
    border-radius: 15px;
    transition: transform 0.3s ease, box-shadow 0.3s ease;
}

.stats-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.2) !important;
}

.revenue-card { background: var(--primary-gradient); }
.donations-card { background: var(--success-gradient); }
.campaigns-card { background: var(--info-gradient); }
.users-card { background: var(--warning-gradient); }

.icon-circle {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    display: flex;
    align-items-center: center;
    justify-content: center;
    font-size: 1.5rem;
}

.bg-white-20 {
    background: rgba(255, 255, 255, 0.2);
    backdrop-filter: blur(10px);
}

.hover-effect {
    transition: all 0.3s ease;
}

.hover-effect:hover {
    background-color: #f8f9fa;
    transform: translateX(5px);
}

.table th {
    border-top: none;
    font-weight: 600;
    color: #495057;
}

.badge {
    font-weight: 500;
}

.btn-close-white {
    filter: invert(1) grayscale(100%) brightness(200%);
}
</style>

<?php include 'footer.php'; ?>
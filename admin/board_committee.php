<?php
require_once '../includes/config.php';
require_once '../includes/program_access.php';
require_once '../includes/program_workflow.php';

requireProgramAccess($pdo, true);

$fields = [
    'full_name' => ['Full name', 150, true, 'text'],
    'position' => ['Committee position', 100, true, 'text'],
    'appointed_on' => ['Appointment date', 10, false, 'date'],
    'ended_on' => ['End date', 10, false, 'date'],
    'notes' => ['Internal notes', 2000, false, 'textarea'],
];
$values = [];
$error = '';
$saved = !empty($_SESSION['board_saved']);
unset($_SESSION['board_saved']);
$_SESSION['board_token'] ??= bin2hex(random_bytes(32));

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['board_token'], (string) filter_input(INPUT_POST, 'token'))) {
            http_response_code(403);
            exit('Refresh the page and try again.');
        }
        foreach ($fields as $field => $spec) {
            $values[$field] = (string) filter_input(INPUT_POST, $field);
        }
        try {
            $data = workflowFields($fields);
            if (!workflowDate($data['appointed_on']) || !workflowDate($data['ended_on'])
                || ($data['appointed_on'] && $data['ended_on'] && $data['ended_on'] < $data['appointed_on'])) {
                throw new InvalidArgumentException('The end date must be on or after the appointment date.');
            }
            $id = filter_input(INPUT_POST, 'member_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                throw new InvalidArgumentException('Invalid member record.');
            }
            if ($id) {
                $statement = $pdo->prepare(
                    'UPDATE tmth_board_members SET full_name = ?, position = ?, appointed_on = ?, ended_on = ?, notes = ? WHERE id = ?'
                );
                $statement->execute([...array_values($data), $id]);
            } else {
                $statement = $pdo->prepare(
                    'INSERT INTO tmth_board_members (full_name, position, appointed_on, ended_on, notes, created_by) VALUES (?, ?, ?, ?, ?, ?)'
                );
                $statement->execute([...array_values($data), $_SESSION['user_id']]);
            }
            unset($_SESSION['board_token']);
            $_SESSION['board_saved'] = true;
            header('Location: board_committee.php', true, 303);
            exit;
        } catch (InvalidArgumentException $exception) {
            http_response_code(422);
            $error = $exception->getMessage();
        }
    }

    $members = $pdo->query(
        'SELECT id, full_name, position, appointed_on, ended_on, notes FROM tmth_board_members
         ORDER BY ended_on IS NULL DESC, position, full_name, id'
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('TMTH board committee database operation failed');
    http_response_code(503);
    exit('Board Committee is temporarily unavailable.');
}

$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$editing = null;
if ($editId) {
    foreach ($members as $member) {
        if ((int) $member['id'] === $editId) {
            $editing = $member;
            $values = $values ?: $member;
            break;
        }
    }
    if ($editing === null) {
        http_response_code(404);
        exit('Committee member record not found.');
    }
}

$page_title = 'Board Committee';
include 'header.php';
?>
<div class="container-fluid py-3">
    <h1>Board Committee</h1>
    <p>Manage committee appointments and view the membership register.</p>
    <?php if ($saved): ?><div role="status" class="alert alert-success">Member record saved.</div><?php endif; ?>
    <?php if ($error): ?><div role="alert" class="alert alert-danger"><?= programEscape($error) ?></div><?php endif; ?>
    <section id="member-form" class="card p-3 mb-4" aria-labelledby="member-heading">
        <h2 id="member-heading" class="h4"><?= $editing ? 'Edit member' : 'Add member' ?></h2>
        <form method="post" class="d-grid gap-3">
            <input type="hidden" name="token" value="<?= programEscape($_SESSION['board_token']) ?>">
            <?php if ($editing): ?><input type="hidden" name="member_id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
            <?php workflowFieldInputs($fields, $values, true); ?>
            <div>
                <button class="btn btn-primary">Save member</button>
                <?php if ($editing): ?><a class="btn btn-outline-secondary" href="board_committee.php">Cancel</a><?php endif; ?>
            </div>
        </form>
    </section>
    <section aria-labelledby="register-heading">
        <h2 id="register-heading" class="h4">Membership register</h2>
        <?php if (!$members): ?>
            <p>No committee members have been recorded.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped align-middle">
                    <thead><tr><th scope="col">Name</th><th scope="col">Position</th><th scope="col">Appointed</th><th scope="col">Ended</th><th scope="col">Notes</th><th scope="col">Action</th></tr></thead>
                    <tbody>
                    <?php foreach ($members as $member): ?>
                        <tr>
                            <?php foreach (array_keys($fields) as $field): ?>
                                <td><?= programEscape($member[$field] ?? '—') ?></td>
                            <?php endforeach; ?>
                            <td><a class="btn btn-sm btn-outline-primary" href="board_profile.php?id=<?= (int) $member['id'] ?>">Personal profile</a> <a href="?edit=<?= (int) $member['id'] ?>#member-form">Edit<span class="visually-hidden"> <?= programEscape($member['full_name']) ?></span></a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php include 'footer.php'; ?>

<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';

requireProgramAccess($pdo, true);
$isProgrammeAdmin = true;
$pageTitle = 'Project progress updates';
$_SESSION['tmth_project_update_token'] ??= bin2hex(random_bytes(32));
$notice = $_SESSION['tmth_project_notice'] ?? '';
unset($_SESSION['tmth_project_notice']);
$error = '';
$projects = $handovers = $updates = [];
try {
    $projects = $pdo->query(
        "SELECT id, title FROM campaigns WHERE status IN ('active','completed') ORDER BY title"
    )->fetchAll(PDO::FETCH_KEY_PAIR);
    $handovers = $pdo->query(
        'SELECT id, title FROM tmth_handover_posts WHERE published_at IS NOT NULL ORDER BY id DESC LIMIT 100'
    )->fetchAll(PDO::FETCH_KEY_PAIR);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['tmth_project_update_token'], (string) filter_input(INPUT_POST, 'token'))) {
            http_response_code(403);
            exit('Refresh the page before submitting again.');
        }
        $action = filter_input(INPUT_POST, 'action');
        if ($action === 'withdraw') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $statement = $pdo->prepare('UPDATE tmth_project_updates SET withdrawn_at = CURRENT_TIMESTAMP WHERE id = ? AND withdrawn_at IS NULL');
            $statement->execute([$id]);
            $notice = 'Update withdrawn.';
        } elseif ($action === 'publish') {
            $campaign = filter_input(INPUT_POST, 'campaign', FILTER_VALIDATE_INT);
            $handover = filter_input(INPUT_POST, 'handover', FILTER_VALIDATE_INT);
            $title = trim((string) filter_input(INPUT_POST, 'title'));
            $summary = trim((string) filter_input(INPUT_POST, 'summary'));
            $next = trim((string) filter_input(INPUT_POST, 'next_step'));
            if (!isset($projects[$campaign]) || $title === '' || $summary === '' ||
                !preg_match('/\A.{1,150}\z/us', $title) || !preg_match('/\A.{1,1500}\z/us', $summary) ||
                !preg_match('/\A.{0,500}\z/us', $next) || ($handover && !isset($handovers[$handover]))) {
                throw new InvalidArgumentException('Check the project, title, update and optional handover photo.');
            }
            $statement = $pdo->prepare(
                'INSERT INTO tmth_project_updates (campaign_id, title, summary, next_step, handover_id, created_by)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $statement->execute([$campaign, $title, $summary, $next, $handover ?: null, (int) $_SESSION['user_id']]);
            $notice = 'Project update published.';
        } else {
            throw new InvalidArgumentException('Choose a valid action.');
        }
        unset($_SESSION['tmth_project_update_token']);
        $_SESSION['tmth_project_notice'] = $notice;
        header('Location: project_updates.php', true, 303);
        exit;
    }
    $updates = $pdo->query(
        'SELECT u.id, u.campaign_id, u.title, c.title AS project FROM tmth_project_updates u
         JOIN campaigns c ON c.id = u.campaign_id WHERE u.withdrawn_at IS NULL ORDER BY u.id DESC LIMIT 50'
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (InvalidArgumentException $exception) {
    http_response_code(422);
    $error = $exception->getMessage();
} catch (PDOException $exception) {
    http_response_code(503);
    error_log('TMTH project update operation failed');
    $error = 'Project updates are temporarily unavailable.';
}
require __DIR__ . '/../includes/program_staff_header.php';
?>
<h1>Project progress updates</h1>
<p>Publish public project milestones and optionally attach a previously published handover photo.</p>
<?php if ($notice !== ''): ?><p role="status"><?= programEscape($notice) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p role="alert"><?= programEscape($error) ?></p><?php endif; ?>
<?php if ($projects): ?>
<form method="post" class="workflow-form">
    <input type="hidden" name="token" value="<?= programEscape($_SESSION['tmth_project_update_token']) ?>">
    <label>Project
        <select name="campaign" required>
            <?php foreach ($projects as $id => $label): ?><option value="<?= (int) $id ?>"><?= programEscape($label) ?></option><?php endforeach; ?>
        </select>
    </label>
    <label>Milestone title <input name="title" maxlength="150" required></label>
    <label>What was delivered? <textarea name="summary" maxlength="1500" required></textarea></label>
    <label>What comes next? <textarea name="next_step" maxlength="500"></textarea></label>
    <label>Published handover (optional)
        <select name="handover">
            <option value="">No handover photo</option>
            <?php foreach ($handovers as $id => $label): ?><option value="<?= (int) $id ?>"><?= programEscape($label) ?></option><?php endforeach; ?>
        </select>
    </label>
    <button name="action" value="publish">Publish project update</button>
</form>
<?php endif; ?>
<h2>Recent published updates</h2>
<?php foreach ($updates as $update): ?>
    <article class="workflow-record">
        <p><a href="../project-progress.php?id=<?= (int) $update['campaign_id'] ?>"><?= programEscape($update['project']) ?></a>
           · <?= programEscape($update['title']) ?></p>
        <form method="post">
            <input type="hidden" name="token" value="<?= programEscape($_SESSION['tmth_project_update_token']) ?>">
            <input type="hidden" name="id" value="<?= (int) $update['id'] ?>">
            <button name="action" value="withdraw">Withdraw update</button>
        </form>
    </article>
<?php endforeach; ?>
</main></body></html>

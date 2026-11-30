<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';

requireProgramAccess($pdo, true);
$isProgrammeAdmin = true;
$pageTitle = 'Research submissions';
$_SESSION['tmth_research_review_token'] ??= bin2hex(random_bytes(32));
$status = (string) filter_input(INPUT_GET, 'status');
$statuses = ['pending' => 'Awaiting review', 'published' => 'Published', 'declined' => 'Declined'];
$status = isset($statuses[$status]) ? $status : 'pending';
$before = filter_input(INPUT_GET, 'before', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$records = [];
$error = '';
$message = $_SESSION['tmth_research_review_message'] ?? '';
unset($_SESSION['tmth_research_review_message']);

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['tmth_research_review_token'], (string) filter_input(INPUT_POST, 'token'))) {
            http_response_code(403);
            exit('Refresh this page and try again.');
        }
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $from = (string) filter_input(INPUT_POST, 'from');
        $decision = (string) filter_input(INPUT_POST, 'decision');
        if (!$id || !isset($statuses[$from]) || !in_array($decision, ['published', 'declined'], true) || $from === $decision) {
            http_response_code(422);
            exit('Select a valid review decision.');
        }
        $update = $pdo->prepare(
            "UPDATE tmth_research_submissions
             SET status = ?, reviewed_by = ?, published_at = CASE WHEN ? = 'published' THEN CURRENT_TIMESTAMP ELSE NULL END
             WHERE id = ? AND status = ?"
        );
        $update->execute([$decision, $_SESSION['user_id'], $decision, $id, $from]);
        $_SESSION['tmth_research_review_message'] = $update->rowCount() === 1
            ? 'Review decision saved.' : 'Another reviewer updated this submission. Check its current status.';
        header('Location: research_submissions.php?status=' . $status, true, 303);
        exit;
    }

    $query = $pdo->prepare('SELECT id, title, author_name, author_email, affiliation, abstract, manuscript_url, submitted_at
                            FROM tmth_research_submissions WHERE status = ?' .
                            ($before ? ' AND id < ?' : '') . ' ORDER BY id DESC LIMIT 21');
    $query->execute($before ? [$status, $before] : [$status]);
    $records = $query->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('TMTH research moderation unavailable');
    http_response_code(503);
    $error = 'Research submissions are temporarily unavailable.';
}
require __DIR__ . '/../includes/program_staff_header.php';
?>
<h1>Research submissions</h1>
<nav class="filters" aria-label="Submission status">
    <?php foreach ($statuses as $value => $label): ?>
        <a href="?status=<?= $value ?>" <?= $status === $value ? 'aria-current="page"' : '' ?>><?= programEscape($label) ?></a>
    <?php endforeach; ?>
</nav>
<?php if ($message !== ''): ?><p class="notice" role="status"><?= programEscape($message) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
<?php if (!$records && $error === ''): ?><p>No submissions in this section.</p><?php endif; ?>
<?php foreach (array_slice($records, 0, 20) as $record): ?>
    <article class="workflow-record">
        <h2><?= programEscape($record['title']) ?></h2>
        <p><?= programEscape($record['author_name']) ?>
            <?php if ($record['affiliation'] !== null): ?> · <?= programEscape($record['affiliation']) ?><?php endif; ?>
            · <?= programEscape($record['author_email']) ?> · <?= programEscape($record['submitted_at']) ?></p>
        <p><?= nl2br(programEscape($record['abstract'])) ?></p>
        <p><a href="<?= programEscape($record['manuscript_url']) ?>" target="_blank" rel="noopener noreferrer nofollow">Review manuscript</a></p>
        <form method="post" class="filters">
            <input type="hidden" name="token" value="<?= programEscape($_SESSION['tmth_research_review_token']) ?>">
            <input type="hidden" name="id" value="<?= (int) $record['id'] ?>">
            <input type="hidden" name="from" value="<?= $status ?>">
            <?php if ($status !== 'published'): ?><button name="decision" value="published">Publish</button><?php endif; ?>
            <?php if ($status !== 'declined'): ?><button name="decision" value="declined"><?= $status === 'published' ? 'Unpublish' : 'Decline' ?></button><?php endif; ?>
        </form>
    </article>
<?php endforeach; ?>
<?php if (count($records) > 20): ?><a href="?status=<?= $status ?>&amp;before=<?= (int) $records[19]['id'] ?>">Older submissions</a><?php endif; ?>
</main>
</body>
</html>

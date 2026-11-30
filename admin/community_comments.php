<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';

requireProgramAccess($pdo, true);
$isProgrammeAdmin = true;
$pageTitle = 'Moderate community comments';
$_SESSION['tmth_comment_review_token'] ??= bin2hex(random_bytes(32));
$statuses = ['pending' => 'Pending', 'published' => 'Published', 'hidden' => 'Hidden'];
$status = (string) filter_input(INPUT_GET, 'status');
$status = isset($statuses[$status]) ? $status : 'pending';
$before = filter_input(INPUT_GET, 'before', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$message = $_SESSION['tmth_comment_review_message'] ?? '';
unset($_SESSION['tmth_comment_review_message']);
$error = '';
$comments = [];
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['tmth_comment_review_token'], (string) filter_input(INPUT_POST, 'token'))) {
            http_response_code(403);
            exit('Refresh this page and try again.');
        }
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $decision = (string) filter_input(INPUT_POST, 'decision');
        if (!$id || !in_array($decision, ['published', 'hidden'], true) || $decision === $status) {
            http_response_code(422);
            exit('Select a valid moderation action.');
        }
        $update = $pdo->prepare(
            "UPDATE tmth_public_comments SET status = ?, reviewed_by = ?,
             published_at = CASE WHEN ? = 'published' THEN CURRENT_TIMESTAMP ELSE NULL END
             WHERE id = ? AND status = ?"
        );
        $update->execute([$decision, $_SESSION['user_id'], $decision, $id, $status]);
        $_SESSION['tmth_comment_review_message'] = $update->rowCount() === 1
            ? 'Moderation decision saved.' : 'This comment has already been updated.';
        header('Location: community_comments.php?status=' . $status, true, 303);
        exit;
    }
    $query = $pdo->prepare('SELECT id, display_name, mobile, comment_text, created_at
                            FROM tmth_public_comments WHERE status = ?' .
                            ($before ? ' AND id < ?' : '') . ' ORDER BY id DESC LIMIT 31');
    $query->execute($before ? [$status, $before] : [$status]);
    $comments = $query->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('TMTH comment moderation unavailable');
    http_response_code(503);
    $error = 'Comment moderation is temporarily unavailable.';
}
require __DIR__ . '/../includes/program_staff_header.php';
?>
<h1>Moderate community comments</h1>
<p>Review comments before publishing. Check that the comment itself contains no private information.</p>
<nav class="filters" aria-label="Comment status">
    <?php foreach ($statuses as $value => $label): ?>
        <a href="?status=<?= $value ?>" <?= $status === $value ? 'aria-current="page"' : '' ?>><?= programEscape($label) ?></a>
    <?php endforeach; ?>
</nav>
<?php if ($message !== ''): ?><p class="notice" role="status"><?= programEscape($message) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
<?php if (!$comments && $error === ''): ?><p>No comments in this section.</p><?php endif; ?>
<?php foreach (array_slice($comments, 0, 30) as $comment): ?>
    <article class="workflow-record">
        <h2><?= programEscape($comment['display_name']) ?></h2>
        <p>Private mobile <?= programEscape($comment['mobile']) ?> · <?= programEscape($comment['created_at']) ?></p>
        <p><?= nl2br(programEscape($comment['comment_text'])) ?></p>
        <form method="post" class="filters">
            <input type="hidden" name="token" value="<?= programEscape($_SESSION['tmth_comment_review_token']) ?>">
            <input type="hidden" name="id" value="<?= (int) $comment['id'] ?>">
            <?php if ($status !== 'published'): ?><button name="decision" value="published">Approve and publish</button><?php endif; ?>
            <?php if ($status !== 'hidden'): ?><button name="decision" value="hidden">Hide comment</button><?php endif; ?>
        </form>
    </article>
<?php endforeach; ?>
<?php if (count($comments) > 30): ?><a href="?status=<?= $status ?>&amp;before=<?= (int) $comments[29]['id'] ?>">Older comments</a><?php endif; ?>
<p><a href="../community_comments.php">Open public comments</a></p>
</main>
</body>
</html>

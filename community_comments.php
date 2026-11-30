<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/program_access.php';
require_once __DIR__ . '/includes/program_workflow.php';

header('Cache-Control: no-store, private');
$page_title = 'Community comments';
$_SESSION['tmth_comment_token'] ??= bin2hex(random_bytes(32));
$sent = !empty($_SESSION['tmth_comment_sent']);
unset($_SESSION['tmth_comment_sent']);
$fields = [
    'display_name' => ['Display name / প্রদর্শিত নাম', 80, true, 'text'],
    'mobile' => ['Mobile number / মোবাইল নম্বর', 24, true, 'tel'],
    'comment_text' => ['Your comment / আপনার মন্তব্য', 1500, true, 'textarea'],
];
$values = [];
$comments = [];
$error = '';
$available = true;
$before = filter_input(INPUT_GET, 'before', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = (string) filter_input(INPUT_POST, 'token');
        if (!hash_equals($_SESSION['tmth_comment_token'], $token)) {
            http_response_code(403);
            exit('Refresh this page and try again.');
        }
        foreach ($fields as $key => $spec) {
            $values[$key] = trim((string) filter_input(INPUT_POST, $key));
        }
        try {
            $data = workflowFields($fields);
            $mobile = strtr($data['mobile'], array_combine(
                preg_split('//u', '০১২৩৪৫৬৭৮৯', -1, PREG_SPLIT_NO_EMPTY), str_split('0123456789')));
            $mobile = preg_replace('/[ ().-]/', '', $mobile);
            if (preg_match('/\A(?:\+?880|0)(1[3-9][0-9]{8})\z/', $mobile, $bd)) {
                $mobile = '+880' . $bd[1];
            } elseif (!preg_match('/\A\+(?!880)[1-9][0-9]{7,14}\z/', $mobile)) {
                throw new InvalidArgumentException('Enter a Bangladesh mobile number or an international number starting with + and its country code.');
            }
            if (time() - (int) ($_SESSION['tmth_comment_posted_at'] ?? 0) < 60) {
                http_response_code(429);
                $error = 'Wait one minute before posting another comment.';
            } else {
                $save = $pdo->prepare(
                    'INSERT INTO tmth_public_comments (submission_key, display_name, mobile, comment_text)
                     VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id');
                $save->execute([hash('sha256', $token), $data['display_name'], $mobile, $data['comment_text']]);
                $_SESSION['tmth_comment_sent'] = true;
                $_SESSION['tmth_comment_posted_at'] = time();
                unset($_SESSION['tmth_comment_token']);
                header('Location: community_comments.php#leave-comment', true, 303);
                exit;
            }
        } catch (InvalidArgumentException $exception) {
            http_response_code(422);
            $error = $exception->getMessage();
        }
    }
    $list = $pdo->prepare("SELECT id, display_name, comment_text, published_at
                           FROM tmth_public_comments WHERE status = 'published'" .
                           ($before ? ' AND id < ?' : '') . ' ORDER BY id DESC LIMIT 13');
    $list->execute($before ? [$before] : []);
    $comments = $list->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('TMTH community comment operation unavailable');
    http_response_code(503);
    $available = false;
}
include __DIR__ . '/includes/header.php';
?>
<link rel="stylesheet" href="assets/css/community-comments.css?v=1">
<main class="tmth-community-comments" id="main-content">
    <div class="container">
        <header class="community-hero">
            <h1>Community comments</h1>
            <p>Share feedback about TMTH’s services and community work.</p>
            <p lang="bn">TMTH-এর সেবা ও কার্যক্রম নিয়ে আপনার মতামত জানান।</p>
        </header>
        <?php if (!$available): ?>
            <p class="alert alert-warning" role="alert">Community comments are temporarily unavailable.</p>
        <?php else: ?>
            <div class="community-layout">
                <section class="community-form" id="leave-comment" aria-labelledby="comment-heading">
                    <h2 id="comment-heading">Leave a comment</h2>
                    <p>Your mobile number stays private. Approved comments appear with your display name.</p>
                    <p lang="bn">আপনার মোবাইল নম্বর প্রকাশ করা হবে না। অনুমোদিত মন্তব্য প্রদর্শিত নামের সঙ্গে প্রকাশিত হবে।</p>
                    <?php if ($sent): ?><p class="alert alert-success" role="status">Thank you. Your comment is awaiting review. পর্যালোচনার জন্য আপনার মন্তব্য জমা হয়েছে।</p><?php endif; ?>
                    <?php if ($error !== ''): ?><p class="alert alert-danger" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
                    <form method="post" action="community_comments.php#leave-comment" class="vstack gap-3">
                        <input type="hidden" name="token" value="<?= programEscape($_SESSION['tmth_comment_token']) ?>">
                        <?php workflowFieldInputs($fields, $values, true); ?>
                        <small>Use a Bangladesh mobile number or include your country code. Keep medical details and other personal information out of the comment.</small>
                        <div><button class="community-submit" type="submit">Submit for review <span aria-hidden="true">→</span></button></div>
                    </form>
                </section>
                <section class="community-feed" aria-labelledby="published-comments">
                    <h2 id="published-comments">From the community</h2>
                    <?php if (!$comments): ?><p>No comments have been published yet.</p><?php endif; ?>
                    <?php foreach (array_slice($comments, 0, 12) as $comment): ?>
                        <article class="community-entry">
                            <header><h3><?= programEscape($comment['display_name']) ?></h3>
                                <time datetime="<?= programEscape(substr($comment['published_at'], 0, 10)) ?>"><?= programEscape(substr($comment['published_at'], 0, 10)) ?></time></header>
                            <p><?= nl2br(programEscape($comment['comment_text'])) ?></p>
                        </article>
                    <?php endforeach; ?>
                    <?php if (count($comments) > 12): ?><a href="?before=<?= (int) $comments[11]['id'] ?>#published-comments">Older comments</a><?php endif; ?>
                </section>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>

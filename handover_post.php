<?php

require_once __DIR__ . '/includes/config.php';

header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
$canPublish = isLoggedIn() && !empty($_SESSION['password_authenticated']) && isAdmin();
$photoId = filter_input(INPUT_GET, 'photo', FILTER_VALIDATE_INT);
if ($photoId) {
    $statement = $pdo->prepare(
        'SELECT photo FROM tmth_handover_posts WHERE id = ? AND (published_at IS NOT NULL OR ? = 1)'
    );
    $statement->execute([$photoId, (int) $canPublish]);
    $image = $statement->fetchColumn();
    if ($image === false) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: image/jpeg');
    echo $image;
    exit;
}
if (!$canPublish) {
    http_response_code(403);
    exit('Sign in as an administrator to prepare or publish a handover post.');
}

header("Content-Security-Policy: frame-ancestors 'none'");
require_once __DIR__ . '/includes/tmth_assistant.php';
require_once __DIR__ . '/includes/program_workflow.php';
$_SESSION['tmth_handover_token'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['tmth_handover_token'];
$draftId = (int) filter_input(INPUT_GET, 'draft', FILTER_VALIDATE_INT);
$error = '';
$caption = '';
$title = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($token, (string) filter_input(INPUT_POST, 'token'))) {
        http_response_code(403);
        exit('Refresh the page and try again.');
    }

    try {
        $action = filter_input(INPUT_POST, 'action');
        $fields = workflowFields([
            'title' => ['Enter a title of up to 150 characters.', 150, true],
            'caption' => ['Enter a caption of up to 2,000 characters.', 2000, true],
        ]);
        $title = $fields['title'];
        $caption = $fields['caption'];

        if ($action === 'preview') {
            $file = $_FILES['photo'] ?? [];
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
                $file['size'] < 1 || $file['size'] > 6 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) {
                throw new InvalidArgumentException('Take or choose a JPEG or PNG photo under 6 MB.');
            }
            $size = @getimagesize($file['tmp_name']);
            if (!$size || !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) ||
                $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > 16000000) {
                throw new InvalidArgumentException('Choose a JPEG or PNG photo up to 16 megapixels.');
            }
            if (!function_exists('imagecreatefromstring')) {
                throw new InvalidArgumentException('Photo uploads require PHP GD.');
            }
            $original = file_get_contents($file['tmp_name']);
            $image = $original === false ? false : @imagecreatefromstring($original);
            if (!$image) {
                throw new InvalidArgumentException('This photo could not be read.');
            }
            $scale = min(1, 1600 / max($size[0], $size[1]));
            $resized = imagescale($image, max(1, (int) ($size[0] * $scale)), max(1, (int) ($size[1] * $scale)));
            if (!$resized) {
                throw new InvalidArgumentException('This photo could not be resized.');
            }
            ob_start();
            $encoded = imagejpeg($resized, null, 85);
            $photo = ob_get_clean();
            if (!$encoded || !$photo) {
                throw new InvalidArgumentException('This photo could not be prepared.');
            }
            $statement = $pdo->prepare(
                'INSERT INTO tmth_handover_posts (title, caption, photo, created_by) VALUES (?, ?, ?, ?)'
            );
            $statement->bindValue(1, $title);
            $statement->bindValue(2, $caption);
            $statement->bindValue(3, $photo, PDO::PARAM_LOB);
            $statement->bindValue(4, (int) $_SESSION['user_id'], PDO::PARAM_INT);
            $statement->execute();
            redirect('handover_post.php?draft=' . $pdo->lastInsertId());
        } elseif ($action === 'polish' && $draftId) {
            $suggestion = tmthHostedAnswer([['title' => $title, 'summary' => $caption]], true);
            if ($suggestion === null || !preg_match('/\A.{1,2000}\z/us', $suggestion)) {
                throw new InvalidArgumentException('AI caption editing is temporarily unavailable. You can edit and publish your caption.');
            }
            $caption = $suggestion;
        } elseif ($action === 'publish' && $draftId) {
            if (filter_input(INPUT_POST, 'permission') !== 'confirmed') {
                throw new InvalidArgumentException('Confirm permission to publish this photo.');
            }
            $statement = $pdo->prepare(
                'UPDATE tmth_handover_posts SET title = ?, caption = ?, published_at = CURRENT_TIMESTAMP
                 WHERE id = ? AND published_at IS NULL'
            );
            $statement->execute([$title, $caption, $draftId]);
            if (!$statement->rowCount()) {
                throw new InvalidArgumentException('This draft is unavailable or has already been published.');
            }
            redirect('gallery.php#handover-' . $draftId);
        } else {
            throw new InvalidArgumentException('Open a draft and try again.');
        }
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        error_log('TMTH handover write failed: ' . $exception->getCode());
        $error = 'The post could not be saved. Please try again.';
    }
}

$drafts = [];
if ($draftId) {
    $statement = $pdo->prepare('SELECT title, caption FROM tmth_handover_posts WHERE id = ? AND published_at IS NULL');
    $statement->execute([$draftId]);
    $draft = $statement->fetch(PDO::FETCH_ASSOC);
    if (!$draft) {
        http_response_code(404);
        exit('Draft not found.');
    }
    $title = $title ?: $draft['title'];
    $caption = $caption ?: $draft['caption'];
} else {
    $drafts = $pdo->query(
        'SELECT id, title FROM tmth_handover_posts WHERE published_at IS NULL ORDER BY id DESC LIMIT 10'
    )->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>TMTH handover photo</title>
<link rel="stylesheet" href="assets/css/program-staff.css">
<link rel="stylesheet" href="assets/css/site-shell.css?v=20261205">
</head>
<body class="tmth-workflow-page">
<?php include __DIR__ . '/includes/site_nav.php'; ?>
<main class="wrap">

<h1><?= $draftId ? 'Review handover post' : 'New handover photo' ?></h1>
<?php if ($error): ?><p class="notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
<?php if ($draftId): ?>
    <img src="?photo=<?= $draftId ?>" alt="Handover photo preview" style="max-width:min(100%,32rem);height:auto">
<?php endif; ?>
<form method="post" enctype="multipart/form-data" class="workflow-form">
    <input type="hidden" name="token" value="<?= programEscape($token) ?>">
    <?php if (!$draftId): ?>
        <label>Take or select a handover photo
            <input type="file" name="photo" accept="image/jpeg,image/png" capture="environment" required>
        </label>
    <?php endif; ?>
    <label>Title <input name="title" maxlength="150" required value="<?= programEscape($title) ?>"></label>
    <label>Caption <textarea name="caption" maxlength="2000" required><?= programEscape($caption) ?></textarea></label>
    <?php if ($draftId): ?>
        <div>
            <button name="action" value="polish">Polish caption in Bangla with AI</button>
            <p>AI editing sends the title and caption to the configured AI service. Use public details only.</p>
        </div>
        <p><input type="checkbox" name="permission" id="permission" value="confirmed">
            <label for="permission">I have permission to publish this photo and caption.</label></p>
        <button name="action" value="publish">Publish to gallery</button>
    <?php else: ?>
        <button name="action" value="preview">Save draft and preview</button>
    <?php endif; ?>
</form>
<?php if ($drafts): ?>
<h2>Recent unpublished drafts</h2>
<ul><?php foreach ($drafts as $draft): ?>
<li><a href="?draft=<?= (int) $draft['id'] ?>"><?= programEscape($draft['title']) ?></a></li>
<?php endforeach; ?></ul>
<?php endif; ?>
</main>
</body>
</html>

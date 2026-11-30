<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/services_guide.php';

requireProgramAccess($pdo, true);
$isProgrammeAdmin = true;
$pageTitle = 'Services guide PDF';
$_SESSION['tmth_guide_admin_token'] ??= bin2hex(random_bytes(32));
$error = '';
$path = servicesGuidePath();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['tmth_guide_admin_token'], (string) filter_input(INPUT_POST, 'token'))) {
        http_response_code(403);
        exit('Refresh the page and try again.');
    }

    $file = $_FILES['guide'] ?? [];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
        $file['size'] < 5 || $file['size'] > 5 * 1024 * 1024 ||
        !is_uploaded_file($file['tmp_name']) ||
        (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) !== 'application/pdf') {
        http_response_code(422);
        $error = 'Choose a PDF file up to 5 MB.';
    } else {
        $tmp = tempnam(dirname($path), 'tmth-guide-');
        if ($tmp !== false && move_uploaded_file($file['tmp_name'], $tmp) &&
            chmod($tmp, 0600) && rename($tmp, $path)) {
            $_SESSION['tmth_guide_uploaded'] = true;
            header('Location: services_guide.php', true, 303);
            exit;
        }
        if ($tmp !== false && is_file($tmp)) unlink($tmp);
        http_response_code(503);
        $error = 'The guide could not be saved. Check hosting storage permissions.';
    }
}
$uploaded = !empty($_SESSION['tmth_guide_uploaded']);
unset($_SESSION['tmth_guide_uploaded']);
require __DIR__ . '/../includes/program_staff_header.php';
?>
<h1>Services guide PDF</h1>
<p><?= is_readable($path) ? 'A PDF is available for visitors to request.' : 'No PDF has been uploaded.' ?></p>
<?php if ($uploaded): ?><p class="notice" role="status">Guide uploaded.</p><?php endif; ?>
<?php if ($error !== ''): ?><p class="notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="workflow-form">
    <input type="hidden" name="token" value="<?= programEscape($_SESSION['tmth_guide_admin_token']) ?>">
    <label>Public guide PDF (up to 5 MB)
        <input type="file" name="guide" accept="application/pdf,.pdf" required>
    </label>
    <button type="submit">Upload guide</button>
</form>
<p><a href="../services_guide.php">Open visitor request page</a></p>
</main>
</body>
</html>

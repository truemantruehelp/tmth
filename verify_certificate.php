<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/program_access.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
$code = '';
$record = null;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = strtoupper(trim((string) filter_input(INPUT_POST, 'certificate_id')));
    if (!preg_match('/\ATMTH-[0-9A-F]{32}\z/', $code)) {
        http_response_code(422);
        $code = '';
        $error = 'Enter the full certificate ID printed on the certificate.';
    } else {
        try {
            $query = $pdo->prepare(
                'SELECT recipient_name, course_title, completed_on
                 FROM tmth_training_certificates WHERE certificate_id = ?'
            );
            $query->execute([$code]);
            $record = $query->fetch(PDO::FETCH_ASSOC);
            if (!$record) {
                $error = 'No certificate matches that ID. Check the number and try again.';
            }
        } catch (PDOException $exception) {
            error_log('TMTH certificate verification unavailable');
            http_response_code(503);
            $error = 'Certificate verification is temporarily unavailable.';
        }
    }
}
$page_title = 'Verify a TMTH training certificate';
require __DIR__ . '/includes/header.php';
?>
<main class="container py-5">
    <h1>Verify a TMTH training certificate</h1>
    <p lang="bn">সনদে দেওয়া আইডি দিয়ে প্রশিক্ষণের সনদ যাচাই করুন।</p>
    <form method="post" class="mb-4" style="max-width: 32rem">
        <label class="form-label" for="certificate-id">Certificate ID</label>
        <input class="form-control mb-3" id="certificate-id" name="certificate_id" maxlength="37"
               value="<?= programEscape($code) ?>" autocomplete="off" required>
        <button class="btn btn-primary" type="submit">Verify certificate</button>
    </form>
    <?php if ($error !== ''): ?><p class="alert alert-warning" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
    <?php if ($record): ?>
        <section aria-labelledby="verified-heading">
            <h2 id="verified-heading">Certificate verified</h2>
            <dl>
                <dt>Recipient</dt><dd><?= programEscape($record['recipient_name']) ?></dd>
                <dt>Course</dt><dd><?= programEscape($record['course_title']) ?></dd>
                <dt>Completion date</dt><dd><?= programEscape($record['completed_on']) ?></dd>
            </dl>
        </section>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>

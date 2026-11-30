<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/program_access.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
$registration = '';
$records = [];
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $registration = strtoupper(trim((string) filter_input(INPUT_POST, 'registration')));
    if (!preg_match('/\A[^\p{C}]{1,60}\z/u', $registration)) {
        http_response_code(422);
        $registration = '';
        $error = 'Enter the full BMDC registration number as printed on the certificate.';
    } else {
        try {
            $query = $pdo->prepare(
                'SELECT certificate_id, doctor_name, service_role, served_from, served_until
                 FROM tmth_gp_service_certificates WHERE registration_number = ?
                 ORDER BY served_until DESC, id DESC'
            );
            $query->execute([$registration]);
            $records = $query->fetchAll(PDO::FETCH_ASSOC);
            if (!$records) {
                $error = 'No TMTH service certificate was found for this registration number.';
            }
        } catch (PDOException $exception) {
            error_log('TMTH doctor service verification unavailable');
            http_response_code(503);
            $error = 'Doctor service verification is temporarily unavailable.';
        }
    }
}
$page_title = 'Verify a TMTH doctor service certificate';
require __DIR__ . '/includes/header.php';
?>
<main class="container py-5">
    <h1>Verify a TMTH doctor service certificate</h1>
    <p lang="bn">চিকিৎসকের বিএমডিসি নিবন্ধন নম্বর দিয়ে TMTH-এর সেবা অভিজ্ঞতার সনদ যাচাই করুন।</p>
    <p>This lookup confirms service certificates issued by TMTH. Check current registration or licence validity with <a href="https://verify.bmdc.org.bd/">BMDC</a>.</p>
    <form method="post" class="mb-4" style="max-width: 32rem">
        <label class="form-label" for="registration">Full BMDC registration number</label>
        <input class="form-control mb-3" id="registration" name="registration" maxlength="60"
               value="<?= programEscape($registration) ?>" autocomplete="off" required>
        <button class="btn btn-primary" type="submit">Verify TMTH service</button>
    </form>
    <?php if ($error !== ''): ?><p class="alert alert-warning" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
    <?php foreach ($records as $record): ?>
        <section class="card p-3 mb-3">
            <h2 class="h4"><?= programEscape($record['doctor_name']) ?></h2>
            <dl class="mb-0">
                <dt>Service role</dt><dd><?= programEscape($record['service_role']) ?></dd>
                <dt>Service period</dt><dd><?= programEscape($record['served_from'] . ' to ' . $record['served_until']) ?></dd>
                <dt>TMTH certificate ID</dt><dd><?= programEscape($record['certificate_id']) ?></dd>
            </dl>
        </section>
    <?php endforeach; ?>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>

<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/program_access.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
$session = $_SESSION['gp_chat_verified'] ?? null;
$id = (string) filter_input(INPUT_GET, 'id');
if (!$session || $session['expires'] <= time() || !preg_match('/\ATMD-[A-F0-9]{32}\z/', $id)) {
    http_response_code(403);
    exit('Verify your doctor account in TMTH chat to open this certificate.');
}
try {
    $statement = $pdo->prepare("SELECT c.* FROM tmth_gp_service_certificates c
        JOIN users u ON u.id = c.doctor_id AND u.role = 'user' AND COALESCE(u.is_guest, 0) = 0
        WHERE c.certificate_id = ? AND c.doctor_id = ?");
    $statement->execute([$id, $session['user']]);
    $certificate = $statement->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('TMTH doctor chat certificate unavailable');
    http_response_code(503);
    exit('Certificate temporarily unavailable.');
}
if (!$certificate) {
    http_response_code(404);
    exit('Certificate not found.');
}
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>TMTH service certificate</title>
<link rel="stylesheet" href="assets/css/program-staff.css"><link rel="stylesheet" href="assets/css/site-shell.css?v=20261205">
</head><body class="tmth-print-page"><?php include __DIR__ . '/includes/site_nav.php'; ?>
<main class="wrap">
    <p><strong>True Man True Help</strong></p>
    <h1>Doctor service certificate</h1>
    <p>TMTH records that <strong><?= programEscape($certificate['doctor_name']) ?></strong>
        (BMDC <?= programEscape($certificate['registration_number']) ?>) served as
        <?= programEscape($certificate['service_role']) ?> from <?= programEscape($certificate['served_from']) ?>
        to <?= programEscape($certificate['served_until']) ?>.</p>
    <p>Certificate ID <?= programEscape($certificate['certificate_id']) ?></p>
    <p class="screen-only">Use your browser’s Print command to save or print this certificate.</p>
</main>
</body>
</html>

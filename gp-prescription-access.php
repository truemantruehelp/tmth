<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/program_access.php';
require_once __DIR__ . '/includes/gp_clinical_safety.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');

$posted = $_SERVER['REQUEST_METHOD'] === 'POST';
$token = (string) filter_input($posted ? INPUT_POST : INPUT_GET, 'token');
$validToken = preg_match('/\A[a-f0-9]{64}\z/', $token);
$error = '';
$record = null;

if ($posted && $validToken) {
    $code = strtoupper(trim((string) filter_input(INPUT_POST, 'code')));
    try {
        $pdo->beginTransaction();
        $share = $pdo->prepare('SELECT encounter.id, encounter.request_id, encounter.doctor_id,
            encounter.patient_name, encounter.birth_date, encounter.doctor_name, encounter.registration_number,
            encounter.prescription, encounter.created_at, share.code_hash
            FROM tmth_gp_prescription_shares AS share
            JOIN tmth_gp_encounters AS encounter ON encounter.id = share.encounter_id
            WHERE share.token_hash = ? AND share.used_at IS NULL AND share.attempts < 5
              AND share.sent_at >= CURRENT_TIMESTAMP - INTERVAL 48 HOUR FOR UPDATE');
        $share->execute([hash('sha256', $token)]);
        $candidate = $share->fetch(PDO::FETCH_ASSOC);
        if ($candidate && hash_equals($candidate['code_hash'], hash('sha256', $code))) {
            $use = $pdo->prepare('UPDATE tmth_gp_prescription_shares SET used_at = CURRENT_TIMESTAMP WHERE encounter_id = ?');
            $use->execute([$candidate['id']]);
            gpAudit($pdo, (int) $candidate['doctor_id'], 'patient_retrieval', (int) $candidate['request_id'], (int) $candidate['id']);
            $record = $candidate;
        } else {
            if ($candidate) {
                $attempt = $pdo->prepare('UPDATE tmth_gp_prescription_shares SET attempts = attempts + 1 WHERE encounter_id = ?');
                $attempt->execute([$candidate['id']]);
            }
            $error = 'The link or code could not open the prescription. Check the code or contact your doctor.';
        }
        $pdo->commit();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('TMTH GP prescription retrieval unavailable');
        http_response_code(503);
        exit('Prescription retrieval temporarily unavailable.');
    }
} elseif (!$validToken) {
    http_response_code(404);
    $error = 'Open the prescription link that TMTH emailed to you.';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>TMTH GP prescription</title>
    <link rel="stylesheet" href="assets/css/program-staff.css">
<link rel="stylesheet" href="assets/css/site-shell.css?v=20261205">
</head>
<body class="tmth-print-page">
<?php include __DIR__ . '/includes/site_nav.php'; ?>
<main class="wrap">
    <h1>TMTH GP prescription</h1>
    <?php if ($error): ?><p class="notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
    <?php if ($record): ?>
        <dl>
            <?php foreach (['patient_name' => 'Patient', 'birth_date' => 'Date of birth', 'doctor_name' => 'Prescriber',
                'registration_number' => 'Registration number', 'created_at' => 'Recorded on'] as $field => $label): ?>
                <?php if ($record[$field] !== null): ?>
                    <dt><?= $label ?></dt><dd><?= programEscape($record[$field]) ?></dd>
                <?php endif; ?>
            <?php endforeach; ?>
        </dl>
        <h2>Medication instructions</h2>
        <p><?= nl2br(programEscape($record['prescription'])) ?></p>
        <p class="screen-only">Print or save a copy now. Contact your doctor if you need a new link.</p>
    <?php elseif ($validToken): ?>
        <form method="post" action="gp-prescription-access.php" class="workflow-form">
            <input type="hidden" name="token" value="<?= programEscape($token) ?>">
            <label>Access code provided separately by your doctor
                <input name="code" maxlength="12" pattern="[A-Fa-f0-9]{12}" autocomplete="off" required>
            </label>
            <button type="submit">Open prescription</button>
        </form>
    <?php endif; ?>
</main>
</body>
</html>

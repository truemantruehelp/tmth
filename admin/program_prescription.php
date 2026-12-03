<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/program_notifications.php';

if (requireProgramAccess($pdo) !== 'gp') {
    http_response_code(403);
    exit('Doctor access is required.');
}
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
try {
    $stmt = $pdo->prepare(
        "SELECT encounter.request_id, encounter.doctor_id, encounter.patient_name, encounter.birth_date, encounter.doctor_name,
                encounter.registration_number, encounter.prescription, encounter.created_at
         FROM tmth_gp_encounters AS encounter
         JOIN tmth_program_requests AS request ON request.id = encounter.request_id
         WHERE encounter.id = ? AND request.program = 'gp' AND encounter.prescription IS NOT NULL"
    );
    $stmt->execute([$id ?: 0]);
    $record = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('TMTH prescription unavailable');
    http_response_code(503);
    exit('Prescription temporarily unavailable.');
}
if (!$record) {
    http_response_code(404);
    exit('Prescription not found.');
}
$canEmail = (int) $record['doctor_id'] === (int) $_SESSION['user_id']
    && trim($record['registration_number'] ?? '') !== '';
$emailStatus = '';
$emailError = '';
$email = '';
$_SESSION['gp_prescription_email_seed'] ??= bin2hex(random_bytes(32));
$emailToken = hash_hmac('sha256', (string) $id, $_SESSION['gp_prescription_email_seed']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canEmail || !hash_equals($emailToken, (string) filter_input(INPUT_POST, 'token'))) {
        http_response_code(403);
        exit('Email action unavailable. Reopen the saved prescription to continue.');
    }

    $email = trim((string) filter_input(INPUT_POST, 'email'));
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || filter_input(INPUT_POST, 'consent') !== 'yes') {
        http_response_code(422);
        $emailError = 'Enter the confirmed patient email address and confirm consent.';
    } else {
        // Rotate the token before sending so a replay cannot send a second copy.
        $_SESSION['gp_prescription_email_seed'] = bin2hex(random_bytes(32));
        $body = implode("\n", [
            'True Man True Help GP prescription',
            '',
            'Patient: ' . $record['patient_name'],
            'Prescriber: ' . $record['doctor_name'],
            'Registration number: ' . $record['registration_number'],
            'Recorded on: ' . substr($record['created_at'], 0, 10),
            '',
            'Medication instructions',
            $record['prescription'],
            '',
            'If this message was sent to you in error, please delete it and contact True Man True Help.',
        ]);
        $sent = sendTmthEmail(tmthMailConfig(), $email, 'Your TMTH GP prescription', $body);
        $_SESSION['gp_prescription_email_result'] = ['id' => $id, 'sent' => $sent];
        header('Location: program_prescription.php?id=' . $id . '#prescription-email', true, 303);
        exit;
    }
}

$result = $_SESSION['gp_prescription_email_result'] ?? null;
if ($canEmail && ($result['id'] ?? null) === $id) {
    unset($_SESSION['gp_prescription_email_result']);
    if ($result['sent']) {
        $emailStatus = 'The mail server accepted the prescription email.';
    } else {
        $emailError = 'The mail server did not confirm sending. Check before trying again.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>TMTH GP prescription</title>
    <link rel="stylesheet" href="../assets/css/program-staff.css?v=gp3">
</head>
<body>
<main class="wrap">
    <h1>True Man True Help · GP prescription</h1>
    <dl>
        <?php foreach (['patient_name' => 'Patient', 'birth_date' => 'Date of birth',
            'doctor_name' => 'Doctor', 'registration_number' => 'Registration number',
            'created_at' => 'Recorded on'] as $key => $label): ?>
            <?php if ($record[$key] !== null): ?>
                <dt><?= $label ?></dt><dd><?= programEscape($record[$key]) ?></dd>
            <?php endif; ?>
        <?php endforeach; ?>
    </dl>
    <h2>Medication instructions</h2>
    <p><?= nl2br(programEscape($record['prescription'])) ?></p>
    <p>Prescriber signature __________________________________</p>
    <p class="screen-only"><a href="program_case.php?id=<?= (int) $record['request_id'] ?>">Back to consultation history</a>
        · Use your browser’s Print command to print this prescription.</p>
    <?php if ($canEmail): ?>
        <section class="screen-only prescription-email" id="prescription-email">
            <h2>Email prescription</h2>
            <?php if ($emailStatus): ?><p class="notice" role="status"><?= programEscape($emailStatus) ?></p><?php endif; ?>
            <?php if ($emailError): ?><p class="notice error" role="alert"><?= programEscape($emailError) ?></p><?php endif; ?>
            <form class="workflow-form" method="post" action="program_prescription.php?id=<?= (int) $id ?>#prescription-email">
                <input type="hidden" name="token" value="<?= programEscape($emailToken) ?>">
                <label>Patient email address
                    <input type="email" name="email" maxlength="254" required value="<?= programEscape($email) ?>">
                </label>
                <label class="email-consent">
                    <input type="checkbox" name="consent" value="yes" required>
                    I checked the address with the patient, reviewed the prescription, and confirmed consent to email it.
                </label>
                <button type="submit">Send prescription email</button>
            </form>
        </section>
    <?php endif; ?>
</main>
</body>
</html>

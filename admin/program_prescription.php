<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/program_notifications.php';
require_once __DIR__ . '/../includes/gp_clinical_safety.php';

require_once __DIR__ . '/../includes/gp_prescription_pdf.php';
header('Cache-Control: private, no-store');
if (requireProgramAccess($pdo) !== 'gp') {
    http_response_code(403);
    exit('Doctor access is required.');
}
$doctorId = (int) $_SESSION['user_id'];
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
try {
    $stmt = $pdo->prepare(
        "SELECT encounter.request_id, encounter.doctor_id, encounter.patient_name, encounter.birth_date, encounter.doctor_name,
                encounter.registration_number, encounter.prescription, encounter.created_at, encounter.follow_up, patient.patient_number,
                safety.prescription_reviewed,
                profile.verified_at IS NOT NULL AND profile.registration_number = encounter.registration_number AS verified
         FROM tmth_gp_encounters AS encounter
         JOIN tmth_program_requests AS request ON request.id = encounter.request_id
         LEFT JOIN tmth_gp_patient_requests link_patient ON link_patient.request_id = encounter.request_id
         LEFT JOIN tmth_gp_patients patient ON patient.id = link_patient.patient_id
         LEFT JOIN tmth_gp_encounter_safety AS safety ON safety.encounter_id = encounter.id
         LEFT JOIN tmth_gp_doctor_profiles AS profile ON profile.user_id = encounter.doctor_id
         WHERE encounter.id = ? AND encounter.doctor_id = ? AND request.program = 'gp'
           AND encounter.prescription IS NOT NULL"
    );
    $stmt->execute([$id ?: 0, $doctorId]);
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
$canEmail = (bool) $record['prescription_reviewed'] && (bool) $record['verified'];
$emailError = '';
$email = '';
$pdfSent = ($_SESSION['gp_pdf_sent'] ?? null) === $id;
if ($pdfSent) unset($_SESSION['gp_pdf_sent']);
$deliveryCode = null;
$_SESSION['gp_prescription_email_seed'] ??= bin2hex(random_bytes(32));
$emailToken = hash_hmac('sha256', (string) $id, $_SESSION['gp_prescription_email_seed']);

try {
    gpAudit($pdo, $doctorId, 'prescription_view', (int) $record['request_id'], $id);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($emailToken, (string) filter_input(INPUT_POST, 'token'))) {
            http_response_code(403);
            exit('This prescription cannot be shared. Reopen the saved prescription and check your verified profile.');
        }

        if (filter_input(INPUT_POST, 'action') === 'revoke') {
            $pdo->beginTransaction();
            $revoke = $pdo->prepare('DELETE FROM tmth_gp_prescription_shares WHERE encounter_id = ?');
            $revoke->execute([$id]);
            gpAudit($pdo, $doctorId, 'prescription_link_revoked', (int) $record['request_id'], $id);
            $pdo->commit();
            unset($_SESSION['gp_prescription_share_code']);
            $_SESSION['gp_prescription_revoked'] = $id;
            header('Location: program_prescription.php?id=' . $id . '#prescription-email', true, 303);
            exit;
        }
        if (!$canEmail) {
            http_response_code(403);
            exit('A verified prescriber profile and a reviewed prescription are required to share a prescription.');
        }

        if (filter_input(INPUT_POST, 'action') === 'download') {
            try {
                $bytes = gpPrescriptionPdf($record, $id);
                gpAudit($pdo, $doctorId, 'prescription_pdf_download', (int) $record['request_id'], $id);
                header('Content-Type: application/pdf');
                header('Content-Disposition: attachment; filename="TMTH-Prescription.pdf"');
                echo $bytes;
                exit;
            } catch (Throwable $e) {
                http_response_code(503);
                exit('Could not prepare the PDF. Use the print option or contact support.');
            }
        }
        $attach = filter_input(INPUT_POST, 'action') === 'pdf';
        $email = trim((string) filter_input(INPUT_POST, 'email'));
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || ($attach && (!gpPdfReady() || filter_input(INPUT_POST, 'confirm_pdf') !== 'yes'))
            || filter_input(INPUT_POST, 'consent') !== 'yes') {
            http_response_code(422);
            $emailError = 'Confirm the recipient address and consent for the selected delivery method.';
        } else {
            $token = bin2hex(random_bytes(32));
            $code = strtoupper(bin2hex(random_bytes(6)));
            $pdo->beginTransaction();
            $profile = $pdo->prepare('SELECT 1 FROM tmth_gp_doctor_profiles
                WHERE user_id = ? AND verified_at IS NOT NULL AND registration_number = ? FOR UPDATE');
            $profile->execute([$doctorId, $record['registration_number']]);
            if (!$profile->fetchColumn()) {
                $pdo->rollBack();
                http_response_code(403);
                exit('The verified prescriber profile is no longer active.');
            }
            if ($attach) {
                $pdo->commit();
                try {
                    $bytes = gpPrescriptionPdf($record, $id);
                    gpAudit($pdo, $doctorId, 'prescription_pdf_attempt', (int) $record['request_id'], $id);
                    $accepted = sendTmthEmail(tmthMailConfig(), $email, 'Private document from TMTH',
                        'Your requested document is attached. Please keep it private.', null, $bytes);
                } catch (Throwable $e) {
                    $accepted = false;
                }
                if ($accepted) {
                    $_SESSION['gp_prescription_email_seed'] = bin2hex(random_bytes(32));
                    $_SESSION['gp_pdf_sent'] = $id;
                    gpAudit($pdo, $doctorId, 'prescription_pdf_sent', (int) $record['request_id'], $id);
                    header('Location: program_prescription.php?id=' . $id . '#prescription-email', true, 303);
                    exit;
                }
                $emailError = 'PDF delivery could not be confirmed. Check with the recipient before retrying.';
            } else {
                $share = $pdo->prepare('INSERT INTO tmth_gp_prescription_shares (encounter_id, token_hash, code_hash)
                    VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE token_hash = VALUES(token_hash),
                    code_hash = VALUES(code_hash), sent_at = CURRENT_TIMESTAMP, attempts = 0, used_at = NULL');
                $share->execute([$id, hash('sha256', $token), hash('sha256', $code)]);
                $link = 'https://tmth.online/gp-prescription-access.php?token=' . $token;
                $sent = sendTmthEmail(tmthMailConfig(), $email, 'Your TMTH prescription link',
                    "Open this link within 48 hours and enter the access code your doctor gave you separately.\n\n" . $link);
                if ($sent) {
                    gpAudit($pdo, $doctorId, 'prescription_link_sent', (int) $record['request_id'], $id);
                    $pdo->commit();
                    $_SESSION['gp_prescription_email_seed'] = bin2hex(random_bytes(32));
                    $_SESSION['gp_prescription_share_code'] = ['id' => $id, 'code' => $code];
                    header('Location: program_prescription.php?id=' . $id . '#prescription-email', true, 303);
                    exit;
                }
                $pdo->rollBack();
                $emailError = 'The mail server did not confirm sending. Check before trying again.';
            }
        }
    }

    $shareLookup = $pdo->prepare('SELECT 1 FROM tmth_gp_prescription_shares WHERE encounter_id = ?
        AND used_at IS NULL AND attempts < 5 AND sent_at >= CURRENT_TIMESTAMP - INTERVAL 48 HOUR');
    $shareLookup->execute([$id]);
    $hasLink = (bool) $shareLookup->fetchColumn();
    $revoked = ($_SESSION['gp_prescription_revoked'] ?? null) === $id;
    if ($revoked) {
        unset($_SESSION['gp_prescription_revoked']);
    }

    $result = $_SESSION['gp_prescription_share_code'] ?? null;
    if ($canEmail && ($result['id'] ?? null) === $id) {
        unset($_SESSION['gp_prescription_share_code']);
        $deliveryCode = $result['code'];
    }
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('TMTH GP prescription access unavailable');
    http_response_code(503);
    exit('Prescription access temporarily unavailable.');
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>TMTH GP prescription</title>
    <link rel="stylesheet" href="../assets/css/program-staff.css?v=gp3">
    <link rel="stylesheet" href="../assets/css/gp-document.css?v=1">
    <link rel="stylesheet" href="../assets/css/gp-rx.css?v=1">
    <script defer src="../assets/js/gp-document.js"></script>
</head>
<body class="gp-document">
<main class="wrap">
    <section class="screen-only rx-start">
        <small>GENERAL PRACTICE &nbsp; / &nbsp; 03</small>
        <h2>Saved prescription · RX-<?= str_pad((string)$id, 6, '0', STR_PAD_LEFT) ?></h2>
        <p>Review the patient copy below. Saving does not send an email.</p>
        <?php if ($canEmail): ?>
            <div class="rx-links">
                <?php if (gpPdfReady()): ?><a href="#rx-download">Download PDF</a><a href="#rx-attachment">Email PDF</a><?php endif; ?>
                <a href="#rx-link">Send secure link</a>
            </div>
        <?php else: ?>
            <p>Delivery requires a reviewed prescription and the matching verified prescriber profile.</p>
        <?php endif; ?>
    </section>
    <div class="screen-only gp-doc-actions">
        <a href="program_case.php?id=<?= (int) $record['request_id'] ?>">Consultation history</a>
        <button type="button" data-print-document>Print prescription</button>
        <a href="gp_letter.php?visit=<?= (int) $id ?>">Write recommendation letter</a>
    </div>
    <?= gpDocument($record, (int) $id) ?>
    <?php if ($canEmail || $hasLink || $revoked): ?>
        <section class="screen-only prescription-email" id="prescription-email">
            <h2>Send prescription</h2>
            <?php if ($emailError): ?><p class="notice error" role="alert"><?= programEscape($emailError) ?></p><?php endif; ?>
            <?php if ($revoked): ?><p class="notice" role="status">The previous link has been revoked.</p><?php endif; ?>
            <?php if ($canEmail): ?>
            <?php if ($pdfSent): ?><p role="status" class="notice">The mail server accepted the PDF email.</p><?php endif; ?>
            <?php if (gpPdfReady()): ?>
            <form id="rx-download" method="post">
                <input type="hidden" name="token" value="<?= programEscape($emailToken) ?>">
                <button type="submit" name="action" value="download">Download PDF for review</button>
            </form>
            <details id="rx-attachment" open>
                <summary style="cursor:pointer;padding:1rem 0"><strong>Email a PDF attachment</strong></summary>
                <form method="post" class="workflow-form" action="program_prescription.php?id=<?= (int) $id ?>#prescription-email">
                    <input type="hidden" name="token" value="<?= programEscape($emailToken) ?>">
                    <input type="hidden" name="action" value="pdf">
                    <label>Patient or authorised recipient
                        <input type="email" name="email" autocomplete="off" maxlength="254" required
                            value="<?= programEscape(!empty($attach) ? $email : '') ?>" placeholder="Type an email address">
                    </label>
                    <p class="notice">The attached PDF is unencrypted. Anyone with a copy can read it. It cannot be revoked. Use the secure link below for one-time access.</p>
                    <label class="email-consent"><input type="checkbox" name="confirm_pdf" value="yes" required>
                        I reviewed the PDF and verified this recipient’s address with the patient.</label>
                    <label class="email-consent"><input type="checkbox" name="consent" value="yes" required>
                        The patient authorised this recipient and agreed to an unencrypted PDF by email.</label>
                    <button type="submit">Send PDF attachment</button>
                </form>
            </details>
            <?php else: ?><p>PDF export is unavailable. You can print or send a secure link.</p><?php endif; ?>
            <h3 id="rx-link">One-time secure link</h3>
            <p>The link expires after 48 hours and can be opened once. Sending a new link replaces the previous one.</p>
            <?php if ($deliveryCode): ?>
                <p class="notice" role="status">The mail server accepted the link. Give the verified patient this access code separately, in person or by phone: <strong><?= programEscape($deliveryCode) ?></strong></p>
            <?php endif; ?>
            <form class="workflow-form" method="post" action="program_prescription.php?id=<?= (int) $id ?>#prescription-email">
                <input type="hidden" name="token" value="<?= programEscape($emailToken) ?>">
                <label>Patient email address
                    <input type="email" name="email" maxlength="254" required value="<?= programEscape(empty($attach) ? $email : '') ?>">
                </label>
                <label class="email-consent">
                    <input type="checkbox" name="consent" value="yes" required>
                    I confirmed the address with the patient and obtained consent to send a secure link.
                </label>
                <button type="submit">Email secure link</button>
            </form>
            <?php endif; ?>
            <?php if ($hasLink): ?>
                <form method="post" action="program_prescription.php?id=<?= (int) $id ?>#prescription-email">
                    <input type="hidden" name="token" value="<?= programEscape($emailToken) ?>">
                    <button type="submit" name="action" value="revoke">Revoke active link</button>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>
</body>
</html>

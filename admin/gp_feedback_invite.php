<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/program_notifications.php';

$access = requireProgramAccess($pdo);
if ($access !== 'gp') {
    http_response_code(403);
    exit('Doctor access is required.');
}
$isProgrammeAdmin = false;
$pageTitle = 'Request patient feedback';
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$doctorId = (int) $_SESSION['user_id'];
$_SESSION['gp_feedback_csrf'] ??= bin2hex(random_bytes(32));
$email = '';
$error = '';

try {
    $encounter = $pdo->prepare('SELECT request_id, patient_name FROM tmth_gp_encounters WHERE id = ? AND doctor_id = ?');
    $encounter->execute([$id ?: 0, $doctorId]);
    $visit = $encounter->fetch(PDO::FETCH_ASSOC);
    if (!$visit) {
        http_response_code(404);
        exit('Consultation not found.');
    }

    $invitation = $pdo->prepare('SELECT 1 FROM tmth_gp_patient_feedback WHERE encounter_id = ?');
    $invitation->execute([$id]);
    $invited = (bool) $invitation->fetchColumn();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['gp_feedback_csrf'], (string) filter_input(INPUT_POST, 'token'))) {
            http_response_code(403);
            exit('Refresh the page and try again.');
        }
        $email = trim((string) filter_input(INPUT_POST, 'email'));
        if ($invited) {
            header('Location: gp_feedback_invite.php?id=' . $id, true, 303);
            exit;
        }
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || filter_input(INPUT_POST, 'consent') !== 'yes') {
            http_response_code(422);
            $error = 'Enter the confirmed patient email address and confirm consent.';
        } else {
            $token = bin2hex(random_bytes(32));
            $pdo->beginTransaction();
            // Reserve the one invitation for this consultation before contacting SMTP.
            $insert = $pdo->prepare('INSERT INTO tmth_gp_patient_feedback (encounter_id, token_hash) VALUES (?, ?)');
            $insert->execute([$id, hash('sha256', $token)]);
            $link = 'https://tmth.online/gp-feedback.php?token=' . $token;
            $sent = sendTmthEmail(tmthMailConfig(), $email, 'Share feedback with True Man True Help',
                "Please tell us about your recent TMTH visit. Your feedback is optional.\n\n" .
                "This private link accepts one response and expires after 30 days.\n" . $link);
            if ($sent) {
                $pdo->commit();
                header('Location: gp_feedback_invite.php?id=' . $id, true, 303);
                exit;
            }
            $pdo->rollBack();
            $error = 'The mail server did not confirm sending. Check before trying again.';
        }
    }
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($exception->getCode() === '23000' && isset($invitation) && $id) {
        $invitation->execute([$id]);
        if ($invitation->fetchColumn()) {
            header('Location: gp_feedback_invite.php?id=' . $id, true, 303);
            exit;
        }
    }
    error_log('TMTH GP feedback invitation unavailable');
    http_response_code(503);
    exit('Feedback invitations are temporarily unavailable.');
}

require __DIR__ . '/../includes/program_staff_header.php';
?>
<h1>Request patient feedback</h1>
<p><?= programEscape($visit['patient_name']) ?></p>
<?php if ($invited): ?>
    <p class="notice" role="status">A feedback invitation has already been sent for this consultation.</p>
<?php else: ?>
    <p>The email contains a one-time feedback link that expires after 30 days.</p>
    <?php if ($error): ?><p class="notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
    <form class="workflow-form" method="post" action="gp_feedback_invite.php?id=<?= (int) $id ?>">
        <input type="hidden" name="token" value="<?= programEscape($_SESSION['gp_feedback_csrf']) ?>">
        <label>Patient email address
            <input type="email" name="email" maxlength="254" required value="<?= programEscape($email) ?>">
        </label>
        <label class="gp-create-id">
            <input type="checkbox" name="consent" value="yes" required>
            I checked the address with the patient and confirmed consent to send the feedback link.
        </label>
        <button type="submit">Send feedback invitation</button>
    </form>
<?php endif; ?>
<p><a href="program_case.php?id=<?= (int) $visit['request_id'] ?>">Back to consultation history</a></p>
</main>
</body>
</html>

<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/program_workflow.php';
require_once __DIR__ . '/../includes/gp_patients.php';

$access = requireProgramAccess($pdo);
$isProgrammeAdmin = $access === 'admin';
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$error = '';
$records = [];
$application = null;
$values = [];
$decisions = [
    'under_review' => 'Under review', 'waitlisted' => 'Waitlisted',
    'accepted' => 'Accepted', 'declined' => 'Declined', 'completed' => 'Completed',
];

try {
    $stmt = $pdo->prepare('SELECT program, applicant_name, phone FROM tmth_program_requests WHERE id = ?');
    $stmt->execute([$id ?: 0]);
    $request = $stmt->fetch(PDO::FETCH_ASSOC);
    $gp = $request && $request['program'] === 'gp';
    if (!$request || ($gp ? $access !== 'gp' : !in_array($access, ['training', 'admin'], true))) {
        http_response_code(404);
        exit('Record not found.');
    }

    $doctorProfile = null;
    if ($gp) {
        try {
            $profile = $pdo->prepare(
                'SELECT professional_name, registration_number FROM tmth_gp_doctor_profiles
                 WHERE user_id = ? AND verified_at IS NOT NULL AND registration_number IS NOT NULL'
            );
            $profile->execute([$_SESSION['user_id']]);
            $doctorProfile = $profile->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (PDOException $exception) {
            // Existing installs can still record consultations before applying the profile migration.
            if ($exception->getCode() !== '42S02') throw $exception;
        }
    }

    $patient = $gp ? gpPatientForRequest($pdo, $id) : null;
    $patientNumber = '';
    $registerPatient = false;
    $fields = $gp ? [
        'patient_name' => ['Patient name', 100, true, 'text'],
        'birth_date' => ['Date of birth', 10, false, 'date'],
        'history' => ['Symptoms, relevant history and allergies', 4000, false, 'textarea'],
        'assessment' => ['Working diagnosis and clinical assessment', 4000, true, 'textarea'],
        'recommendations' => ['Recommendations and referrals', 4000, true, 'textarea'],
        'prescription' => ['Prescription (medicine, strength, dose, route, frequency and duration)', 4000, false, 'textarea'],
        'registration_number' => ['Doctor registration number (required for prescriptions)', 60, false, 'text'],
        'follow_up' => ['Follow-up date', 10, false, 'date'],
    ] : [
        'batch' => ['Batch or enrolment reference', 120, false, 'text'],
        'notes' => ['Review notes', 4000, false, 'textarea'],
    ];
    $values = $gp ? [
        'patient_name' => $patient['full_name'] ?? $request['applicant_name'],
        'birth_date' => $patient['birth_date'] ?? '',
        'registration_number' => $doctorProfile['registration_number'] ?? '',
    ] : [];
    $decision = '';
    $_SESSION['tmth_case_token'] ??= bin2hex(random_bytes(32));
    $token = $_SESSION['tmth_case_token'];
    $nonce = bin2hex(random_bytes(16));

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $provided = (string) filter_input(INPUT_POST, 'token');
        $nonce = (string) filter_input(INPUT_POST, 'nonce');
        if (!hash_equals($token, $provided) || !preg_match('/\A[a-f0-9]{32}\z/', $nonce)) {
            http_response_code(403);
            exit('Refresh the page and try again.');
        }
        $submissionKey = hash_hmac('sha256', $id . ':' . $nonce, $token);
        try {
            foreach ($fields as $key => $spec) {
                $values[$key] = trim((string) filter_input(INPUT_POST, $key));
            }
            $data = workflowFields($fields);
            if ($gp) {
                if ($doctorProfile) {
                    $data['registration_number'] = $doctorProfile['registration_number'];
                    $values['registration_number'] = $data['registration_number'];
                }
                if (!workflowDate($data['birth_date']) || !workflowDate($data['follow_up']) ||
                    ($data['prescription'] !== null && $data['registration_number'] === null)) {
                    throw new InvalidArgumentException('Dates or doctor registration number');
                }
                $patientNumber = trim((string) filter_input(INPUT_POST, 'patient_number'));
                $registerPatient = filter_input(INPUT_POST, 'register_patient') === 'yes';
                $pdo->beginTransaction();
                $lock = $pdo->prepare('SELECT id FROM tmth_program_requests WHERE id = ? FOR UPDATE');
                $lock->execute([$id]);
                $lock->fetchColumn();
                $prior = $pdo->prepare('SELECT id FROM tmth_gp_encounters WHERE submission_key = ?');
                $prior->execute([$submissionKey]);
                if ($prior->fetchColumn()) {
                    $pdo->commit();
                    header('Location: program_case.php?id=' . $id, true, 303);
                    exit;
                }
                gpLinkPatient($pdo, $id, $data, $patientNumber, $registerPatient, $request['phone']);
                $doctorName = $doctorProfile['professional_name'] ?? null;
                if ($doctorName === null) {
                    $doctor = $pdo->prepare('SELECT name FROM users WHERE id = ?');
                    $doctor->execute([$_SESSION['user_id']]);
                    $doctorName = $doctor->fetchColumn();
                }
                $stmt = $pdo->prepare(
                    'INSERT INTO tmth_gp_encounters
                     (request_id, doctor_id, doctor_name, patient_name, birth_date, history, assessment,
                      recommendations, prescription, registration_number, follow_up, submission_key)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id'
                );
                $stmt->execute([$id, $_SESSION['user_id'], $doctorName, ...array_values($data), $submissionKey]);
                $pdo->commit();
            } else {
                $decision = (string) filter_input(INPUT_POST, 'decision');
                if (!isset($decisions[$decision]) ||
                    (in_array($decision, ['accepted', 'completed'], true) && $data['batch'] === null)) {
                    throw new InvalidArgumentException('Decision or batch');
                }
                $stmt = $pdo->prepare(
                    'INSERT INTO tmth_training_reviews
                     (request_id, reviewer_id, decision, batch, notes, submission_key)
                     VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id'
                );
                $stmt->execute([$id, $_SESSION['user_id'], $decision, $data['batch'], $data['notes'], $submissionKey]);
            }
            $_SESSION['tmth_case_saved'] = $id;
            header('Location: program_case.php?id=' . $id, true, 303);
            exit;
        } catch (InvalidArgumentException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            http_response_code(422);
            $error = 'Check the following field: ' . $exception->getMessage();
        }
    }

    if (!$gp) {
        $stmt = $pdo->prepare(
            'SELECT email, locality, education, experience, availability, motivation
             FROM tmth_training_applications WHERE request_id = ?'
        );
        $stmt->execute([$id]);
        $application = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    $before = filter_input(INPUT_GET, 'before', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $table = $gp ? 'tmth_gp_encounters' : 'tmth_training_reviews';
    $stmt = $pdo->prepare("SELECT * FROM $table WHERE request_id = ?" .
        ($before ? ' AND id < ?' : '') . ' ORDER BY id DESC LIMIT 51');
    $stmt->execute($before ? [$id, $before] : [$id]);
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('TMTH programme record unavailable');
    http_response_code(503);
    exit('Programme records are temporarily unavailable.');
}

$pageTitle = $gp ? 'Patient consultations' : 'Training application';
$saved = ($_SESSION['tmth_case_saved'] ?? null) === $id;
if ($saved) {
    unset($_SESSION['tmth_case_saved']);
}
include __DIR__ . '/../includes/program_staff_header.php';
?>
<h1><?= programEscape($pageTitle) ?></h1>
<p><?= programEscape($request['applicant_name']) ?> · <?= programEscape($request['phone']) ?></p>
<?php if ($saved): ?><p class="notice" role="status">Record saved.</p><?php endif; ?>
<?php if ($error !== ''): ?><p class="notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
<?php if (!$gp): ?>
    <h2>Application details</h2>
    <?php if ($application): ?>
        <dl>
            <?php foreach (['email' => 'Email', 'locality' => 'Area', 'education' => 'Education',
                'experience' => 'Computer experience', 'availability' => 'Availability', 'motivation' => 'Learning goals'] as $key => $label): ?>
                <dt><?= $label ?></dt><dd><?= programEscape($application[$key] ?? '—') ?></dd>
            <?php endforeach; ?>
        </dl>
    <?php else: ?>
        <p>This application was received using the original contact form.</p>
    <?php endif; ?>
<?php endif; ?>
<?php if ($patient): ?>
    <section class="gp-id-panel" aria-labelledby="patient-id-title">
        <div id="patient-card">
            <h2 id="patient-id-title">TMTH Patient ID</h2>
            <p class="gp-id-number"><?= programEscape($patient['patient_number']) ?></p>
            <?= gpBarcode($patient['patient_number']) ?>
        </div>
        <div class="gp-id-actions screen-only">
            <button type="button" data-print-patient>Print ID card</button>
            <a href="gp_patient.php?patient=<?= programEscape($patient['patient_number']) ?>">Open full patient history</a>
        </div>
    </section>
<?php endif; ?>
<h2><?= $gp ? 'Record consultation' : 'Record application decision' ?></h2>
<form method="post" class="workflow-form">
    <input type="hidden" name="token" value="<?= $token ?>">
    <input type="hidden" name="nonce" value="<?= $nonce ?>">
    <?php if ($gp && !$patient): ?>
        <fieldset class="gp-id-panel">
            <legend>Patient identity</legend>
            <p><strong>New patient?</strong> Select First visit and save the consultation. The Patient ID and printable barcode will appear above this form.</p>
            <label class="gp-create-id">
                <input type="checkbox" name="register_patient" value="yes" <?= $registerPatient ? 'checked' : '' ?>>
                First visit: issue a permanent Patient ID
            </label>
            <p><strong>Returning patient?</strong> Enter the ID from their card and verify their name and recorded date of birth.</p>
            <label for="gp-patient-number">Existing Patient ID</label>
            <div class="gp-id-actions">
                <input id="gp-patient-number" data-gp-barcode name="patient_number" inputmode="numeric" pattern="[1-9][0-9]{11}" maxlength="12" value="<?= programEscape($patientNumber) ?>" autocomplete="off" placeholder="12 digits">
                <button type="button" data-focus-scanner hidden>Scan patient card</button>
            </div>
            <p class="gp-scan-status" data-scan-status aria-live="polite">Use a USB or Bluetooth barcode reader, or type the 12-digit ID.</p>
        </fieldset>
    <?php endif; ?>
    <?php if (!$gp): ?>
        <label>Decision
            <select name="decision" required>
                <option value="">Choose a decision</option>
                <?php foreach ($decisions as $key => $label): ?>
                    <option value="<?= $key ?>" <?= $decision === $key ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    <?php endif; ?>
    <?php foreach ($fields as $key => $field): ?>
        <?php if ($gp && $key === 'history') require __DIR__ . '/../includes/gp_symptom_fields.php'; ?>
        <?php if ($gp && $key === 'prescription') require __DIR__ . '/../includes/gp_medicine_fields.php'; ?>
        <?php if ($key === 'registration_number' && $doctorProfile): ?>
            <label>BMDC registration number (verified profile)
                <input name="registration_number" value="<?= programEscape($values[$key]) ?>" readonly>
            </label>
        <?php else: ?>
            <?php workflowFieldInputs([$key => $field], $values); ?>
        <?php endif; ?>
    <?php endforeach; ?>
    <button type="submit">Save record</button>
</form>
<?php if (!$gp): ?>
    <p><a href="training_certificate.php?id=<?= (int) $id ?>">Issue or print training certificate</a></p>
<?php endif; ?>
<h2><?= $gp ? 'Consultation history for this request' : 'Application decision history' ?></h2>
<?php if (!$records): ?><p>No records yet.</p><?php endif; ?>
<?php foreach (array_slice($records, 0, 50) as $record): ?>
    <article class="workflow-record">
        <h3><?= programEscape($gp ? $record['doctor_name'] : $decisions[$record['decision']]) ?></h3>
        <p><?= programEscape($record['created_at']) ?></p>
        <dl>
            <?php foreach ($fields as $key => [$label]): ?>
                <?php if ($record[$key] !== null): ?>
                    <dt><?= programEscape($key === 'prescription' ? 'Prescription' : $label) ?></dt><dd><?= nl2br(programEscape($record[$key])) ?></dd>
                <?php endif; ?>
            <?php endforeach; ?>
        </dl>
        <?php if ($gp && (int) $record['doctor_id'] === (int) $_SESSION['user_id']): ?>
            <p><a href="gp_feedback_invite.php?id=<?= (int) $record['id'] ?>">Request patient feedback</a></p>
        <?php endif; ?>
        <?php if ($gp && $record['prescription'] !== null): ?>
            <a href="program_prescription.php?id=<?= (int) $record['id'] ?>">Open prescription</a>
        <?php endif; ?>
    </article>
<?php endforeach; ?>
<?php if (count($records) > 50): ?>
    <a href="?id=<?= $id ?>&amp;before=<?= (int) $records[49]['id'] ?>">Older records</a>
<?php endif; ?>
<?php if ($gp): ?>
    <script src="../assets/js/gp-patient.js?v=2" defer></script>
    <script src="../assets/js/gp-entry.js" defer></script>
<?php endif; ?>
</main>
</body>
</html>

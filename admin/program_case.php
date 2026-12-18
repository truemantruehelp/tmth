<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/program_workflow.php';
require_once __DIR__ . '/../includes/gp_patients.php';
require_once __DIR__ . '/../includes/gp_clinical_safety.php';

$access = requireProgramAccess($pdo);
$isProgrammeAdmin = $access === 'admin';
$doctorId = (int) $_SESSION['user_id'];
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
        header('Cache-Control: private, no-store');
        $profile = $pdo->prepare(
            'SELECT professional_name, registration_number FROM tmth_gp_doctor_profiles
             WHERE user_id = ? AND verified_at IS NOT NULL AND registration_number IS NOT NULL'
        );
        $profile->execute([$doctorId]);
        $doctorProfile = $profile->fetch(PDO::FETCH_ASSOC) ?: null;
        if (trim((string)($doctorProfile['registration_number'] ?? '')) === '') $doctorProfile = null;
        gpAudit($pdo, $doctorId, 'consultation_view', $id);
        $prescriptionTemplates = [];
        $doctorMedicines = [];
        $prescriptionToolsToken = '';
        if ($doctorProfile) {
            $templateQuery = $pdo->prepare('SELECT id, name, content FROM tmth_gp_prescription_templates
                WHERE doctor_id = ? ORDER BY name');
            $templateQuery->execute([$doctorId]);
            $prescriptionTemplates = $templateQuery->fetchAll(PDO::FETCH_ASSOC);

            $medicineQuery = $pdo->prepare('SELECT medicine FROM tmth_gp_doctor_medicines
                WHERE doctor_id = ? ORDER BY medicine');
            $medicineQuery->execute([$doctorId]);
            $doctorMedicines = $medicineQuery->fetchAll(PDO::FETCH_COLUMN);

            $_SESSION['gp_prescription_tools_token'] ??= bin2hex(random_bytes(32));
            $prescriptionToolsToken = $_SESSION['gp_prescription_tools_token'];
        }
    }

    $patient = null;
    $linked = false;
    if ($gp) {
        $linkCheck = $pdo->prepare('SELECT 1 FROM tmth_gp_patient_requests WHERE request_id = ? LIMIT 1');
        $linkCheck->execute([$id]);
        $linked = (bool)$linkCheck->fetchColumn();
        $ownVisit = $pdo->prepare('SELECT 1 FROM tmth_gp_encounters WHERE request_id = ? AND doctor_id = ? LIMIT 1');
        $ownVisit->execute([$id, $doctorId]);
        if ($ownVisit->fetchColumn()) {
            $patient = gpPatientForRequest($pdo, $id);
        }
    }
    $safetyFields = [
        'allergies' => ['Allergies and reactions (record none known or unknown if applicable)', 2000, true, 'textarea'],
        'current_medicines' => ['Current medicines (record none reported or unknown if applicable)', 2000, true, 'textarea'],
    ];
    $safetyValues = [];
    $identityConfirmed = false;
    $consentConfirmed = false;
    $prescriptionReviewed = false;
    $patientNumber = '';
    $registerPatient = false;
    $fields = $gp ? [
        'patient_name' => ['Patient name', 100, true, 'text'],
        'birth_date' => ['Date of birth', 10, false, 'date'],
        'history' => ['Symptoms and relevant history', 4000, false, 'textarea'],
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
        if ($gp && filter_input(INPUT_POST, 'action') === 'lookup_patient') {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: private, no-store');
            $number = trim((string)filter_input(INPUT_POST, 'patient_number'));
            $match = false;
            if (!$patient && gpPatientNumber($number)) {
                // Same doctor-history scope as gp_patient.php. Never expose other doctors' patients.
                $lookup = $pdo->prepare('SELECT p.id, p.full_name, p.birth_date
                    FROM tmth_gp_patients p WHERE p.patient_number = ?
                    AND EXISTS (SELECT 1 FROM tmth_gp_patient_requests r
                        JOIN tmth_gp_encounters e ON e.request_id = r.request_id
                        WHERE r.patient_id = p.id AND e.doctor_id = ?)
                    AND NOT EXISTS (SELECT 1 FROM tmth_gp_patient_requests other
                        WHERE other.request_id = ? AND other.patient_id <> p.id)');
                $lookup->execute([$number, $doctorId, $id]);
                $match = $lookup->fetch(PDO::FETCH_ASSOC);
            }
            if (!$match) {
                echo '{"found":false}';
                exit;
            }
            gpAudit($pdo, $doctorId, 'patient_profile_view', $id, null, (int)$match['id']);
            echo json_encode(['found'=>true, 'name'=>$match['full_name'], 'dob'=>$match['birth_date']], JSON_THROW_ON_ERROR);
            exit;
        }
        $submissionKey = hash_hmac('sha256', $id . ':' . $nonce, $token);
        try {
            foreach ($fields as $key => $spec) {
                $values[$key] = trim((string) filter_input(INPUT_POST, $key));
            }
            if ($gp) {
                foreach ($safetyFields as $key => $spec) {
                    $safetyValues[$key] = trim((string) filter_input(INPUT_POST, $key));
                }
                $identityConfirmed = filter_input(INPUT_POST, 'identity_confirmed') === 'yes';
                $consentConfirmed = filter_input(INPUT_POST, 'consent_confirmed') === 'yes';
                $prescriptionReviewed = filter_input(INPUT_POST, 'prescription_reviewed') === 'yes';
                $patientNumber = trim((string) filter_input(INPUT_POST, 'patient_number'));
                $registerPatient = filter_input(INPUT_POST, 'register_patient') === 'yes';
            }
            if ($gp && !$patient) {
                if ($registerPatient && $patientNumber !== '') {
                    throw new InvalidArgumentException('For a returning patient, untick First visit and keep their existing ID.');
                }
                if (!$registerPatient && !gpPatientNumber($patientNumber)) {
                    throw new InvalidArgumentException('Enter a valid 12-digit Patient ID or choose First visit for a new patient.');
                }
            }
            $data = workflowFields($fields);
            if ($gp) {
                $safety = workflowFields($safetyFields);
                if (!$identityConfirmed || !$consentConfirmed) {
                    throw new InvalidArgumentException('Patient identity and consent must be confirmed');
                }
                if (!workflowDate($data['birth_date']) || !workflowDate($data['follow_up'])) {
                    throw new InvalidArgumentException('Date of birth or follow-up date');
                }
                if (filter_input(INPUT_POST, 'next') === 'share' && trim((string) $data['prescription']) === '') {
                    throw new InvalidArgumentException('Enter a prescription before using Save & open prescription');
                }
                if ($data['prescription'] !== null && !$prescriptionReviewed) {
                    throw new InvalidArgumentException('Review the prescription before issuing it');
                }
                $data['registration_number'] = $doctorProfile['registration_number'] ?? null;
                $pdo->beginTransaction();
                $lock = $pdo->prepare('SELECT id FROM tmth_program_requests WHERE id = ? FOR UPDATE');
                $lock->execute([$id]);
                $lock->fetchColumn();
                $prior = $pdo->prepare('SELECT id, prescription FROM tmth_gp_encounters WHERE submission_key = ? AND doctor_id = ? AND request_id = ?');
                $prior->execute([$submissionKey, $doctorId, $id]);
                if ($savedVisit = $prior->fetch(PDO::FETCH_ASSOC)) {
                    $pdo->commit();
                    $destination = $savedVisit['prescription'] !== null
                        ? 'program_prescription.php?id=' . (int)$savedVisit['id']
                        : 'program_case.php?id=' . $id;
                    header('Location: ' . $destination, true, 303);
                    exit;
                }
                if ($linked && $registerPatient) {
                    throw new InvalidArgumentException('This appointment already has a patient. Confirm the existing card or open a different request.');
                }
                if ($data['prescription'] !== null) {
                    $profile = $pdo->prepare(
                        'SELECT professional_name, registration_number FROM tmth_gp_doctor_profiles
                         WHERE user_id = ? AND verified_at IS NOT NULL AND registration_number IS NOT NULL FOR UPDATE'
                    );
                    $profile->execute([$doctorId]);
                    $doctorProfile = $profile->fetch(PDO::FETCH_ASSOC) ?: null;
                    if (!$doctorProfile || trim($doctorProfile['registration_number']) === '') {
                        throw new InvalidArgumentException('A verified doctor profile is required to issue a prescription');
                    }
                    $data['registration_number'] = $doctorProfile['registration_number'];
                }
                gpLinkPatient($pdo, $id, $data, $patientNumber, $registerPatient, $request['phone'], $patient !== null);
                $linkedPatient = gpPatientForRequest($pdo, $id);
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
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$id, $_SESSION['user_id'], $doctorName, ...array_values($data), $submissionKey]);
                $encounterId = (int) $pdo->lastInsertId();
                $details = $pdo->prepare('INSERT INTO tmth_gp_encounter_safety
                    (encounter_id, allergies, current_medicines, prescription_reviewed) VALUES (?, ?, ?, ?)');
                $details->execute([$encounterId, $safety['allergies'], $safety['current_medicines'],
                    (int) ($data['prescription'] !== null)]);
                gpAudit($pdo, $doctorId, 'consultation_saved', $id, $encounterId, (int) $linkedPatient['id']);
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
            if ($gp && $data['prescription'] !== null) {
                header('Location: program_prescription.php?id=' . $encounterId, true, 303);
                exit;
            }
            $_SESSION['tmth_case_saved'] = $id;
            header('Location: program_case.php?id=' . $id, true, 303);
            exit;
        } catch (InvalidArgumentException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            http_response_code(422);
            if ($gp) {
                $identityConfirmed = $consentConfirmed = $prescriptionReviewed = false;
                if ($patient) {
                    $values['patient_name'] = $patient['full_name'];
                    if ($patient['birth_date']) $values['birth_date'] = $patient['birth_date'];
                }
            }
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
    $sql = $gp
        ? 'SELECT e.*, safety.allergies, safety.current_medicines FROM tmth_gp_encounters AS e
           LEFT JOIN tmth_gp_encounter_safety AS safety ON safety.encounter_id = e.id
           WHERE e.request_id = ? AND e.doctor_id = ?'
        : 'SELECT * FROM tmth_training_reviews WHERE request_id = ?';
    $parameters = $gp ? [$id, $doctorId] : [$id];
    if ($before) {
        $sql .= $gp ? ' AND e.id < ?' : ' AND id < ?';
        $parameters[] = $before;
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY id DESC LIMIT 51');
    $stmt->execute($parameters);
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
<?php if ($gp): ?>
<section class="rx-start" id="visit">
    <small>GENERAL PRACTICE &nbsp; / &nbsp; 02 &nbsp; · &nbsp; APPOINTMENT #<?= (int)$id ?></small>
    <h2>Consultation &amp; prescription</h2>
    <?php if ($doctorProfile): ?>
        <p>Confirm patient details and clinical notes. Add medicines or type instructions, then review and save. The saved document opens for printing or email.</p>
        <div class="rx-links"><a href="#rx-entry">Write prescription</a><a href="#rx-review">Review &amp; save</a><a href="#visit-history">Saved visits</a></div>
    <?php else: ?>
        <p>You can save consultation notes. To prescribe, <a href="gp_doctors.php">check your doctor profile and BMDC verification</a>.</p>
    <?php endif; ?>
</section>
<?php else: ?><h2>Record application decision</h2><?php endif; ?>
<form method="post" class="workflow-form">
    <input type="hidden" name="token" value="<?= $token ?>">
    <input type="hidden" name="nonce" value="<?= $nonce ?>">
    <?php if ($gp && $patient): ?>
        <label>Existing Patient ID (linked to this request)
            <input type="text" readonly name="patient_number" value="<?= programEscape((string)$patient['patient_number']) ?>">
        </label>
    <?php endif; ?>
    <?php if ($gp && !$patient): ?>
        <fieldset class="gp-id-panel">
            <legend>Patient identity</legend>
            <?php if ($linked): ?>
                <p>This appointment already has a patient. Verify the existing card, name and recorded date of birth. If the patient is different, open their own appointment.</p>
            <?php else: ?>
            <p><strong>New patient?</strong> Select First visit and save the consultation. The Patient ID and printable barcode will appear above this form.</p>
            <label class="gp-create-id">
                <input type="checkbox" name="register_patient" value="yes" <?= $registerPatient ? 'checked' : '' ?>>
                First visit: issue a permanent Patient ID
            </label>
            <?php endif; ?>
            <p><strong>Returning patient?</strong> Enter the ID from their card and verify their name and recorded date of birth.</p>
            <label for="gp-patient-number">Existing Patient ID</label>
            <div class="gp-id-actions">
                <input id="gp-patient-number" data-gp-barcode name="patient_number" inputmode="numeric" pattern="[1-9][0-9]{11}" maxlength="32" aria-describedby="gp-lookup-status" value="<?= programEscape($patientNumber) ?>" autocomplete="off" placeholder="12 digits">
                <button type="button" data-check-patient hidden>Find patient</button>
                <button type="button" data-focus-scanner hidden>Scan patient card</button>
            </div>
            <p id="gp-lookup-status" class="gp-scan-status" data-scan-status aria-live="polite">Use a USB or Bluetooth barcode reader, or type the 12-digit ID.</p>
        </fieldset>
    <?php endif; ?>
    <?php if ($gp): ?>
        <label class="gp-create-id">
            <input type="checkbox" name="identity_confirmed" value="yes" required <?= $identityConfirmed ? 'checked' : '' ?>>
            I verified that this is the correct patient.
        </label>
        <label class="gp-create-id">
            <input type="checkbox" name="consent_confirmed" value="yes" required <?= $consentConfirmed ? 'checked' : '' ?>>
            I confirmed consent for this consultation and its documentation.
        </label>
        <?php workflowFieldInputs($safetyFields, $safetyValues); ?>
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
        <?php if (in_array($key, ['registration_number', 'prescription'], true) && !$doctorProfile): ?>
            <?php if ($key === 'prescription'): ?><p>Verify your doctor profile before issuing prescriptions.</p><?php endif; ?>
            <?php continue; ?>
        <?php endif; ?>
        <?php if ($gp && $key === 'prescription'): ?>
            <div id="rx-entry" class="rx-tip">Use <strong>+ Add medicine</strong> for each item, or <a href="#rx-text">type the prescription directly</a>. Only the final text below is saved.</div>
            <?php require __DIR__ . '/../includes/gp_medicine_fields.php'; ?>
            <span id="rx-text"></span>
        <?php endif; ?>
        <?php if ($key === 'registration_number' && $doctorProfile): ?>
            <label>BMDC registration number (verified profile)
                <input name="registration_number" value="<?= programEscape($values[$key]) ?>" readonly>
            </label>
        <?php else: ?>
            <?php if ($gp && $patient && ($key === 'patient_name' || ($key === 'birth_date' && $patient['birth_date']))): ?>
                <label><?= programEscape($field[0]) ?> (linked record)
                    <input type="<?= programEscape($field[3]) ?>" readonly name="<?= programEscape($key) ?>" value="<?= programEscape($values[$key]) ?>">
                </label>
            <?php else: ?>
                <?php workflowFieldInputs([$key => $field], $values); ?>
            <?php endif; ?>
        <?php endif; ?>
    <?php endforeach; ?>
    <?php if ($gp && $doctorProfile): ?>
        <section id="rx-review" class="rx-start">
            <h3>Review before saving</h3>
            <div data-rx-summary hidden><strong></strong><div class="rx-copy"></div></div>
            <p>Check patient identity, allergies, current medicines, all medication instructions and follow-up. Email requires a separate action after saving.</p>
        </section>
        <label class="gp-create-id">
            <input type="checkbox" name="prescription_reviewed" value="yes" <?= $prescriptionReviewed ? 'checked' : '' ?>>
            If issuing a prescription, I reviewed the patient, allergies, current medicines and all medication instructions.
        </label>
    <?php endif; ?>
    <div class="gp-template-actions">
        <button type="submit" data-visit-save><?= $gp ? 'Save consultation' : 'Save record' ?></button>
        <?php if ($gp && $doctorProfile): ?>
            <button type="submit" name="next" value="share">Save &amp; open prescription</button>
        <?php endif; ?>
    </div>
</form>
<?php if (!$gp): ?>
    <p><a href="training_certificate.php?id=<?= (int) $id ?>">Issue or print training certificate</a></p>
<?php endif; ?>
<h2 id="visit-history"><?= $gp ? 'Consultation history for this request' : 'Application decision history' ?></h2>
<?php if (!$records): ?><p>No records yet.</p><?php endif; ?>
<?php foreach (array_slice($records, 0, 50) as $record): ?>
    <article class="workflow-record">
        <h3><?= programEscape($gp ? $record['doctor_name'] : $decisions[$record['decision']]) ?></h3>
        <p><?= programEscape($record['created_at']) ?></p>
        <dl>
            <?php foreach (($gp ? $fields + $safetyFields : $fields) as $key => [$label]): ?>
                <?php if ($record[$key] !== null): ?>
                    <dt><?= programEscape($key === 'prescription' ? 'Prescription' : $label) ?></dt><dd><?= nl2br(programEscape($record[$key])) ?></dd>
                <?php endif; ?>
            <?php endforeach; ?>
        </dl>
        <?php if ($gp): ?>
            <p><a href="gp_letter.php?visit=<?= (int) $record['id'] ?>">Recommendation letters · any institution</a></p>
            <p><a href="gp_referrals.php?visit=<?= (int) $record['id'] ?>">Government hospital referral</a></p>
            <p><a href="gp_addendum.php?id=<?= (int) $record['id'] ?>">View or add a clinical correction</a></p>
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
    <script src="../assets/js/gp-patient.js?v=linked2" defer></script>
    <script src="../assets/js/gp-entry.js?v=87" defer></script>
    <?php if ($doctorProfile): ?><script src="../assets/js/gp-prescription-tools.js?v=80" defer></script><?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>

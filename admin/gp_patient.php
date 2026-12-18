<?php
require_once '../includes/config.php';
require_once '../includes/program_access.php';
require_once '../includes/gp_patients.php';
require_once '../includes/gp_clinical_safety.php';

$access = requireProgramAccess($pdo);
if ($access !== 'gp') {
    http_response_code(403);
    exit('GP staff access is required.');
}

$isProgrammeAdmin = false;
$pageTitle = 'Patient lookup';
$number = trim((string) filter_input(INPUT_GET, 'patient'));
$before = filter_input(INPUT_GET, 'before', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$patient = null;
$records = [];
$error = '';
try {
    if ($number !== '') {
        $doctorId = (int) $_SESSION['user_id'];
        if (gpPatientNumber($number)) {
            $profile = $pdo->prepare('SELECT patient.* FROM tmth_gp_patients AS patient
                WHERE patient.patient_number = ? AND EXISTS (
                    SELECT 1 FROM tmth_gp_patient_requests AS link
                    JOIN tmth_gp_encounters AS encounter ON encounter.request_id = link.request_id
                    WHERE link.patient_id = patient.id AND encounter.doctor_id = ?
                )');
            $profile->execute([$number, $doctorId]);
            $patient = $profile->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if (!$patient) {
            http_response_code(404);
            $error = 'No matching patient in your consultation history. For a new visit, use the appointment queue.';
        } else {
            gpAudit($pdo, $doctorId, 'patient_profile_view', null, null, (int) $patient['id']);
            $pageTitle = 'Patient profile';
            $sql = 'SELECT e.*, safety.allergies, safety.current_medicines FROM tmth_gp_encounters e
                LEFT JOIN tmth_gp_encounter_safety safety ON safety.encounter_id = e.id
                JOIN tmth_gp_patient_requests r ON e.request_id = r.request_id
                WHERE r.patient_id = ? AND e.doctor_id = ?' . ($before ? ' AND e.id < ?' : '') . ' ORDER BY e.id DESC LIMIT 51';
            $statement = $pdo->prepare($sql);
            $statement->execute($before ? [$patient['id'], $doctorId, $before] : [$patient['id'], $doctorId]);
            $records = $statement->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch (PDOException $exception) {
    error_log('TMTH patient directory query failed');
    http_response_code(503);
    exit('The patient directory is temporarily unavailable.');
}
require '../includes/program_staff_header.php';
?>

<h1><?= programEscape($pageTitle) ?></h1>
<form method="get" class="filters">
    <label>Patient ID <input data-gp-barcode data-lookup name="patient" inputmode="numeric" maxlength="12" pattern="[1-9][0-9]{11}" autocomplete="off" required></label>
    <button type="submit">Find patient</button>
</form>
<p>Type the 12-digit ID or focus the field and scan the card with a USB or Bluetooth barcode reader.</p>
<?php if ($error): ?><p class="notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
<?php if ($patient): ?>
    <section id="patient-card" class="gp-id-panel" aria-label="Patient ID card">
        <h2>TMTH Patient ID</h2>
        <p class="gp-id-number"><?= programEscape($number) ?></p>
        <?= gpBarcode($number) ?>
    </section>
    <p class="screen-only"><button type="button" data-print-patient>Print ID card</button></p>
    <h2><?= programEscape($patient['full_name']) ?></h2>
    <dl>
        <dt>Date of birth</dt><dd><?= programEscape($patient['birth_date'] ?? 'Not recorded') ?></dd>
        <dt>Contact phone at registration</dt><dd><?= programEscape($patient['contact_phone']) ?></dd>
    </dl>
    <h2>Consultation history</h2>
    <?php if (!$records): ?><p>No consultations on this page.</p><?php endif; ?>
    <?php foreach (array_slice($records, 0, 50) as $record): ?>
        <article class="workflow-record">
            <h3><?= programEscape($record['doctor_name']) ?></h3>
            <p><?= programEscape($record['created_at']) ?> · <a href="program_case.php?id=<?= (int) $record['request_id'] ?>">Write prescription · appointment #<?= (int) $record['request_id'] ?></a></p>
            <dl>
                <?php foreach (['history' => 'Symptoms and history', 'allergies' => 'Allergies and reactions',
                    'current_medicines' => 'Current medicines', 'assessment' => 'Clinical assessment',
                    'recommendations' => 'Recommendations and referrals', 'prescription' => 'Prescription',
                    'follow_up' => 'Follow-up date'] as $key => $label): ?>
                    <?php if ($record[$key] !== null): ?>
                        <dt><?= $label ?></dt><dd><?= nl2br(programEscape($record[$key])) ?></dd>
                    <?php endif; ?>
                <?php endforeach; ?>
            </dl>
            <p><a href="gp_addendum.php?id=<?= (int) $record['id'] ?>">View or add a clinical correction</a></p>
            <?php if ($record['prescription'] !== null): ?>
                <a href="program_prescription.php?id=<?= (int) $record['id'] ?>">Open prescription</a>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    <?php if (count($records) > 50): ?>
        <a href="?patient=<?= programEscape($number) ?>&amp;before=<?= (int) $records[49]['id'] ?>">Older consultations</a>
    <?php endif; ?>
<?php endif; ?>
<script src="../assets/js/gp-patient.js?v=2" defer></script>
</main>
</body>
</html>

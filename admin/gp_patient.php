<?php
require_once '../includes/config.php';
require_once '../includes/program_access.php';
require_once '../includes/gp_patients.php';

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
        $patient = gpPatientNumber($number) ? gpFindPatient($pdo, $number) : null;
        if (!$patient) {
            http_response_code(404);
            $error = 'Patient ID not found. Check the patient card and try again.';
        } else {
            $pageTitle = 'Patient profile';
            $sql = 'SELECT e.* FROM tmth_gp_encounters e
                JOIN tmth_gp_patient_requests r ON e.request_id = r.request_id
                WHERE r.patient_id = ?' . ($before ? ' AND e.id < ?' : '') . ' ORDER BY e.id DESC LIMIT 51';
            $statement = $pdo->prepare($sql);
            $statement->execute($before ? [$patient['id'], $before] : [$patient['id']]);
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
<style>@media print { body[data-print-card] main > :not(#patient-card), body[data-print-card] .masthead { display:none!important; } }</style>
<h1><?= programEscape($pageTitle) ?></h1>
<form method="get" class="filters">
    <label>Patient ID <input data-gp-barcode data-lookup name="patient" inputmode="numeric" maxlength="12" pattern="[1-9][0-9]{11}" autocomplete="off" required></label>
    <button type="submit">Find patient</button>
</form>
<p>Type the 12-digit ID or focus the field and scan the card with a USB or Bluetooth barcode reader.</p>
<?php if ($error): ?><p class="notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
<?php if ($patient): ?>
    <section id="patient-card" aria-label="Patient ID card">
        <h2>TMTH Patient ID</h2>
        <p><strong><?= programEscape($number) ?></strong></p>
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
            <p><?= programEscape($record['created_at']) ?> · <a href="program_case.php?id=<?= (int) $record['request_id'] ?>">Open appointment #<?= (int) $record['request_id'] ?></a></p>
            <dl>
                <?php foreach (['history' => 'Symptoms, history and allergies', 'assessment' => 'Clinical assessment',
                    'recommendations' => 'Recommendations and referrals', 'prescription' => 'Prescription',
                    'follow_up' => 'Follow-up date'] as $key => $label): ?>
                    <?php if ($record[$key] !== null): ?>
                        <dt><?= $label ?></dt><dd><?= nl2br(programEscape($record[$key])) ?></dd>
                    <?php endif; ?>
                <?php endforeach; ?>
            </dl>
            <?php if ($record['prescription'] !== null): ?>
                <a href="program_prescription.php?id=<?= (int) $record['id'] ?>">Open printable prescription</a>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    <?php if (count($records) > 50): ?>
        <a href="?patient=<?= programEscape($number) ?>&amp;before=<?= (int) $records[49]['id'] ?>">Older consultations</a>
    <?php endif; ?>
<?php endif; ?>
<script src="../assets/js/gp-patient.js" defer></script>
</main>
</body>
</html>

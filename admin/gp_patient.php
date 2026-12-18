<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/gp_patients.php';
require_once __DIR__ . '/../includes/gp_clinical_safety.php';

$access = requireProgramAccess($pdo);
if ($access !== 'gp') {
    http_response_code(403);
    exit('GP staff access is required.');
}

$isProgrammeAdmin = false;
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
$pageTitle = 'Patient dashboard';
$search = trim((string)filter_input(INPUT_POST, 'search'));
if (!preg_match('/^.{0,100}$/usD', $search)) { http_response_code(400); exit('Invalid search.'); }
$filter = (string)filter_input(INPUT_POST, 'view');
if (!in_array($filter, ['today','upcoming','rx'], true)) $filter = 'all';
$cursor = filter_input(INPUT_POST, 'cursor', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$number = trim((string) filter_input(INPUT_GET, 'patient'));
$before = filter_input(INPUT_GET, 'before', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$patient = null;
$records = [];
$error = '';
try {
    if ($number === '') {
        $doctorId = (int)$_SESSION['user_id'];
        $today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
        // Select one latest visit per patient, scoped before aggregating across appointments.
        $base = ' FROM (SELECT l.patient_id, MAX(v.id) AS latest, COUNT(*) AS visits,
                       COUNT(v.prescription) AS prescriptions
                  FROM tmth_gp_encounters v
                  JOIN tmth_gp_patient_requests l ON l.request_id = v.request_id
                  WHERE v.doctor_id = ? GROUP BY l.patient_id) x
                  JOIN tmth_gp_patients p ON p.id = x.patient_id
                  JOIN tmth_gp_encounters e ON e.id = x.latest AND e.doctor_id = ?';
        $stats = $pdo->prepare('SELECT COUNT(*) AS patients, SUM(x.visits) AS consultations,
            SUM(x.prescriptions) AS prescriptions, SUM(CASE WHEN e.follow_up = ? THEN 1 ELSE 0 END) AS due' . $base);
        $stats->execute([$today, $doctorId, $doctorId]);
        $metrics = $stats->fetch(PDO::FETCH_ASSOC);
        $args = [$doctorId, $doctorId];
        $where = ' WHERE 1=1';
        if ($search !== '') {
            $where .= " AND (p.full_name LIKE ? ESCAPE '!' OR p.patient_number = ?)";
            $args[] = '%' . strtr($search, ['!'=>'!!','%'=>'!%','_'=>'!_']) . '%';
            $args[] = $search;
        }
        if ($filter === 'today' || $filter === 'upcoming') {
            $where .= $filter === 'today' ? ' AND e.follow_up = ?' : ' AND e.follow_up > ?';
            $args[] = $today;
        } elseif ($filter === 'rx') {
            $where .= ' AND x.prescriptions > 0';
        }
        if ($cursor) {
            $where .= ' AND x.latest < ?';
            $args[] = $cursor;
        }
        $list = $pdo->prepare('SELECT p.full_name, p.patient_number, x.latest, x.visits, x.prescriptions,
            e.request_id, e.created_at, e.follow_up, e.prescription IS NOT NULL AS has_rx'
            . $base . $where . ' ORDER BY x.latest DESC LIMIT 21');
        $list->execute($args);
        $patients = $list->fetchAll(PDO::FETCH_ASSOC);
    }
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
require __DIR__ . '/../includes/program_staff_header.php';
?>

<h1><?= programEscape($pageTitle) ?></h1>
<?php if ($number === ''): ?>
    <p>Patients you have seen, grouped by Patient ID. Follow-up dates come from your latest visit with each patient.</p>
    <dl class="doctor-metrics">
        <?php foreach (['patients'=>'My patients','consultations'=>'Linked visits','prescriptions'=>'Prescriptions','due'=>'Follow-ups today'] as $key=>$label): ?>
            <div><dt><?= $label ?></dt><dd><?= number_format((int)$metrics[$key]) ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <form method="post" class="filters" aria-label="Search my patients">
        <label>Name or 12-digit ID <input type="search" name="search" maxlength="100" autocomplete="off" value="<?= programEscape($search) ?>"></label>
        <label>Show <select name="view">
            <?php foreach (['all'=>'All patients','today'=>'Follow-up today','upcoming'=>'Future follow-ups','rx'=>'With prescriptions'] as $key=>$label): ?>
                <option value="<?= $key ?>" <?= $filter === $key ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
        </select></label>
        <button type="submit">Search</button>
        <a href="gp_patient.php">Reset</a>
    </form>
    <div class="doctor-actions"><a href="program_requests.php#start-rx">Start a new appointment</a></div>
    <?php if (!$patients): ?><p class="notice">No matching patients in your consultation history.</p><?php endif; ?>
    <?php foreach (array_slice($patients,0,20) as $row): ?>
        <article class="workflow-record" style="overflow-wrap:anywhere">
            <h2><a href="?patient=<?= programEscape($row['patient_number']) ?>"><?= programEscape($row['full_name']) ?></a></h2>
            <p>Patient ID <strong><?= programEscape($row['patient_number']) ?></strong> · Visits <?= (int)$row['visits'] ?> · Prescriptions <?= (int)$row['prescriptions'] ?></p>
            <p>Latest visit <?= programEscape($row['created_at']) ?> · Follow-up <strong><?= $row['follow_up'] === $today ? 'Today' : programEscape($row['follow_up'] ?? 'Not scheduled') ?></strong></p>
            <div class="doctor-actions">
                <a class="doctor-primary" href="?patient=<?= programEscape($row['patient_number']) ?>">View history</a>
                <a href="program_case.php?id=<?= (int)$row['request_id'] ?>#visit">New consultation</a>
                <?php if ($row['has_rx']): ?><a href="program_prescription.php?id=<?= (int)$row['latest'] ?>">View prescription</a><?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
    <?php if (count($patients)>20 || $cursor): ?>
        <form method="post" class="filters">
            <input type="hidden" name="search" value="<?= programEscape($search) ?>">
            <input type="hidden" name="view" value="<?= programEscape($filter) ?>">
            <?php if ($cursor): ?><button type="submit">Newest patients</button><?php endif; ?>
            <?php if (count($patients)>20): ?><button type="submit" name="cursor" value="<?= (int)$patients[19]['latest'] ?>">Next 20 patients</button><?php endif; ?>
        </form>
    <?php endif; ?>
    <h2>Scan patient card</h2>
<?php else: ?>
    <p><a href="gp_patient.php">← Patient dashboard</a></p>
<?php endif; ?>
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

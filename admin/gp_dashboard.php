<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';

$access = requireProgramAccess($pdo);
if ($access !== 'gp') {
    http_response_code(403);
    exit('Doctor access is required.');
}
$isProgrammeAdmin = false;
$pageTitle = 'Doctor dashboard';
$doctorId = (int) $_SESSION['user_id'];
$timezone = new DateTimeZone('Asia/Dhaka');
$today = new DateTimeImmutable('today', $timezone);
$month = $today->modify('first day of this month');
$monthEnd = $month->modify('+1 month');
$tomorrow = $today->modify('+1 day');
$showMonth = filter_input(INPUT_GET, 'period') === 'month';
$before = filter_input(INPUT_GET, 'before', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

try {
    $doctor = $pdo->prepare('SELECT name FROM users WHERE id = ?');
    $doctor->execute([$doctorId]);
    $doctorName = (string) $doctor->fetchColumn();
    // A legacy unlinked consultation can be viewed by request, but cannot identify a unique patient.
    $stats = $pdo->prepare(
        'SELECT COUNT(CASE WHEN UNIX_TIMESTAMP(e.created_at) >= ? AND UNIX_TIMESTAMP(e.created_at) < ? THEN 1 END) AS today_visits,
                COUNT(DISTINCT CASE WHEN UNIX_TIMESTAMP(e.created_at) >= ? AND UNIX_TIMESTAMP(e.created_at) < ? THEN link.patient_id END) AS today_patients,
                COUNT(*) AS month_visits, COUNT(DISTINCT link.patient_id) AS month_patients,
                COUNT(DISTINCT CASE WHEN EXISTS (
                    SELECT 1 FROM tmth_gp_patient_requests AS prior_link
                    JOIN tmth_gp_encounters AS prior ON prior.request_id = prior_link.request_id
                    WHERE prior_link.patient_id = link.patient_id
                      AND prior.doctor_id = e.doctor_id AND prior.id < e.id
                ) THEN link.patient_id END) AS returning_patients,
                COUNT(CASE WHEN link.patient_id IS NULL THEN 1 END) AS unlinked_visits
         FROM tmth_gp_encounters AS e
         LEFT JOIN tmth_gp_patient_requests AS link ON link.request_id = e.request_id
         WHERE e.doctor_id = ? AND UNIX_TIMESTAMP(e.created_at) >= ? AND UNIX_TIMESTAMP(e.created_at) < ?'
    );
    $dayBounds = [$today->getTimestamp(), $tomorrow->getTimestamp()];
    $monthBounds = [$month->getTimestamp(), $monthEnd->getTimestamp()];
    $stats->execute([...$dayBounds, ...$dayBounds, $doctorId, ...$monthBounds]);
    $totals = $stats->fetch(PDO::FETCH_ASSOC);

    $visits = $pdo->prepare(
        "SELECT e.id, e.request_id, e.patient_name, UNIX_TIMESTAMP(e.created_at) AS recorded_at,
                e.prescription IS NOT NULL AS has_prescription, e.follow_up, patient.patient_number
         FROM tmth_gp_encounters AS e
         LEFT JOIN tmth_gp_patient_requests AS link ON link.request_id = e.request_id
         LEFT JOIN tmth_gp_patients AS patient ON patient.id = link.patient_id
         WHERE e.doctor_id = ? AND UNIX_TIMESTAMP(e.created_at) >= ? AND UNIX_TIMESTAMP(e.created_at) < ?
         AND e.id < ?
         ORDER BY e.id DESC LIMIT 21"
    );
    $visits->execute([$doctorId, ...($showMonth ? $monthBounds : $dayBounds), $before ?: PHP_INT_MAX]);
    $records = $visits->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('TMTH doctor dashboard unavailable');
    http_response_code(503);
    exit('Doctor dashboard temporarily unavailable.');
}

include __DIR__ . '/../includes/program_staff_header.php';
?>
<h1>Doctor dashboard</h1>
<p><?= programEscape($doctorName) ?> · <?= $today->format('j F Y') ?> · Bangladesh time</p>

<section class="doctor-actions" aria-label="Doctor tools">
    <a class="doctor-primary" href="program_requests.php#start-rx">Create prescription</a>
    <a href="program_requests.php">Open GP appointments</a>
    <a href="gp_patient.php">Find a patient by ID or barcode</a>
    <a href="gp_doctors.php">Manage my doctor profile</a>
    <a href="gp_referrals.php">Government hospital referrals</a>
</section>

<section aria-labelledby="doctor-activity">
    <h2 id="doctor-activity">My activity</h2>
    <dl class="doctor-metrics">
        <?php foreach ([
            'today_patients' => 'Patients today',
            'today_visits' => 'Consultations today',
            'month_patients' => 'Patients this month',
            'month_visits' => 'Consultations this month',
            'returning_patients' => 'Returning patients this month',
        ] as $key => $label): ?>
            <div><dt><?= $label ?></dt><dd><?= number_format((int) $totals[$key]) ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <p>Patient totals count each Patient ID once per period. A returning patient had an earlier consultation with you.</p>
    <?php if ((int) $totals['unlinked_visits'] > 0): ?>
        <p><?= number_format((int) $totals['unlinked_visits']) ?> consultation(s) this month have no Patient ID and are counted in consultation totals only.</p>
    <?php endif; ?>
</section>

<section aria-labelledby="doctor-consultations">
    <h2 id="doctor-consultations">My consultations</h2>
    <nav class="pagination doctor-period" aria-label="Consultation period">
        <a href="gp_dashboard.php" <?= $showMonth ? '' : 'aria-current="page"' ?>>Today</a>
        <a href="gp_dashboard.php?period=month" <?= $showMonth ? 'aria-current="page"' : '' ?>>This month</a>
    </nav>
    <?php if (!$records): ?>
        <p>No consultations to show for this period.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table>
                <thead><tr><th scope="col">Patient</th><th scope="col">Consulted</th><th scope="col">Follow-up</th><th scope="col">Actions</th></tr></thead>
                <tbody>
                    <?php foreach (array_slice($records, 0, 20) as $record): ?>
                        <?php $recordedAt = (new DateTimeImmutable('@' . $record['recorded_at']))->setTimezone($timezone); ?>
                        <tr>
                            <td>
                                <?= programEscape($record['patient_name']) ?>
                                <?php if ($record['patient_number']): ?>
                                    <br><a href="gp_patient.php?patient=<?= programEscape($record['patient_number']) ?>"><?= programEscape($record['patient_number']) ?></a>
                                <?php endif; ?>
                            </td>
                            <td><?= $recordedAt->format('j M, g:i a') ?></td>
                            <td><?= programEscape($record['follow_up'] ?? '—') ?></td>
                            <td>
                                <a href="program_case.php?id=<?= (int) $record['request_id'] ?>">New consultation or prescription</a>
                                <?php if ($record['has_prescription']): ?>
                                    <br><a href="program_prescription.php?id=<?= (int) $record['id'] ?>">Open prescription</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (count($records) > 20): ?>
            <a href="?<?= $showMonth ? 'period=month&amp;' : '' ?>before=<?= (int) $records[19]['id'] ?>">Older consultations</a>
        <?php endif; ?>
    <?php endif; ?>
</section>
</main>
</body>
</html>

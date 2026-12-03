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
$isDoctorDashboard = true;
$doctorId = (int) $_SESSION['user_id'];
$timezone = new DateTimeZone('Asia/Dhaka');
$today = new DateTimeImmutable('today', $timezone);
$month = $today->modify('first day of this month');
$monthEnd = $month->modify('+1 month');
$tomorrow = $today->modify('+1 day');
$showMonth = filter_input(INPUT_GET, 'period') === 'month';
$before = filter_input(INPUT_GET, 'before', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

try {
    $doctor = $pdo->prepare('SELECT u.name, p.professional_name, p.registration_number, p.verified_at
        FROM users u LEFT JOIN tmth_gp_doctor_profiles p ON p.user_id = u.id WHERE u.id = ?');
    $doctor->execute([$doctorId]);
    $profile = $doctor->fetch(PDO::FETCH_ASSOC);
    $doctorName = $profile['professional_name'] ?: $profile['name'];
    $profileVerified = $profile['verified_at'] && trim($profile['registration_number'] ?? '') !== '';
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
<div class="gp-workspace">
    <header class="gp-workspace-hero">
        <div>
            <p class="gp-workspace-date"><time datetime="<?= $today->format('Y-m-d') ?>"><?= $today->format('l, j F Y') ?></time> · Bangladesh time</p>
            <h1>Doctor dashboard</h1>
            <p class="gp-workspace-doctor"><?= programEscape($doctorName) ?></p>
            <?php if ($profileVerified): ?>
                <p class="gp-workspace-profile">Verified profile · BMDC <?= programEscape($profile['registration_number']) ?></p>
            <?php else: ?>
                <p class="gp-workspace-profile"><a href="gp_doctors.php">Complete your profile for verification</a></p>
            <?php endif; ?>
        </div>
        <a class="gp-primary-action" href="program_requests.php">Open GP appointments <span aria-hidden="true">→</span></a>
    </header>

    <nav class="gp-quick-links" aria-label="Doctor tools">
        <a href="gp_patient.php"><strong>Find a patient</strong><span>Search by Patient ID or barcode</span></a>
        <a href="gp_referrals.php"><strong>Hospital referrals</strong><span>Find facilities and open referral letters</span></a>
        <a href="gp_followups.php"><strong>Patient follow-ups</strong><span>Review reports, deadlines and handovers</span></a>
        <a href="gp_doctors.php"><strong>My doctor profile</strong><span>Manage professional and registration details</span></a>
    </nav>

    <section class="gp-activity" aria-labelledby="doctor-activity">
        <h2 id="doctor-activity">My activity</h2>
        <div class="gp-activity-grid">
            <?php foreach ([
                'Today' => ['today_patients' => 'Patients', 'today_visits' => 'Consultations'],
                $today->format('F Y') => [
                    'month_patients' => 'Patients', 'month_visits' => 'Consultations', 'returning_patients' => 'Returning patients',
                ],
            ] as $period => $metrics): ?>
                <div class="gp-activity-card">
                    <h3><?= programEscape($period) ?></h3>
                    <dl>
                        <?php foreach ($metrics as $key => $label): ?>
                            <div><dt><?= $label ?></dt><dd><?= number_format((int) $totals[$key]) ?></dd></div>
                        <?php endforeach; ?>
                    </dl>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="gp-activity-note">Patients are counted once per period by Patient ID. Returning patients have an earlier consultation with you.</p>
        <?php if ((int) $totals['unlinked_visits'] > 0): ?>
            <p class="gp-activity-note"><?= number_format((int) $totals['unlinked_visits']) ?> consultation(s) this month have no Patient ID and are counted in consultation totals only.</p>
        <?php endif; ?>
    </section>

    <section class="gp-visit-panel" aria-labelledby="doctor-consultations" id="consultations">
        <header class="gp-visit-header">
            <h2 id="doctor-consultations">My consultations</h2>
            <nav class="gp-period-picker" aria-label="Consultation period">
                <a href="gp_dashboard.php#consultations" <?= $showMonth ? '' : 'aria-current="page"' ?>>Today</a>
                <a href="gp_dashboard.php?period=month#consultations" <?= $showMonth ? 'aria-current="page"' : '' ?>>This month</a>
            </nav>
        </header>
        <?php if (!$records): ?>
            <div class="gp-empty">
                <p>No consultations to show for this period.</p>
                <a href="program_requests.php">Open GP appointments</a>
            </div>
        <?php else: ?>
            <ul class="gp-visit-list">
                <?php foreach (array_slice($records, 0, 20) as $record): ?>
                    <?php $recordedAt = (new DateTimeImmutable('@' . $record['recorded_at']))->setTimezone($timezone); ?>
                    <li>
                        <div class="gp-visit-patient">
                            <strong><?= programEscape($record['patient_name']) ?></strong>
                            <span><?= $recordedAt->format('j M, g:i a') ?></span>
                            <?php if ($record['patient_number']): ?>
                                <a href="gp_patient.php?patient=<?= programEscape($record['patient_number']) ?>">Patient ID <?= programEscape($record['patient_number']) ?></a>
                            <?php endif; ?>
                        </div>
                        <?php if ($record['follow_up']): ?>
                            <p class="gp-visit-followup">Follow-up <time datetime="<?= programEscape($record['follow_up']) ?>"><?= programEscape($record['follow_up']) ?></time></p>
                        <?php endif; ?>
                        <nav class="gp-visit-actions" aria-label="Actions for <?= programEscape($record['patient_name']) ?>">
                            <a href="program_case.php?id=<?= (int) $record['request_id'] ?>">Consultation</a>
                            <?php if ($record['has_prescription']): ?>
                                <a href="program_prescription.php?id=<?= (int) $record['id'] ?>">Prescription</a>
                            <?php endif; ?>
                            <a href="gp_referrals.php?visit=<?= (int) $record['id'] ?>">Hospital referral</a>
                            <a href="gp_followups.php?visit=<?= (int) $record['id'] ?>">Follow-up</a>
                        </nav>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if (count($records) > 20): ?>
                <p class="gp-older"><a href="?<?= $showMonth ? 'period=month&amp;' : '' ?>before=<?= (int) $records[19]['id'] ?>#consultations">Older consultations</a></p>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>
</main>
</body>
</html>

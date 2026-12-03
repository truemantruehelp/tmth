<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/program_workflow.php';
require_once __DIR__ . '/../includes/gp_followup.php';
require_once __DIR__ . '/../includes/gp_clinical_safety.php';

$access = requireProgramAccess($pdo);
if ($access !== 'gp') {
    http_response_code(403);
    exit('Doctor access is required.');
}
$isProgrammeAdmin = false;
$pageTitle = 'Patient follow-ups';
$doctorId = (int) $_SESSION['user_id'];
$today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$visitId = filter_input(INPUT_GET, 'visit', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$referralId = filter_input(INPUT_GET, 'referral', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$older = filter_input(INPUT_GET, 'before', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$view = (string) filter_input(INPUT_GET, 'view');
$views = ['open' => 'Open', 'today' => 'Due today', 'overdue' => 'Overdue', 'closed' => 'Closed'];
$view = isset($views[$view]) ? $view : 'open';
$closedList = $view === 'closed';
$outcomes = gpFollowupOutcomes();
$_SESSION['gp_followup_token'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['gp_followup_token'];
$action = (string) filter_input(INPUT_POST, 'action');
$posted = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($posted && !hash_equals($token, (string) filter_input(INPUT_POST, 'token'))) {
    http_response_code(403);
    exit('Refresh the page and try again.');
}
$error = '';
$task = $source = null;
$reports = $events = $doctors = $items = [];
$owner = false;

try {
    if (!$id && ($visitId || $referralId)) {
        if ($referralId) {
            $select = $pdo->prepare('SELECT e.id, e.request_id, e.patient_name, r.facility_name, r.follow_up_on,
                    r.diagnostic_tests, r.status
                FROM tmth_gp_government_referrals r JOIN tmth_gp_encounters e ON e.id = r.encounter_id
                WHERE r.id = ? AND e.doctor_id = ?');
            $select->execute([$referralId, $doctorId]);
        } else {
            $select = $pdo->prepare('SELECT id, request_id, patient_name, follow_up AS follow_up_on
                FROM tmth_gp_encounters WHERE id = ? AND doctor_id = ?');
            $select->execute([$visitId, $doctorId]);
        }
        $source = $select->fetch(PDO::FETCH_ASSOC);
        if (!$source) {
            http_response_code(404);
            exit('Consultation or referral not found.');
        }
        $existing = $pdo->prepare('SELECT id FROM tmth_gp_followups WHERE task_key = ?');
        $existing->execute([$referralId ? 'referral:' . $referralId : 'visit:' . $visitId]);
        $existingId = $existing->fetchColumn();
        if ($existingId) {
            header('Location: gp_followups.php?id=' . (int) $existingId, true, 303);
            exit;
        }
        if ($posted && $action === 'create') {
            $dueOn = (string) filter_input(INPUT_POST, 'due_on');
            $tests = trim((string) filter_input(INPUT_POST, 'ordered_tests'));
            if (!workflowDate($dueOn) || $dueOn === '' || !preg_match('/\A[^\x00]{0,2000}\z/us', $tests)) {
                throw new InvalidArgumentException('Choose a valid due date and keep the test list within 2,000 characters.');
            }
            $pdo->beginTransaction();
            if ($referralId) {
                $lock = $pdo->prepare('SELECT status FROM tmth_gp_government_referrals WHERE id = ? FOR UPDATE');
                $lock->execute([$referralId]);
                if ($lock->fetchColumn() !== 'pending') {
                    throw new InvalidArgumentException('This referral has already been closed.');
                }
            }
            $taskId = gpCreateFollowup($pdo, (int) $source['id'], $referralId ?: null, $doctorId, $dueOn, $tests ?: null);
            $pdo->commit();
            header('Location: gp_followups.php?id=' . $taskId, true, 303);
            exit;
        }
    } elseif ($id) {
        $query = 'SELECT f.*, e.request_id, e.patient_name, e.assessment, e.recommendations, request.phone,
                r.facility_name, r.status AS referral_status, p.professional_name AS delegate_name,
                f.delegate_until > CURRENT_TIMESTAMP AS delegation_active
            FROM tmth_gp_followups f
            JOIN tmth_gp_encounters e ON e.id = f.encounter_id
            JOIN tmth_program_requests request ON request.id = e.request_id
            LEFT JOIN tmth_gp_government_referrals r ON r.id = f.referral_id
            LEFT JOIN tmth_gp_doctor_profiles p ON p.user_id = f.delegate_id
            WHERE f.id = ? AND ' . gpFollowupAccessCondition();
        $lookup = $pdo->prepare($query);
        $lookup->execute([$id, $doctorId, $doctorId]);
        $task = $lookup->fetch(PDO::FETCH_ASSOC);
        if (!$task) {
            http_response_code(404);
            exit('Follow-up not found.');
        }
        $owner = (int) $task['owner_id'] === $doctorId;
        gpAudit($pdo, $doctorId, 'followup_view', (int) $task['request_id'], (int) $task['encounter_id']);
        if ($posted) {
            $pdo->beginTransaction();
            if ($task['referral_id']) {
                $lock = $pdo->prepare('SELECT status FROM tmth_gp_government_referrals WHERE id = ? FOR UPDATE');
                $lock->execute([$task['referral_id']]);
                if ($lock->fetchColumn() !== 'pending') {
                    throw new InvalidArgumentException('This referral has already been closed.');
                }
            }
            $locked = $pdo->prepare($query . ' FOR UPDATE');
            $locked->execute([$id, $doctorId, $doctorId]);
            $current = $locked->fetch(PDO::FETCH_ASSOC);
            if (!$current) {
                $pdo->rollBack();
                http_response_code(404);
                exit('Follow-up not found.');
            }
            if ($current['closed_at']) {
                throw new InvalidArgumentException('This follow-up has already been closed.');
            }
            $note = trim((string) filter_input(INPUT_POST, 'note'));
            if (!preg_match('/\A[^\x00]{1,4000}\z/us', $note)) {
                throw new InvalidArgumentException('Record the reason or next step in up to 4,000 characters.');
            }

            if ($action === 'progress' || $action === 'complete') {
                $outcome = (string) filter_input(INPUT_POST, 'outcome');
                $dueOn = (string) filter_input(INPUT_POST, 'due_on');
                if (!isset($outcomes[$outcome]) || $dueOn === '' || !workflowDate($dueOn)) {
                    throw new InvalidArgumentException('Choose a valid outcome and follow-up date.');
                }
                if ($action === 'complete') {
                    $pending = $pdo->prepare('SELECT COUNT(*) AS total, COUNT(reviewed_at) AS reviewed
                        FROM tmth_gp_followup_reports WHERE followup_id = ?');
                    $pending->execute([$id]);
                    $reportCounts = $pending->fetch(PDO::FETCH_ASSOC);
                    $testAlternative = filter_input(INPUT_POST, 'test_alternative') === 'yes';
                    $testsResolved = filter_input(INPUT_POST, 'tests_resolved') === 'yes';
                    if (!gpFollowupCanClose($outcome, filter_input(INPUT_POST, 'patient_informed') === 'yes',
                        (int) $reportCounts['total'], (int) $reportCounts['reviewed'], (bool) $current['ordered_tests'],
                        $testsResolved, $testAlternative)) {
                        throw new InvalidArgumentException('Resolve barriers, review available reports and document the agreed plan communicated to the patient before completing.');
                    }
                    if ($testAlternative) {
                        $note .= "\nGP documented an alternative to the outstanding tests.";
                    }
                    if ($testsResolved) {
                        $note .= "\nGP confirmed that all ordered tests were reviewed.";
                    }
                    $note .= "\nGP confirmed that the patient was informed.";
                    if ($task['referral_id']) {
                        $finish = $pdo->prepare("UPDATE tmth_gp_government_referrals
                            SET status = 'completed', closed_at = CURRENT_TIMESTAMP WHERE id = ?");
                        $finish->execute([$task['referral_id']]);
                    }
                }
                $update = $pdo->prepare('UPDATE tmth_gp_followups SET outcome = ?, due_on = ?, closed_at = '
                    . ($action === 'complete' ? 'CURRENT_TIMESTAMP' : 'NULL') . ' WHERE id = ?');
                $update->execute([$outcome, $dueOn, $id]);
                $note = $outcomes[$outcome] . ' · Follow-up ' . $dueOn . "\n" . $note;
            } elseif ($action === 'plan_tests') {
                $tests = trim((string) filter_input(INPUT_POST, 'ordered_tests'));
                if (!preg_match('/\A[^\x00]{1,2000}\z/us', $tests)) {
                    throw new InvalidArgumentException('Enter the updated GP test orders within 2,000 characters.');
                }
                $plan = $pdo->prepare('UPDATE tmth_gp_followups SET ordered_tests = ? WHERE id = ?');
                $plan->execute([$tests, $id]);
                $note = 'Previous test orders: ' . ($current['ordered_tests'] ?? 'None recorded')
                    . "\nUpdated test orders: " . $tests . "\n" . $note;
            } elseif ($action === 'upload') {
                $file = $_FILES['report'] ?? [];
                if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
                    || $file['size'] < 1 || $file['size'] > 2 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) {
                    throw new InvalidArgumentException('Choose a PDF, JPEG or PNG report of up to 2 MB.');
                }
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
                if (!in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
                    throw new InvalidArgumentException('The uploaded report must be a PDF, JPEG or PNG.');
                }
                $label = trim((string) filter_input(INPUT_POST, 'report_label'));
                if (!preg_match('/\A[^\x00]{1,160}\z/us', $label)) {
                    throw new InvalidArgumentException('Enter a report name of up to 160 characters.');
                }
                $content = file_get_contents($file['tmp_name']);
                if ($content === false) {
                    throw new InvalidArgumentException('The uploaded report could not be read.');
                }
                $upload = $pdo->prepare('INSERT INTO tmth_gp_followup_reports
                    (followup_id, uploaded_by, report_label, media_type, content) VALUES (?, ?, ?, ?, ?)');
                $upload->bindValue(1, $id, PDO::PARAM_INT);
                $upload->bindValue(2, $doctorId, PDO::PARAM_INT);
                $upload->bindValue(3, $label);
                $upload->bindValue(4, $mime);
                $upload->bindValue(5, $content, PDO::PARAM_LOB);
                $upload->execute();
                $note = $label . "\n" . $note;
            } elseif ($action === 'review') {
                $reportId = filter_input(INPUT_POST, 'report_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $review = $pdo->prepare('UPDATE tmth_gp_followup_reports SET reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP
                    WHERE id = ? AND followup_id = ? AND reviewed_at IS NULL');
                $review->execute([$doctorId, $reportId ?: 0, $id]);
                if (!$review->rowCount()) {
                    throw new InvalidArgumentException('The report is unavailable or has already been reviewed.');
                }
                $note = 'Report #' . $reportId . "\n" . $note;
            } elseif ($owner && $action === 'handover') {
                $delegateId = filter_input(INPUT_POST, 'delegate', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $days = filter_input(INPUT_POST, 'days', FILTER_VALIDATE_INT);
                $doctor = $pdo->prepare("SELECT p.user_id FROM tmth_gp_doctor_profiles p
                    JOIN tmth_program_staff s ON s.user_id = p.user_id AND s.program = 'gp'
                    JOIN users u ON u.id = p.user_id AND u.status = 'active' AND u.role = 'user' AND COALESCE(u.is_guest, 0) = 0
                    WHERE p.user_id = ? AND p.verified_at IS NOT NULL AND TRIM(p.registration_number) <> ''");
                $doctor->execute([$delegateId ?: 0]);
                if (!$doctor->fetchColumn() || $delegateId === $doctorId || !in_array($days, [1, 3, 7], true)
                    || filter_input(INPUT_POST, 'handover_confirmed') !== 'yes') {
                    throw new InvalidArgumentException('Choose an eligible doctor, access duration and confirm that sharing is authorised.');
                }
                $delegate = $pdo->prepare('UPDATE tmth_gp_followups
                    SET delegate_id = ?, delegate_until = TIMESTAMPADD(DAY, ?, CURRENT_TIMESTAMP) WHERE id = ?');
                $delegate->execute([$delegateId, $days, $id]);
                $note = 'Doctor account #' . $delegateId . ' · ' . $days . " day(s)\n" . $note;
            } elseif ($owner && $action === 'revoke') {
                $revoke = $pdo->prepare('UPDATE tmth_gp_followups SET delegate_id = NULL, delegate_until = NULL WHERE id = ?');
                $revoke->execute([$id]);
            } else {
                http_response_code(403);
                $pdo->rollBack();
                exit('This action is unavailable.');
            }

            gpFollowupEvent($pdo, $id, $doctorId, $action, $note);
            gpAudit($pdo, $doctorId, 'followup_' . $action, (int) $task['request_id'], (int) $task['encounter_id']);
            $pdo->commit();
            $_SESSION['gp_followup_token'] = bin2hex(random_bytes(32));
            header('Location: gp_followups.php?id=' . $id, true, 303);
            exit;
        }
    }

    if (!$source && !$task) {
        $dateFilter = match ($view) {
            'today' => ' AND f.due_on = ?',
            'overdue' => ' AND f.due_on < ?',
            default => '',
        };
        $queue = $pdo->prepare("SELECT f.id, f.owner_id, f.due_on, f.outcome, f.closed_at, e.patient_name,
                r.facility_name, r.status AS referral_status
            FROM tmth_gp_followups f JOIN tmth_gp_encounters e ON e.id = f.encounter_id
            LEFT JOIN tmth_gp_government_referrals r ON r.id = f.referral_id
            WHERE " . gpFollowupAccessCondition() . " AND f.id < ? AND "
            . ($closedList
                ? "(f.closed_at IS NOT NULL OR r.status IN ('completed', 'cancelled'))"
                : "f.closed_at IS NULL AND (r.status IS NULL OR r.status = 'pending')")
            . $dateFilter . ' ORDER BY f.id DESC LIMIT 51');
        $params = [$doctorId, $doctorId, $older ?: PHP_INT_MAX];
        if ($dateFilter !== '') {
            $params[] = $today;
        }
        $queue->execute($params);
        $items = $queue->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (InvalidArgumentException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(422);
    $error = $exception->getMessage();
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('TMTH GP follow-up unavailable');
    http_response_code(503);
    exit('Follow-up services are temporarily unavailable.');
}

if ($task) {
    try {
        $statement = $pdo->prepare('SELECT id, report_label, reviewed_at, created_at
            FROM tmth_gp_followup_reports WHERE followup_id = ? ORDER BY id DESC');
        $statement->execute([$id]);
        $reports = $statement->fetchAll(PDO::FETCH_ASSOC);
        $statement = $pdo->prepare('SELECT e.action, e.details, e.created_at, u.name
            FROM tmth_gp_followup_events e LEFT JOIN users u ON u.id = e.actor_id
            WHERE e.followup_id = ? ORDER BY e.id DESC');
        $statement->execute([$id]);
        $events = $statement->fetchAll(PDO::FETCH_ASSOC);
        if ($owner) {
            $statement = $pdo->prepare("SELECT p.user_id, p.professional_name FROM tmth_gp_doctor_profiles p
                JOIN tmth_program_staff s ON s.user_id = p.user_id AND s.program = 'gp'
                JOIN users u ON u.id = p.user_id AND u.status = 'active' AND u.role = 'user' AND COALESCE(u.is_guest, 0) = 0
                WHERE p.user_id <> ? AND p.verified_at IS NOT NULL AND TRIM(p.registration_number) <> ''
                ORDER BY p.professional_name");
            $statement->execute([$doctorId]);
            $doctors = $statement->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (PDOException $exception) {
        error_log('TMTH GP follow-up details unavailable');
        http_response_code(503);
        exit('Follow-up details are temporarily unavailable.');
    }
}

require __DIR__ . '/../includes/program_staff_header.php';
?>
<h1>Patient follow-ups</h1>
<?php if ($error): ?><p class="notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
<?php if ($source): ?>
    <h2>Start follow-up for <?= programEscape($source['patient_name']) ?></h2>
    <?php if (isset($source['facility_name'])): ?><p><?= programEscape($source['facility_name']) ?></p><?php endif; ?>
    <?php if (!isset($source['status']) || $source['status'] === 'pending'): ?>
        <form method="post" class="workflow-form">
            <input type="hidden" name="token" value="<?= programEscape($token) ?>">
            <input type="hidden" name="action" value="create">
            <label>Follow-up due <input type="date" name="due_on" required value="<?= programEscape($source['follow_up_on'] ?? $today) ?>"></label>
            <label>GP-ordered tests (if any)<textarea name="ordered_tests" maxlength="2000"><?= programEscape($source['diagnostic_tests'] ?? '') ?></textarea></label>
            <button type="submit">Start follow-up</button>
        </form>
    <?php else: ?>
        <p>This referral is closed.</p>
    <?php endif; ?>
    <p><a href="program_case.php?id=<?= (int) $source['request_id'] ?>">Back to consultation</a></p>
<?php elseif ($task): ?>
    <?php $open = !$task['closed_at'] && (!$task['referral_status'] || $task['referral_status'] === 'pending'); ?>
    <h2><?= programEscape($task['patient_name']) ?></h2>
    <p><?= programEscape($task['facility_name'] ?? 'Consultation follow-up') ?> · Due <?= programEscape($task['due_on']) ?>
        · <?= $open ? ($task['due_on'] < $today ? 'Overdue' : 'Open') : ($task['referral_status'] === 'cancelled' ? 'Cancelled' : 'Closed') ?></p>
    <p><?= $owner ? 'You own this follow-up.' : 'Shared with you for this follow-up.' ?>
        <?php if ($task['delegation_active']): ?> Assigned GP: <?= programEscape($task['delegate_name'] ?? '') ?>.<?php endif; ?></p>
    <details><summary>Consultation summary and patient contact</summary>
        <dl><dt>Patient phone from appointment</dt><dd><?= programEscape($task['phone']) ?></dd><dt>GP assessment</dt><dd><?= nl2br(programEscape($task['assessment'])) ?></dd>
            <dt>Recommendations</dt><dd><?= nl2br(programEscape($task['recommendations'])) ?></dd>
            <?php if ($task['ordered_tests']): ?>
                <dt>Ordered tests</dt><dd><?= nl2br(programEscape($task['ordered_tests'])) ?></dd>
            <?php endif; ?>
        </dl>
    </details>
    <h2>Visit outcome and next step</h2>
    <?php if ($open): ?>
        <form method="post" class="workflow-form">
            <input type="hidden" name="token" value="<?= programEscape($token) ?>">
            <label>Outcome <select name="outcome" required>
                <?php foreach ($outcomes as $value => $label): ?>
                    <option value="<?= $value ?>" <?= $task['outcome'] === $value ? 'selected' : '' ?>><?= programEscape($label) ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>Follow-up due <input type="date" name="due_on" required value="<?= programEscape($task['due_on']) ?>"></label>
            <label>Outcome details and agreed next step <textarea name="note" maxlength="4000" required></textarea></label>
            <button name="action" value="progress">Save progress</button>
            <fieldset>
                <legend>Complete this follow-up</legend>
                <label class="gp-create-id"><input type="checkbox" name="patient_informed" value="yes"> Patient informed of the agreed next step</label>
                <?php if ($task['ordered_tests']): ?>
                    <label class="gp-create-id"><input type="checkbox" name="tests_resolved" value="yes"> All ordered tests were reviewed</label>
                    <label class="gp-create-id"><input type="checkbox" name="test_alternative" value="yes"> GP agreed on an alternative to outstanding tests and documented it above</label>
                <?php endif; ?>
                <button name="action" value="complete">Complete follow-up</button>
            </fieldset>
        </form>
    <?php else: ?>
        <p><?= programEscape($outcomes[$task['outcome']]) ?></p>
    <?php endif; ?>
    <h2>Diagnostic reports</h2>
    <?php if (!$reports): ?><p>No reports attached.</p><?php endif; ?>
    <?php foreach ($reports as $report): ?>
        <article class="workflow-record">
            <h3><a href="gp_followup_report.php?id=<?= (int) $report['id'] ?>"><?= programEscape($report['report_label']) ?></a></h3>
            <p><?= $report['reviewed_at'] ? 'Reviewed · ' . programEscape($report['reviewed_at']) : 'Awaiting GP review' ?></p>
            <?php if ($open && !$report['reviewed_at']): ?>
                <form method="post" class="workflow-form">
                    <input type="hidden" name="token" value="<?= programEscape($token) ?>">
                    <input type="hidden" name="report_id" value="<?= (int) $report['id'] ?>">
                    <label>GP review and recommended action <textarea name="note" maxlength="4000" required></textarea></label>
                    <button name="action" value="review">Save report review</button>
                </form>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
    <?php if ($open): ?>
        <details><summary>Update GP test orders</summary>
            <form method="post" class="workflow-form">
                <input type="hidden" name="token" value="<?= programEscape($token) ?>">
                <label>Current GP test orders <textarea name="ordered_tests" maxlength="2000" required><?= programEscape($task['ordered_tests'] ?? '') ?></textarea></label>
                <label>Reason or next step <textarea name="note" maxlength="4000" required></textarea></label>
                <button name="action" value="plan_tests">Save test orders</button>
            </form>
        </details>
        <details><summary>Attach a diagnostic report</summary>
            <form method="post" enctype="multipart/form-data" class="workflow-form">
                <input type="hidden" name="token" value="<?= programEscape($token) ?>">
                <label>Report name <input name="report_label" maxlength="160" required></label>
                <label>Report file (PDF, JPEG or PNG, up to 2 MB)
                    <input name="report" type="file" accept="application/pdf,image/jpeg,image/png" required>
                </label>
                <label>What this report is for <textarea name="note" maxlength="4000" required></textarea></label>
                <button name="action" value="upload">Attach report</button>
            </form>
        </details>
    <?php endif; ?>
    <?php if ($open && $owner && ($doctors || $task['delegate_id'])): ?>
        <h2>Doctor handover</h2>
        <?php if ($doctors): ?>
            <form method="post" class="workflow-form">
                <input type="hidden" name="token" value="<?= programEscape($token) ?>">
                <label>Verified GP <select name="delegate" required>
                    <option value="">Choose a doctor</option>
                    <?php foreach ($doctors as $doctor): ?>
                        <option value="<?= (int) $doctor['user_id'] ?>"><?= programEscape($doctor['professional_name']) ?></option>
                    <?php endforeach; ?>
                </select></label>
                <label>Access duration <select name="days"><option value="1">1 day</option><option value="3">3 days</option><option value="7">7 days</option></select></label>
                <label>Reason and handover instructions <textarea name="note" maxlength="4000" required></textarea></label>
                <label class="gp-create-id"><input type="checkbox" name="handover_confirmed" value="yes" required> Sharing this follow-up with the named GP is authorised</label>
                <button name="action" value="handover">Assign temporary access</button>
            </form>
        <?php endif; ?>
        <?php if ($task['delegate_id']): ?>
            <form method="post" class="workflow-form">
                <input type="hidden" name="token" value="<?= programEscape($token) ?>">
                <label>Reason to end handover <textarea name="note" maxlength="4000" required></textarea></label>
                <button name="action" value="revoke">End handover</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
    <h2>Follow-up history</h2>
    <?php if (!$events): ?><p>No follow-up activity recorded yet.</p><?php endif; ?>
    <?php foreach ($events as $event): ?>
        <article class="workflow-record">
            <strong><?= programEscape($event['name'] ?? 'Staff account') ?></strong> · <?= programEscape($event['created_at']) ?>
            <p><?= nl2br(programEscape($event['details'])) ?></p>
        </article>
    <?php endforeach; ?>
    <p><a href="gp_followups.php">All my follow-ups</a></p>
<?php else: ?>
    <nav class="pagination" aria-label="Follow-up status">
        <?php foreach ($views as $key => $label): ?>
            <a href="?view=<?= $key ?>" <?= $view === $key ? 'aria-current="page"' : '' ?>><?= programEscape($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if (!$items): ?><p>No follow-ups to show. Open a consultation or referral to start tracking.</p><?php endif; ?>
    <?php if ($items): ?>
        <div class="table-scroll"><table>
            <thead><tr><th>Patient</th><th>Follow-up</th><th>Due</th><th>Outcome</th></tr></thead>
            <tbody>
                <?php foreach (array_slice($items, 0, 50) as $item): ?>
                    <tr>
                        <td><a href="?id=<?= (int) $item['id'] ?>"><?= programEscape($item['patient_name']) ?></a></td>
                        <td><?= programEscape($item['facility_name'] ?? 'Consultation') ?><?= (int) $item['owner_id'] !== $doctorId ? ' · Assigned to you' : '' ?></td>
                        <td><?= programEscape($item['due_on']) ?><?= !$closedList && $item['due_on'] < $today ? ' · Overdue' : '' ?></td>
                        <td><?= $item['referral_status'] === 'cancelled' ? 'Cancelled' : programEscape($outcomes[$item['outcome']]) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php if (count($items) > 50): ?>
            <p><a href="?view=<?= $view ?>&amp;before=<?= (int) $items[49]['id'] ?>">Older follow-ups</a></p>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>

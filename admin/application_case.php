<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/application_cases.php';

if (!isLoggedIn() || !isAdmin()) {
    redirect('../login.php');
}
header('Cache-Control: private, no-store');
$id = (int) filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$_SESSION['tmth_case_csrf'] ??= bin2hex(random_bytes(32));
$csrf = $_SESSION['tmth_case_csrf'];
$actor = (int) $_SESSION['user_id'];
$load = $pdo->prepare(
    'SELECT a.id, a.name, a.mobile, a.status, a.application_date, t.public_status
     FROM applications a LEFT JOIN tmth_application_tracking t ON t.application_id = a.id WHERE a.id = ?'
);
$load->execute([$id]);
$application = $load->fetch(PDO::FETCH_ASSOC);
if (!$application) {
    http_response_code(404);
    exit('Application not found.');
}

$decisions = [
    'repeat_request' => 'New request from the same applicant',
    'duplicate' => 'Duplicate of the same request',
    'different_applicant' => 'Different applicant or shared phone',
];
$reference = (string) ($_SESSION['tmth_case_reference'][$id] ?? '');
unset($_SESSION['tmth_case_reference'][$id]);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Refresh the page and try again.');
    }
    try {
        $action = (string) ($_POST['action'] ?? '');
        $otherId = (int) filter_input(INPUT_POST, 'related_id', FILTER_VALIDATE_INT);
        $decision = (string) ($_POST['decision'] ?? '');
        $reason = trim((string) ($_POST['reason'] ?? ''));
        $pdo->beginTransaction();
        if ($action === 'review_repeat') {
            if ($otherId < 1 || $otherId === $id || !isset($decisions[$decision]) ||
                $reason === '' || preg_match('/\A.{1,300}\z/us', $reason) !== 1) {
                throw new DomainException('Choose a different application, a review outcome, and a brief reason.');
            }
            $lock = $pdo->prepare('SELECT id, status FROM applications WHERE id IN (?, ?) ORDER BY id FOR UPDATE');
            $lock->execute([min($id, $otherId), max($id, $otherId)]);
            $statuses = $lock->fetchAll(PDO::FETCH_KEY_PAIR);
            if (count($statuses) !== 2) {
                throw new DomainException('Both application records must exist.');
            }
            if ($decision === 'duplicate') {
                $downstream = $pdo->prepare(
                    'SELECT 1 FROM tmth_application_handovers WHERE application_id = ?
                     UNION ALL SELECT 1 FROM tmth_applicant_stories WHERE application_id = ? LIMIT 1'
                );
                $downstream->execute([$id, $id]);
                if ($otherId >= $id || $statuses[$id] === 'approved' || $downstream->fetchColumn()) {
                    throw new DomainException('Close only an unapproved case with no story or handover as a duplicate of an earlier application.');
                }
                $pdo->prepare("UPDATE applications SET status = 'rejected', updated_at = NOW() WHERE id = ?")->execute([$id]);
                $pdo->prepare(
                    "UPDATE tmth_application_tracking SET public_status = 'not_approved', status_updated_at = UTC_TIMESTAMP() WHERE application_id = ?"
                )->execute([$id]);
            }

            $save = $pdo->prepare(
                'INSERT INTO tmth_application_repeat_reviews (application_id, related_application_id, decision, reason, reviewed_by)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE decision = VALUES(decision), reason = VALUES(reason),
                     reviewed_by = VALUES(reviewed_by), reviewed_at = CURRENT_TIMESTAMP'
            );
            $save->execute([$id, $otherId, $decision, $reason, $actor]);
            tmthCaseEvent($pdo, $id, $decision, $actor, $decision === 'duplicate' ? 'not_approved' : null, $otherId, $reason);
        } elseif ($action === 'respond_feedback') {
            $feedbackId = (int) filter_input(INPUT_POST, 'feedback_id', FILTER_VALIDATE_INT);
            $newStatus = (string) ($_POST['feedback_status'] ?? '');
            $response = trim((string) ($_POST['response'] ?? ''));
            if (!in_array($newStatus, ['received', 'reviewing', 'resolved'], true) ||
                ($newStatus === 'resolved' && $response === '') ||
                preg_match('/\A.{0,500}\z/us', $response) !== 1) {
                throw new DomainException('Choose a valid status. A resolved follow-up requires a response.');
            }
            $save = $pdo->prepare(
                'UPDATE tmth_application_feedback SET status = ?, response = ?, reviewed_by = ?, updated_at = UTC_TIMESTAMP()
                 WHERE id = ? AND application_id = ?'
            );
            $save->execute([$newStatus, $response !== '' ? $response : null, $actor, $feedbackId, $id]);
            if ($save->rowCount() > 0) {
                tmthCaseEvent($pdo, $id, 'feedback_reviewed', $actor, null, $feedbackId);
            }
        } elseif ($action === 'issue_tracking') {
            $lock = $pdo->prepare('SELECT status FROM applications WHERE id = ? FOR UPDATE');
            $lock->execute([$id]);
            $status = $lock->fetchColumn();
            if (!$status) {
                throw new DomainException('Application not found.');
            }
            $lookup = $pdo->prepare('SELECT 1 FROM tmth_application_tracking WHERE application_id = ?');
            $lookup->execute([$id]);
            if ($lookup->fetchColumn()) {
                throw new DomainException('This application already has a private tracking code.');
            }
            $publicStatus = tmthCaseStatuses()[$status][0];
            $handover = $pdo->prepare('SELECT 1 FROM tmth_application_handovers WHERE application_id = ? LIMIT 1');
            $handover->execute([$id]);
            if ($status === 'approved' && $handover->fetchColumn()) {
                $publicStatus = 'assistance_in_progress';
            }
            $code = tmthCaseIssueTracking($pdo, $id, $publicStatus);
            tmthCaseEvent($pdo, $id, 'tracking_issued', $actor, $publicStatus);
        } else {
            throw new DomainException('Choose an available case action.');
        }
        $pdo->commit();
        if (isset($code)) {
            $_SESSION['tmth_case_reference'][$id] = $code;
        }
        redirect('application_case.php?id=' . $id . '&saved=1');
        exit;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception instanceof DomainException ? $exception->getMessage() : 'Could not save case changes.';
        if (!$exception instanceof DomainException) {
            error_log('TMTH case update failed: ' . get_class($exception));
        }
    }
}

function caseEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$phone = tmthCasePhone((string) $application['mobile']);
$matches = [];
if ($phone !== '') {
    $query = $pdo->prepare(
        "SELECT id, name, status, application_date FROM applications
         WHERE id <> ? AND REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(mobile, ' ', ''), '+', ''), '-', ''), '(', ''), ')', '') IN (?, ?, ?)
         ORDER BY id DESC LIMIT 50"
    );
    $query->execute([$id, $phone, '88' . $phone, '0088' . $phone]);
    $matches = $query->fetchAll(PDO::FETCH_ASSOC);
}
$query = $pdo->prepare(
    'SELECT r.*, a.name, u.name AS reviewer
     FROM tmth_application_repeat_reviews r
     JOIN applications a ON a.id = IF(r.application_id = ?, r.related_application_id, r.application_id)
     LEFT JOIN users u ON u.id = r.reviewed_by
     WHERE r.application_id = ? OR r.related_application_id = ? ORDER BY r.reviewed_at DESC'
);
$query->execute([$id, $id, $id]);
$reviews = $query->fetchAll(PDO::FETCH_ASSOC);
$query = $pdo->prepare(
    'SELECT e.*, u.name AS actor FROM tmth_application_events e
     LEFT JOIN users u ON u.id = e.actor_id WHERE e.application_id = ? ORDER BY e.id DESC'
);
$query->execute([$id]);
$events = $query->fetchAll(PDO::FETCH_ASSOC);
$query = $pdo->prepare('SELECT id, display_name, status, published_at FROM tmth_applicant_stories WHERE application_id = ? ORDER BY id DESC');
$query->execute([$id]);
$stories = $query->fetchAll(PDO::FETCH_ASSOC);
$query = $pdo->prepare('SELECT * FROM tmth_application_feedback WHERE application_id = ? ORDER BY id DESC');
$query->execute([$id]);
$followups = $query->fetchAll(PDO::FETCH_ASSOC);
$eventNames = $decisions + [
    'feedback_reviewed' => 'Private follow-up reviewed',
    'submitted' => 'Application submitted',
    'submitted_from_story' => 'Application opened from New Applicant Stories',
    'story_linked' => 'Applicant story linked',
    'status_changed' => 'Application status updated',
    'details_edited' => 'Application details edited',
    'handover_recorded' => 'Handover recorded',
    'campaign_linked' => 'Campaign linked to handover',
    'donation_allocated' => 'Donation allocation saved',
    'handover_shared' => 'Handover shared with linked donors',
    'handover_unshared' => 'Handover sharing stopped',
    'tracking_issued' => 'Private tracking issued',
];

$page_title = 'Application case history';
include __DIR__ . '/header.php';
?>
<main class="container py-4">
    <a href="applications.php">Back to applications</a>
    <h1 class="h3 mt-3">Case #<?= $id ?> · <?= caseEscape($application['name'] ?: 'Applicant') ?></h1>
    <p><?= caseEscape(ucfirst($application['status'])) ?> · Submitted <?= caseEscape($application['application_date']) ?></p>
    <?php if ($application['status'] === 'approved'): ?><p><a href="record_handover.php?application=<?= $id ?>">Open handovers</a></p><?php endif; ?>
    <?php if ($application['public_status'] && !in_array($application['public_status'], tmthCaseStatuses()[$application['status']] ?? [], true)): ?>
        <p class="alert alert-warning">The saved applicant-facing status differs from the application decision. Use the status action in Applications to correct it.</p>
    <?php endif; ?>
    <?php if ($stories): ?>
        <h2 class="h6">Linked applicant stories</h2>
        <ul>
        <?php foreach ($stories as $story): ?>
            <li><a href="../new_applicant_stories.php?id=<?= (int) $story['id'] ?>"><?= caseEscape($story['display_name']) ?></a>
                · <?= $story['published_at'] ? 'Published' : caseEscape(ucfirst($story['status'])) ?></li>
        <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($error): ?><p class="alert alert-danger" role="alert"><?= caseEscape($error) ?></p><?php endif; ?>
    <?php if (isset($_GET['saved']) && !$error): ?><p class="alert alert-success" role="status">Case changes saved.</p><?php endif; ?>
    <?php if ($reference !== ''): ?>
        <p class="alert alert-warning">Give this private code only to the verified applicant. Copy it now. <code><?= caseEscape($reference) ?></code></p>
    <?php elseif (!$application['public_status']): ?>
        <form method="post" class="mb-3">
            <input type="hidden" name="csrf" value="<?= caseEscape($csrf) ?>">
            <input type="hidden" name="action" value="issue_tracking">
            <button class="btn btn-outline-primary">Issue private tracking for this application</button>
        </form>
    <?php endif; ?>

    <section class="card card-body mb-4">
        <h2 class="h5">Review repeat requests</h2>
        <p>Phone matches are clues. Confirm the applicant and whether the request is the same before recording a decision.</p>
        <?php if ($matches): ?>
            <ul>
                <?php foreach ($matches as $match): ?>
                    <li><a href="?id=<?= (int) $match['id'] ?>">#<?= (int) $match['id'] ?> · <?= caseEscape($match['name'] ?: 'Applicant') ?></a>
                        · <?= caseEscape($match['status'] . ' · ' . substr($match['application_date'], 0, 10)) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?><p>No other applications matched this phone.</p><?php endif; ?>
        <form method="post" class="row g-2">
            <input type="hidden" name="csrf" value="<?= caseEscape($csrf) ?>">
            <input type="hidden" name="action" value="review_repeat">
            <label class="col-md-3">Other application number
                <input class="form-control" name="related_id" type="number" min="1" required>
            </label>
            <label class="col-md-5">Review decision
                <select class="form-select" name="decision" required>
                    <option value="">Choose a decision</option>
                    <?php foreach ($decisions as $value => $label): ?>
                        <option value="<?= caseEscape($value) ?>"><?= caseEscape($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="col-12">Private reason
                <textarea class="form-control" name="reason" maxlength="300" required></textarea>
            </label>
            <div class="col-12"><button class="btn btn-primary">Save review decision</button></div>
        </form>
        <?php if ($reviews): ?>
            <h3 class="h6 mt-4">Reviewed links</h3>
            <ul class="mb-0">
                <?php foreach ($reviews as $review): $other = (int) ($review['application_id'] == $id ? $review['related_application_id'] : $review['application_id']); ?>
                    <li><a href="?id=<?= $other ?>">#<?= $other ?> · <?= caseEscape($review['name'] ?: 'Applicant') ?></a>
                        · <?= caseEscape($decisions[$review['decision']]) ?> · <?= caseEscape($review['reason']) ?>
                        · <?= caseEscape($review['reviewer'] ?: ('Staff #' . $review['reviewed_by'])) ?>
                        · <?= caseEscape($review['reviewed_at']) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <section class="card card-body mb-4">
        <h2 class="h5">Private applicant follow-ups</h2>
        <?php if (!$followups): ?><p class="mb-0">No follow-ups received.</p><?php endif; ?>
        <?php foreach ($followups as $followup): ?>
            <form method="post" class="border rounded p-3 mb-2">
                <p class="small">#<?= (int) $followup['id'] ?> · <?= caseEscape($followup['submitted_at']) ?> UTC</p>
                <p><?= nl2br(caseEscape($followup['message'])) ?></p>
                <input type="hidden" name="csrf" value="<?= caseEscape($csrf) ?>">
                <input type="hidden" name="action" value="respond_feedback">
                <input type="hidden" name="feedback_id" value="<?= (int) $followup['id'] ?>">
                <label class="d-block mb-2">Review status
                    <select class="form-select" name="feedback_status">
                        <?php foreach (['received', 'reviewing', 'resolved'] as $value): ?>
                            <option value="<?= $value ?>"<?= $followup['status'] === $value ? ' selected' : '' ?>><?= ucfirst($value) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="d-block mb-2">Reply visible with the applicant’s tracking code
                    <textarea class="form-control" name="response" maxlength="500"><?= caseEscape($followup['response']) ?></textarea>
                </label>
                <button class="btn btn-outline-primary">Save follow-up</button>
            </form>
        <?php endforeach; ?>
    </section>
    <section class="card card-body">
        <h2 class="h5">Case activity</h2>
        <?php if (!$events): ?><p>No activity has been recorded since case history was introduced.</p><?php endif; ?>
        <ul class="mb-0">
            <?php foreach ($events as $event): ?>
                <li><time><?= caseEscape($event['created_at']) ?> UTC</time>
                    · <?= caseEscape($eventNames[$event['event_type']] ?? $event['event_type']) ?>
                    <?= $event['reference_id'] ? ' #' . (int) $event['reference_id'] : '' ?>
                    <?= $event['public_status'] ? ' · ' . caseEscape(str_replace('_', ' ', $event['public_status'])) : '' ?>
                    <?= $event['internal_note'] ? ' · ' . caseEscape($event['internal_note']) : '' ?>
                    <?= $event['actor_id'] ? ' · ' . caseEscape($event['actor'] ?? ('Staff #' . $event['actor_id'])) : '' ?></li>
            <?php endforeach; ?>
        </ul>
    </section>
</main>
<?php include __DIR__ . '/footer.php'; ?>

<?php
require_once __DIR__ . '/../includes/config.php';
if (!isLoggedIn() || !isAdmin()) {
    redirect('../login.php');
}

$page_title = 'Donor project audit reports';
$csrfKey = 'tmth_donor_audit_csrf';
$_SESSION[$csrfKey] ??= bin2hex(random_bytes(32));
$csrf = (string) $_SESSION[$csrfKey];
$success = '';
$error = '';
$actor = (int) $_SESSION['user_id'];

function donorAuditEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function donorAuditLength(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string) ($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        exit('Refresh the page and try again.');
    }

    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'publish_expense') {
            $ledgerId = filter_input(INPUT_POST, 'ledger_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $summary = trim((string) ($_POST['public_summary'] ?? ''));
            if (!$ledgerId || donorAuditLength($summary) < 12 || donorAuditLength($summary) > 500) {
                throw new InvalidArgumentException('Choose a posted project expense and enter a factual public note of 12–500 characters.');
            }
            $check = $pdo->prepare(
                "SELECT id FROM tmth_ledger WHERE id = ? AND kind = 'expense'
                 AND campaign_id IS NOT NULL AND posted_at IS NOT NULL AND reversal_at IS NULL"
            );
            $check->execute([$ledgerId]);
            if (!$check->fetchColumn()) {
                throw new InvalidArgumentException('Only a current posted project expense can be disclosed.');
            }
            $save = $pdo->prepare(
                'INSERT INTO tmth_donor_audit_expenses
                    (ledger_id, public_summary, published_by, published_at, unpublished_at)
                 VALUES (?, ?, ?, UTC_TIMESTAMP(), NULL)
                 ON DUPLICATE KEY UPDATE public_summary = VALUES(public_summary),
                    published_by = VALUES(published_by), published_at = UTC_TIMESTAMP(), unpublished_at = NULL'
            );
            $save->execute([$ledgerId, $summary, $actor]);
            $success = 'Donor spending report updated.';
        } elseif ($action === 'unpublish_expense') {
            $ledgerId = filter_input(INPUT_POST, 'ledger_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$ledgerId) {
                throw new InvalidArgumentException('Select a valid expense.');
            }
            $update = $pdo->prepare(
                'UPDATE tmth_donor_audit_expenses SET unpublished_at = UTC_TIMESTAMP(), published_by = ? WHERE ledger_id = ?'
            );
            $update->execute([$actor, $ledgerId]);
            $success = 'Expense summary removed from donor reports.';
        } elseif ($action === 'save_recipient') {
            $campaignId = filter_input(INPUT_POST, 'campaign_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $applicationId = filter_input(INPUT_POST, 'application_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $displayName = trim((string) ($_POST['display_name'] ?? ''));
            $summary = trim((string) ($_POST['public_summary'] ?? ''));
            $profileConsent = isset($_POST['profile_consent']) && $_POST['profile_consent'] === '1';
            $profileMethod = (string) ($_POST['profile_consent_method'] ?? '');
            $phoneConsent = isset($_POST['phone_consent']) && $_POST['phone_consent'] === '1';
            $phoneMethod = (string) ($_POST['phone_consent_method'] ?? '');
            if (!$campaignId || !$applicationId || $displayName === '' ||
                donorAuditLength($displayName) > 100 || donorAuditLength($summary) < 12 || donorAuditLength($summary) > 500) {
                throw new InvalidArgumentException('Choose a project/application and enter an approved display name and factual summary.');
            }
            if (!$profileConsent) {
                throw new InvalidArgumentException('Record the recipient’s explicit consent before publishing their profile to donors.');
            }
            if (!in_array($profileMethod, ['written', 'verbal'], true)) {
                throw new InvalidArgumentException('Record how profile consent was obtained.');
            }
            if (!$profileConsent && $phoneConsent) {
                throw new InvalidArgumentException('Phone disclosure requires separate profile consent.');
            }
            if ($phoneConsent && !in_array($phoneMethod, ['written', 'verbal'], true)) {
                throw new InvalidArgumentException('Record how phone-sharing consent was obtained.');
            }
            $recordCheck = $pdo->prepare(
                'SELECT mobile FROM applications WHERE id = ? LIMIT 1'
            );
            $recordCheck->execute([$applicationId]);
            $mobile = $recordCheck->fetchColumn();
            if ($mobile === false) {
                throw new InvalidArgumentException('Application not found.');
            }
            if ($phoneConsent && trim((string) $mobile) === '') {
                throw new InvalidArgumentException('This application has no mobile number to share.');
            }
            $campaignCheck = $pdo->prepare('SELECT id FROM campaigns WHERE id = ?');
            $campaignCheck->execute([$campaignId]);
            if (!$campaignCheck->fetchColumn()) {
                throw new InvalidArgumentException('Project not found.');
            }

            $profileAt = $profileConsent ? gmdate('Y-m-d H:i:s') : null;
            $phoneAt = $phoneConsent ? gmdate('Y-m-d H:i:s') : null;
            $pdo->beginTransaction();
            $save = $pdo->prepare(
                'INSERT INTO tmth_donor_report_recipients
                    (campaign_id, application_id, display_name, public_summary,
                     profile_consent_method, profile_consent_at, phone_consent,
                     phone_consent_method, phone_consent_at, recorded_by, withdrawn_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL)
                 ON DUPLICATE KEY UPDATE display_name = VALUES(display_name),
                    public_summary = VALUES(public_summary),
                    profile_consent_method = VALUES(profile_consent_method),
                    profile_consent_at = VALUES(profile_consent_at),
                    phone_consent = VALUES(phone_consent),
                    phone_consent_method = VALUES(phone_consent_method),
                    phone_consent_at = VALUES(phone_consent_at),
                    recorded_by = VALUES(recorded_by), withdrawn_at = NULL'
            );
            $save->execute([
                $campaignId, $applicationId, $displayName, $summary,
                $profileConsent ? $profileMethod : null, $profileAt,
                $phoneConsent ? 1 : 0, $phoneConsent ? $phoneMethod : null, $phoneAt, $actor,
            ]);
            $recipientId = (int) $pdo->lastInsertId();
            if ($recipientId < 1) {
                $findRecipient = $pdo->prepare('SELECT id FROM tmth_donor_report_recipients WHERE campaign_id = ? AND application_id = ?');
                $findRecipient->execute([$campaignId, $applicationId]);
                $recipientId = (int) $findRecipient->fetchColumn();
            }
            if ($recipientId < 1) {
                throw new RuntimeException('Recipient report record was not saved.');
            }
            $eventType = $profileConsent ? 'consent_recorded' : 'consent_updated';
            $event = $pdo->prepare(
                'INSERT INTO tmth_donor_report_consent_events
                    (recipient_id, event_type, profile_consent, phone_consent,
                     profile_consent_method, phone_consent_method, recorded_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $event->execute([
                $recipientId, $eventType, $profileConsent ? 1 : 0, $phoneConsent ? 1 : 0,
                $profileConsent ? $profileMethod : null, $phoneConsent ? $phoneMethod : null, $actor,
            ]);
            $pdo->commit();
            $success = $profileConsent
                ? 'Recipient profile saved with recorded consent.'
                : 'Recipient record saved privately; it will not appear to donors until profile consent is recorded.';
        } elseif ($action === 'withdraw_recipient') {
            $recipientId = filter_input(INPUT_POST, 'recipient_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$recipientId) {
                throw new InvalidArgumentException('Select a valid recipient profile.');
            }
            $pdo->beginTransaction();
            $statement = $pdo->prepare(
                'UPDATE tmth_donor_report_recipients
                 SET withdrawn_at = UTC_TIMESTAMP(), recorded_by = ?, phone_consent = 0
                 WHERE id = ?'
            );
            $statement->execute([$actor, $recipientId]);
            $event = $pdo->prepare(
                'INSERT INTO tmth_donor_report_consent_events
                    (recipient_id, event_type, profile_consent, phone_consent, recorded_by)
                 VALUES (?, ?, 0, 0, ?)'
            );
            $event->execute([$recipientId, 'consent_withdrawn', $actor]);
            $pdo->commit();
            $success = 'Recipient consent withdrawn and their profile removed from donor reports.';
        } else {
            throw new InvalidArgumentException('Unknown action.');
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception instanceof InvalidArgumentException) {
            $error = $exception->getMessage();
        } else {
            error_log('TMTH donor audit report update failed: ' . get_class($exception));
            $error = 'Could not save the donor report. Check that the donor report migration has been applied.';
        }
    }
}

$reportLoadError = '';
try {
    $campaigns = $pdo->query('SELECT id, title FROM campaigns ORDER BY title')->fetchAll(PDO::FETCH_ASSOC);
    $expenses = $pdo->query(
        "SELECT l.id, l.campaign_id, COALESCE(c.title, l.campaign_title) AS campaign_title,
                l.entry_date, l.category, l.amount, d.public_summary, d.unpublished_at
         FROM tmth_ledger l
         LEFT JOIN campaigns c ON c.id = l.campaign_id
         LEFT JOIN tmth_donor_audit_expenses d ON d.ledger_id = l.id
         WHERE l.kind = 'expense' AND l.campaign_id IS NOT NULL
           AND l.posted_at IS NOT NULL AND l.reversal_at IS NULL
         ORDER BY l.entry_date DESC, l.id DESC LIMIT 200"
    )->fetchAll(PDO::FETCH_ASSOC);
    $recipients = $pdo->query(
        "SELECT r.id, r.campaign_id, c.title AS campaign_title, r.application_id, r.display_name,
                r.profile_consent_method, r.profile_consent_at, r.phone_consent,
                r.phone_consent_method, r.phone_consent_at, r.withdrawn_at, u.name AS recorded_by_name
         FROM tmth_donor_report_recipients r
         JOIN campaigns c ON c.id = r.campaign_id
         JOIN users u ON u.id = r.recorded_by
         WHERE r.withdrawn_at IS NULL
         ORDER BY r.updated_at DESC, r.id DESC LIMIT 200"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    http_response_code(503);
    $sqlState = (string) $exception->getCode();
    error_log('TMTH donor audit report load failed. SQLSTATE: ' . $sqlState);
    $reportLoadError = in_array($sqlState, ['42S02', '42S22'], true)
        ? 'The database schema is incomplete. Check that sql/accounting_impact.sql and sql/donor_project_reports.sql have been applied.'
        : 'The report could not load. Check the server error log for the database error code.';
}

include __DIR__ . '/header.php';
?>
<main class="container-fluid py-4">
    <h1>Donor project audit reports</h1>
    <p class="text-muted">Publish administrator-reviewed project spending and recipient details to verified donors.</p>

    <?php if ($success !== ''): ?><div class="alert alert-success" role="status"><?= donorAuditEscape($success) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= donorAuditEscape($error) ?></div><?php endif; ?>

    <?php if ($reportLoadError !== ''): ?>
        <div class="alert alert-danger" role="alert"><?= donorAuditEscape($reportLoadError) ?></div>
    <?php else: ?>
    <div class="alert alert-warning">
        Only publish a spending summary after reviewing the posted ledger entry. Do not disclose private notes, payment references, NID, address, private medical information, or other application details.
        Recipient profiles and mobile-number disclosure require the recipient’s separate, explicit consent. Leave consent boxes unchecked unless the recipient has agreed.
    </div>

    <section class="card mb-4">
        <div class="card-body">
            <h2 class="h5">Posted project expenses</h2>
            <?php if (!$expenses): ?><p class="text-muted">No eligible posted campaign expenses.</p><?php else: ?>
                <div class="table-responsive"><table class="table align-middle">
                    <thead><tr><th>ID</th><th>Project</th><th>Date</th><th>Category</th><th>Amount</th><th>Donor report note</th><th>Action</th></tr></thead>
                    <tbody><?php foreach ($expenses as $expense): ?>
                        <tr>
                            <td><?= (int) $expense['id'] ?></td>
                            <td><?= donorAuditEscape((string) $expense['campaign_title']) ?></td>
                            <td><?= donorAuditEscape((string) $expense['entry_date']) ?></td>
                            <td><?= donorAuditEscape((string) $expense['category']) ?></td>
                            <td>৳<?= number_format((float) $expense['amount'], 2) ?></td>
                            <td>
                                <form method="post" class="d-flex flex-column gap-2">
                                    <input type="hidden" name="csrf_token" value="<?= donorAuditEscape($csrf) ?>">
                                    <input type="hidden" name="ledger_id" value="<?= (int) $expense['id'] ?>">
                                    <textarea name="public_summary" class="form-control" rows="2" maxlength="500" minlength="12" required
                                        placeholder="Short factual summary for donors"><?= donorAuditEscape((string) ($expense['public_summary'] ?? '')) ?></textarea>
                                    <div class="d-flex gap-2">
                                        <button class="btn btn-sm btn-primary" name="action" value="publish_expense">Publish/Update</button>
                                        <?php if ($expense['public_summary'] !== null && $expense['unpublished_at'] === null): ?>
                                            <button class="btn btn-sm btn-outline-danger" name="action" value="unpublish_expense" formnovalidate>Unpublish</button>
                                        <?php endif; ?>
                                    </div>
                                </form>
                            </td>
                            <td><?= $expense['public_summary'] !== null && $expense['unpublished_at'] === null ? 'Visible to project donors' : 'Private' ?></td>
                        </tr>
                    <?php endforeach; ?></tbody>
                </table></div>
            <?php endif; ?>
        </div>
    </section>

    <section class="card mb-4">
        <div class="card-body">
            <h2 class="h5">Add recipient update</h2>
            <p class="small text-muted">Enter an existing assistance application ID. Only the approved display name and summary are shown. The application’s mobile is selected server-side and displayed to donors in full only when the separate phone consent box is checked and its consent method is recorded.</p>
            <form method="post" class="row g-3">
                <input type="hidden" name="csrf_token" value="<?= donorAuditEscape($csrf) ?>">
                <div class="col-md-4"><label class="form-label" for="campaign_id">Project</label>
                    <select class="form-select" id="campaign_id" name="campaign_id" required>
                        <option value="">Choose a project</option><?php foreach ($campaigns as $item): ?>
                            <option value="<?= (int) $item['id'] ?>"><?= donorAuditEscape((string) $item['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2"><label class="form-label" for="application_id">Assistance application ID</label>
                    <input class="form-control" id="application_id" name="application_id" type="number" min="1" required>
                </div>
                <div class="col-md-3"><label class="form-label" for="display_name">Applicant-approved display name</label>
                    <input class="form-control" id="display_name" name="display_name" maxlength="100" placeholder="Use an anonymous label if preferred" required>
                </div>
                <div class="col-md-3"><label class="form-label" for="public_summary">Approved progress summary</label>
                    <textarea class="form-control" id="public_summary" name="public_summary" minlength="12" maxlength="500" required></textarea>
                </div>
                <div class="col-md-4">
                    <div class="form-check"><input class="form-check-input" id="profile_consent" name="profile_consent" type="checkbox" value="1">
                        <label class="form-check-label" for="profile_consent">Recipient explicitly consented to share this profile with project donors</label></div>
                    <label class="form-label mt-2" for="profile_consent_method">Profile consent method</label>
                    <select class="form-select" id="profile_consent_method" name="profile_consent_method">
                        <option value="">Choose only after consent</option><option value="written">Written</option><option value="verbal">Verbal, recorded by staff</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <div class="form-check"><input class="form-check-input" id="phone_consent" name="phone_consent" type="checkbox" value="1">
                        <label class="form-check-label" for="phone_consent">Recipient separately consented to show their full mobile number to project donors</label></div>
                    <label class="form-label mt-2" for="phone_consent_method">Mobile-sharing consent method</label>
                    <select class="form-select" id="phone_consent_method" name="phone_consent_method">
                        <option value="">Choose only after consent</option><option value="written">Written</option><option value="verbal">Verbal, recorded by staff</option>
                    </select>
                </div>
                <div class="col-12"><button class="btn btn-primary" name="action" value="save_recipient">Save recipient report</button></div>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="card-body">
            <h2 class="h5">Published recipient profiles</h2>
            <?php if (!$recipients): ?><p class="text-muted">No active recipient profiles.</p><?php else: ?>
                <div class="table-responsive"><table class="table">
                    <thead><tr><th>Project</th><th>Display name</th><th>Application ID</th><th>Profile consent</th><th>Phone consent</th><th>Recorded by / time</th><th>Action</th></tr></thead>
                    <tbody><?php foreach ($recipients as $recipient): ?>
                        <tr>
                            <td><?= donorAuditEscape((string) $recipient['campaign_title']) ?></td>
                            <td><?= donorAuditEscape((string) $recipient['display_name']) ?></td>
                            <td><?= (int) $recipient['application_id'] ?></td>
                            <td><?= donorAuditEscape((string) $recipient['profile_consent_method']) ?> · <?= donorAuditEscape((string) $recipient['profile_consent_at']) ?> UTC</td>
                            <td><?= (int) $recipient['phone_consent'] === 1 ? donorAuditEscape((string) $recipient['phone_consent_method']) . ' · ' . donorAuditEscape((string) $recipient['phone_consent_at']) . ' UTC' : 'No' ?></td>
                            <td><?= donorAuditEscape((string) $recipient['recorded_by_name']) ?></td>
                            <td><form method="post" onsubmit="return confirm('Withdraw consent and remove this profile from donor reports?')">
                                <input type="hidden" name="csrf_token" value="<?= donorAuditEscape($csrf) ?>">
                                <input type="hidden" name="recipient_id" value="<?= (int) $recipient['id'] ?>">
                                <button class="btn btn-sm btn-outline-danger" name="action" value="withdraw_recipient">Withdraw consent</button>
                            </form></td>
                        </tr>
                    <?php endforeach; ?></tbody>
                </table></div>
            <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/footer.php'; ?>

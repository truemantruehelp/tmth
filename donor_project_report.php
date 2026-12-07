<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/tmth_assistant.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

$donorId = tmthDonorAccount($pdo);
if ($donorId === null) {
    redirect('login.php?next=donations');
}

$campaignId = filter_input(INPUT_GET, 'campaign', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$error = '';
$campaign = null;
$financials = ['donor_total' => 0, 'project_income' => 0, 'project_spent' => 0];
$expenses = [];
$recipients = [];

try {
    if (!$campaignId) {
        throw new InvalidArgumentException('Select a valid project report.');
    }
    $campaignQuery = $pdo->prepare(
        "SELECT c.id, c.title, c.short_description
         FROM campaigns c
         WHERE c.id = ? AND EXISTS (
             SELECT 1 FROM tmth_ledger d
             WHERE d.campaign_id = c.id AND d.donor_id = ? AND d.kind = 'donation'
               AND d.posted_at IS NOT NULL AND d.reversal_at IS NULL
         )
         LIMIT 1"
    );
    $campaignQuery->execute([$campaignId, $donorId]);
    $campaign = $campaignQuery->fetch(PDO::FETCH_ASSOC);
    if (!$campaign) {
        http_response_code(404);
        $error = 'No verified donation for this project was found in your account.';
    } else {
        $totals = $pdo->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN kind IN ('donation', 'income') THEN amount ELSE 0 END), 0) AS project_income,
                COALESCE(SUM(CASE WHEN kind = 'expense' THEN amount ELSE 0 END), 0) AS project_spent,
                COALESCE(SUM(CASE WHEN kind = 'donation' AND donor_id = ? THEN amount ELSE 0 END), 0) AS donor_total
             FROM tmth_ledger
             WHERE campaign_id = ? AND posted_at IS NOT NULL AND reversal_at IS NULL"
        );
        $totals->execute([$donorId, $campaignId]);
        $financials = array_merge($financials, $totals->fetch(PDO::FETCH_ASSOC) ?: []);

        $expenseQuery = $pdo->prepare(
            "SELECT l.entry_date, l.category, l.amount, d.public_summary
             FROM tmth_ledger l
             JOIN tmth_donor_audit_expenses d ON d.ledger_id = l.id
             WHERE l.campaign_id = ? AND l.kind = 'expense' AND l.posted_at IS NOT NULL
               AND l.reversal_at IS NULL AND d.unpublished_at IS NULL
             ORDER BY l.entry_date, l.id"
        );
        $expenseQuery->execute([$campaignId]);
        $expenses = $expenseQuery->fetchAll(PDO::FETCH_ASSOC);

        $recipientQuery = $pdo->prepare(
            "SELECT r.display_name, r.public_summary, r.phone_consent,
                    CASE WHEN r.phone_consent = 1 AND r.phone_consent_at IS NOT NULL THEN a.mobile ELSE NULL END AS consented_mobile
             FROM tmth_donor_report_recipients r
             JOIN applications a ON a.id = r.application_id
             WHERE r.campaign_id = ? AND r.withdrawn_at IS NULL
               AND r.profile_consent_method IN ('written', 'verbal')
               AND r.profile_consent_at IS NOT NULL
             ORDER BY r.id DESC"
        );
        $recipientQuery->execute([$campaignId]);
        $recipients = $recipientQuery->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (InvalidArgumentException $exception) {
    http_response_code(400);
    $error = $exception->getMessage();
} catch (PDOException $exception) {
    error_log('TMTH donor project report unavailable');
    http_response_code(503);
    $error = 'This project report is temporarily unavailable. Please try again later.';
}

$donorAmount = (float) ($financials['donor_total'] ?? 0);
$projectIncome = (float) ($financials['project_income'] ?? 0);
$projectSpent = (float) ($financials['project_spent'] ?? 0);
$allocatedSpend = $projectIncome > 0
    ? min($donorAmount, $projectSpent * ($donorAmount / $projectIncome))
    : 0.0;
$remainingAllocation = max(0.0, $donorAmount - $allocatedSpend);
$publishedExpenses = array_sum(array_map(static fn(array $expense): float => (float) $expense['amount'], $expenses));
$undisclosedExpenseAmount = max(0.0, $projectSpent - $publishedExpenses);

if ($campaign && filter_input(INPUT_GET, 'export') === 'csv') {
    $safeCsv = static function ($value): string {
        $text = (string) $value;
        return preg_match('/\\A[=+@-]/', $text) ? "'" . $text : $text;
    };
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="tmth-project-report-' . (int) $campaign['id'] . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, chr(239) . chr(187) . chr(191));
    fputcsv($out, ['Project', $safeCsv($campaign['title'])]);
    fputcsv($out, ['Your verified donations (BDT)', number_format($donorAmount, 2, '.', '')]);
    fputcsv($out, ['Total project income (BDT)', number_format($projectIncome, 2, '.', '')]);
    fputcsv($out, ['Total project spending (BDT)', number_format($projectSpent, 2, '.', '')]);
    fputcsv($out, ['Estimated spend allocated to your donations (BDT)', number_format($allocatedSpend, 2, '.', '')]);
    fputcsv($out, ['Unitemized project spending (BDT)', number_format($undisclosedExpenseAmount, 2, '.', '')]);
    fputcsv($out, []);
    fputcsv($out, ['Expense date', 'Category', 'Amount (BDT)', 'Administrator-published audit note']);
    foreach ($expenses as $expense) {
        fputcsv($out, [
            $safeCsv($expense['entry_date']),
            $safeCsv($expense['category']),
            number_format((float) $expense['amount'], 2, '.', ''),
            $safeCsv($expense['public_summary']),
        ]);
    }
    fputcsv($out, []);
    fputcsv($out, ['Recipient-approved name', 'Recipient-approved summary', 'Mobile (only if recipient consented to share with donors)']);
    foreach ($recipients as $recipient) {
        fputcsv($out, [
            $safeCsv($recipient['display_name']),
            $safeCsv($recipient['public_summary']),
            $safeCsv($recipient['consented_mobile'] ?? ''),
        ]);
    }
    fclose($out);
    exit;
}

$page_title = 'Project spending report | TMTH';
include __DIR__ . '/includes/header.php';
?>
<main class="container py-5" style="max-width: 1040px">
    <p class="text-uppercase small fw-bold text-success mb-1">Donor transparency</p>
    <h1 class="h2"><?= htmlspecialchars((string) ($campaign['title'] ?? 'Project spending report'), ENT_QUOTES, 'UTF-8') ?></h1>
    <p class="text-muted">Project spending and recipient information shared with donors who contributed to this project.</p>
    <?php if ($error !== ''): ?>
        <div class="alert alert-warning" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <a class="btn btn-outline-primary" href="donation_history.php">Back to my donations</a>
    <?php else: ?>
        <p><?= htmlspecialchars((string) ($campaign['short_description'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
        <p><a class="btn btn-outline-secondary btn-sm" href="donor_project_report.php?campaign=<?= (int) $campaign['id'] ?>&amp;export=csv">Download this report as CSV</a></p>
        <?php if ($undisclosedExpenseAmount > 0.009): ?>
            <div class="alert alert-warning">Some project expenses are not yet itemized in this donor report: ৳<?= number_format($undisclosedExpenseAmount, 2) ?>. TMTH’s overall spending total includes them.</div>
        <?php endif; ?>
        <div class="alert alert-info">
            Project funds are pooled. “Estimated amount spent from your donations” is allocated in proportion to your verified project donations and the project's total posted income. It is an allocation estimate, not a claim that particular cash notes were individually traced.
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-3"><div class="card h-100"><div class="card-body"><div class="small text-muted">Your verified donations</div><strong>৳<?= number_format($donorAmount, 2) ?></strong></div></div></div>
            <div class="col-md-3"><div class="card h-100"><div class="card-body"><div class="small text-muted">Total project income</div><strong>৳<?= number_format($projectIncome, 2) ?></strong></div></div></div>
            <div class="col-md-3"><div class="card h-100"><div class="card-body"><div class="small text-muted">Total project spending</div><strong>৳<?= number_format($projectSpent, 2) ?></strong></div></div></div>
            <div class="col-md-3"><div class="card h-100"><div class="card-body"><div class="small text-muted">Estimated spend allocated to you</div><strong>৳<?= number_format($allocatedSpend, 2) ?></strong><div class="small text-muted">Estimated balance: ৳<?= number_format($remainingAllocation, 2) ?></div></div></div></div>
        </div>

        <section class="card shadow-sm mb-4">
            <div class="card-body">
                <h2 class="h5">Published spending details</h2>
                <?php if (!$expenses): ?>
                    <p class="text-muted mb-0">TMTH has not published expense summaries for this project yet.</p>
                <?php else: ?>
                    <div class="table-responsive"><table class="table align-middle">
                        <thead><tr><th>Date</th><th>Category</th><th>Amount</th><th>Public audit note</th></tr></thead>
                        <tbody><?php foreach ($expenses as $expense): ?>
                            <tr>
                                <td><?= htmlspecialchars((string) $expense['entry_date'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string) $expense['category'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td>৳<?= number_format((float) $expense['amount'], 2) ?></td>
                                <td><?= nl2br(htmlspecialchars((string) $expense['public_summary'], ENT_QUOTES, 'UTF-8')) ?></td>
                            </tr>
                        <?php endforeach; ?></tbody>
                    </table></div>
                <?php endif; ?>
            </div>
        </section>

        <section class="card shadow-sm">
            <div class="card-body">
                <h2 class="h5">Recipient updates</h2>
                <p class="small text-muted">Profiles and phone numbers are shown only according to each recipient’s recorded consent. Private application details, NID files, addresses and medical notes are never displayed here.</p>
                <?php if (!$recipients): ?>
                    <p class="text-muted mb-0">No consented recipient profiles have been published for this project.</p>
                <?php else: ?>
                    <div class="row g-3"><?php foreach ($recipients as $recipient): ?>
                        <article class="col-md-6"><div class="border rounded p-3 h-100">
                            <h3 class="h6"><?= htmlspecialchars((string) $recipient['display_name'], ENT_QUOTES, 'UTF-8') ?></h3>
                            <p><?= nl2br(htmlspecialchars((string) $recipient['public_summary'], ENT_QUOTES, 'UTF-8')) ?></p>
                            <?php if (!empty($recipient['consented_mobile'])): ?>
                                <p class="mb-0"><strong>Recipient phone (consented):</strong> <a href="tel:<?= rawurlencode((string) $recipient['consented_mobile']) ?>"><?= htmlspecialchars((string) $recipient['consented_mobile'], ENT_QUOTES, 'UTF-8') ?></a></p>
                            <?php else: ?>
                                <p class="small text-muted mb-0">The recipient has not consented to share a phone number with donors.</p>
                            <?php endif; ?>
                        </div></article>
                    <?php endforeach; ?></div>
                <?php endif; ?>
            </div>
        </section>
        <a class="btn btn-outline-primary mt-4" href="donation_history.php">Back to my donations</a>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>

<?php
require_once 'includes/config.php';
require_once 'includes/tmth_assistant.php';

require_once __DIR__ . '/includes/application_handovers.php';

header('Cache-Control: no-store, private');
$account = tmthDonorAccount($pdo);
$accessDenied = false;
if ($account === null) {
    if (!isLoggedIn() || (empty($_SESSION['password_authenticated']) && !isGuestUser())) {
        redirect('login.php?next=donations');
    }

    // An authenticated non-donor account must not bounce between this page
    // and login.php?next=donations. Show a clear access message instead.
    http_response_code(403);
    $accessDenied = true;
}

$page = max(1, min(100000, (int) filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT)));
$size = 25;
$error = false;
$records = [];
$trackingCode = null;
$handoverSummary = [];
$summary = ['completed_count' => 0, 'completed_amount' => 0, 'pending_count' => 0, 'pending_amount' => 0, 'all_count' => 0];

if (!$accessDenied) {
try {
    $query = $pdo->prepare("
        SELECT
            COUNT(*) AS all_count,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_count,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END), 0) AS completed_amount,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
            COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) AS pending_amount
        FROM donations WHERE donor_id = ?
    ");
    $query->execute([$account]);
    $summary = array_merge($summary, $query->fetch(PDO::FETCH_ASSOC) ?: []);
    $records = tmthDonorRecords($pdo, $account, $size + 1, ($page - 1) * $size);
    try {
        $handoverSummary = tmthHandoverDonorSummary($pdo, $account, array_column($records, 'id'));
    } catch (PDOException $exception) {
        error_log('TMTH handover links unavailable');
    }
    try {
        $trackingCode = tmthDonorTrackingCode($pdo, $account);
    } catch (PDOException $exception) {
        error_log('TMTH donor tracking unavailable; apply sql/donor_tracking.sql');
    }
} catch (PDOException $exception) {
    error_log('TMTH donor history lookup failed');
    http_response_code(503);
    $error = true;
}
}

$page_title = 'My Donations & Tracking';
include 'includes/header.php';
?>
<main class="container py-5 donor-history">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <p class="text-uppercase small fw-bold text-success mb-1">Donor dashboard</p>
            <h1 class="h2 mb-1">My donations</h1>
            <p class="text-muted mb-0">Your donations in one place, with clear verification status.</p>
        </div>
        <a class="btn btn-outline-primary" href="dashboard.php"><i class="fas fa-arrow-left me-2"></i>Back to dashboard</a>
    </div>

    <section class="card border-0 shadow-sm mb-4 tracking-reference-panel" aria-label="Your donor reference">
        <div class="card-body p-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <h2 class="h5 mb-1"><i class="fas fa-fingerprint text-success me-2"></i>Your donor reference</h2>
                <p class="text-muted mb-0">Share this code with TMTH when asking about a donation. It does not open your account.</p>
            </div>
            <?php if ($trackingCode): ?>
                <div class="d-flex align-items-center gap-2">
                    <code id="donorTrackingCode" class="donor-tracking-code"><?= programEscape($trackingCode) ?></code>
                    <button class="btn btn-outline-success" type="button" id="copyDonorCode" aria-label="Copy donor reference"><i class="fas fa-copy me-1"></i>Copy</button>
                </div>
            <?php else: ?>
                <span class="badge text-bg-warning">Reference will appear after setup</span>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($accessDenied): ?>
        <div class="alert alert-warning" role="alert">
            <h2 class="h5">Donor account required</h2>
            <p>This page is available to active donor accounts. You are signed in with an account that does not have donor access.</p>
            <a class="btn btn-outline-primary" href="logout.php">Sign out and switch account</a>
        </div>
    <?php elseif (!$error): ?>
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><p class="text-muted small mb-1">Confirmed donations</p><div class="h4 mb-0">৳<?= number_format((float) $summary['completed_amount'], 2) ?></div><small class="text-muted"><?= (int) $summary['completed_count'] ?> donation(s)</small></div></div></div>
        <div class="col-sm-6 col-xl-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><p class="text-muted small mb-1">Pending verification</p><div class="h4 mb-0">৳<?= number_format((float) $summary['pending_amount'], 2) ?></div><small class="text-muted"><?= (int) $summary['pending_count'] ?> donation(s)</small></div></div></div>
        <div class="col-sm-6 col-xl-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><p class="text-muted small mb-1">All records</p><div class="h4 mb-0"><?= (int) $summary['all_count'] ?></div><small class="text-muted">Including pending and completed</small></div></div></div>
        <div class="col-sm-6 col-xl-3"><div class="card border-0 shadow-sm h-100 d-flex justify-content-center"><div class="card-body d-flex align-items-center"><a class="btn btn-success w-100" href="campaigns.php"><i class="fas fa-heart me-2"></i>Donate again</a></div></div></div>
    </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-warning" role="alert">Donation history is temporarily unavailable. Please try again later.</div>
    <?php elseif (!$records): ?>
        <div class="card border-0 shadow-sm"><div class="card-body text-center py-5">
            <i class="fas fa-heart fa-3x text-success mb-3"></i>
            <h2 class="h5">No donations yet</h2>
            <p class="text-muted">When you donate, the donation and its verification status will appear here.</p>
            <a class="btn btn-primary" href="campaigns.php">Explore campaigns</a>
        </div></div>
    <?php else: ?>
        <div class="card border-0 shadow-sm"><div class="card-body">
            <h2 class="h5 mb-3">Donation records</h2>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <caption class="visually-hidden">Donations linked to your account, newest first</caption>
                    <thead><tr><th scope="col">Date</th><th scope="col">Campaign</th><th scope="col">Amount</th><th scope="col">Payment method</th><th scope="col">Status</th><th scope="col">Project report</th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($records, 0, $size) as $record): ?>
                        <?php $status = strtolower((string) ($record['status'] ?? '')); $badge = $status === 'completed' ? 'success' : ($status === 'pending' ? 'warning text-dark' : 'secondary'); ?>
                        <tr>
                            <td><?= programEscape(substr((string) $record['created_at'], 0, 10)) ?></td>
                            <td><?= programEscape($record['title'] ?: 'General donation') ?></td>
                            <td class="fw-semibold">৳<?= number_format((float) $record['amount'], 2) ?></td>
                            <td><?= programEscape(ucfirst(str_replace('_', ' ', (string) $record['payment_method']))) ?></td>
                            <td><span class="badge bg-<?= $badge ?>"><?= programEscape(ucfirst($status ?: 'unknown')) ?></span></td>
                            <td><?php if (!empty($record['campaign_id']) && !empty($record['has_project_report'])): ?>
                                <a class="btn btn-sm btn-outline-primary" href="donor_project_report.php?campaign=<?= (int) $record['campaign_id'] ?>">View spending report</a>
                            <?php else: ?><span class="small text-muted">Available after accounting verification</span><?php endif; ?>
                            <?php $allocation = $handoverSummary[$record['id']] ?? null; ?>
                            <?php if ($allocation): ?>
                                <div class="small">Allocated to recorded handovers ৳<?= number_format((float) $allocation['allocated_amount'], 2) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($allocation['has_shared_handover'])): ?>
                                <a class="btn btn-sm btn-outline-success" href="donation_handover.php?donation=<?= (int) $record['id'] ?>">View handovers</a>
                            <?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div></div>
    <?php endif; ?>

    <nav class="d-flex justify-content-between mt-4" aria-label="Donation history pages">
        <?php if ($page > 1): ?><a class="btn btn-outline-secondary" href="?page=<?= $page - 1 ?>"><i class="fas fa-chevron-left me-2"></i>Previous</a><?php else: ?><span></span><?php endif; ?>
        <?php if (count($records) > $size): ?><a class="btn btn-outline-secondary" href="?page=<?= $page + 1 ?>">Next<i class="fas fa-chevron-right ms-2"></i></a><?php endif; ?>
    </nav>
</main>
<style>
.tracking-reference-panel { border-radius: 1rem; background: linear-gradient(110deg, #f1faf5, #fff 75%); }
.donor-tracking-code { display: inline-block; padding: .7rem .9rem; border-radius: .6rem; background: #e2f4e9; color: #145c45; font-size: 1.1rem; font-weight: 800; letter-spacing: .1em; white-space: nowrap; }
.donor-history .card { border-radius: .9rem; }
@media (max-width: 575.98px) { .donor-tracking-code { font-size: .95rem; } }
</style>
<script>
(() => {
    const button = document.getElementById('copyDonorCode');
    const code = document.getElementById('donorTrackingCode');
    if (!button || !code) return;
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(code.textContent.trim());
            button.innerHTML = '<i class="fas fa-check me-1"></i>Copied';
        } catch (error) {
            const selection = window.getSelection();
            const range = document.createRange();
            range.selectNodeContents(code);
            selection.removeAllRanges();
            selection.addRange(range);
            button.textContent = 'Select and copy';
        }
    });
})();
</script>
<?php include 'includes/footer.php'; ?>

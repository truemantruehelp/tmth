<?php
require_once 'includes/config.php';
require_once 'includes/tmth_assistant.php';

header('Cache-Control: no-store, private');
$account = tmthDonorAccount($pdo);
if ($account === null) {
    redirect('login.php?next=donations');
}
$page = max(1, min(100000, (int) filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT)));
$size = 25;
$error = false;
try {
    $records = tmthDonorRecords($pdo, $account, $size + 1, ($page - 1) * $size);
} catch (PDOException $exception) {
    error_log('TMTH donor history lookup failed');
    http_response_code(503);
    $records = [];
    $error = true;
}

$page_title = 'Donation History';
include 'includes/header.php';
?>
<main class="container py-5">
    <h1>Your donation history</h1>
    <a href="dashboard.php">Back to dashboard</a>
    <?php if ($error): ?>
        <p class="mt-3" role="alert">Donation history is temporarily unavailable.</p>
    <?php elseif (!$records): ?>
        <p class="mt-3">No donation records on this page.</p>
    <?php else: ?>
        <div class="table-responsive mt-3">
            <table class="table table-striped">
                <caption>Donations linked to your account, newest first</caption>
                <thead><tr><th scope="col">Date</th><th scope="col">Campaign</th><th scope="col">Amount</th><th scope="col">Payment method</th><th scope="col">Status</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($records, 0, $size) as $record): ?>
                    <tr>
                        <td><?= programEscape(substr($record['created_at'], 0, 10)) ?></td>
                        <td><?= programEscape($record['title'] ?: 'General donation') ?></td>
                        <td>BDT <?= number_format((float) $record['amount'], 2) ?></td>
                        <td><?= programEscape(ucfirst(str_replace('_', ' ', $record['payment_method']))) ?></td>
                        <td><?= programEscape(ucfirst($record['status'] ?: 'Unknown')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <nav class="d-flex gap-3" aria-label="Donation history pages">
        <?php if ($page > 1): ?><a href="?page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
        <?php if (count($records) > $size): ?><a href="?page=<?= $page + 1 ?>">Next</a><?php endif; ?>
    </nav>
</main>
<?php include 'includes/footer.php'; ?>

<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/accounting.php';

header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
$access = accountingAccess($pdo);
if ($access === null) {
    http_response_code(403);
    exit('Accounting access required.');
}
$isProgrammeAdmin = $access === 'admin';
$pageTitle = 'Daily Accounting Review';
$today = accountingToday();
$items = [];
$unavailable = false;

try {
    $items['Pending website donations'] = $pdo->query(
        "SELECT d.id, d.amount, DATE(d.created_at) AS recorded FROM donations d
         WHERE d.status = 'pending' ORDER BY d.id LIMIT 50"
    )->fetchAll(PDO::FETCH_ASSOC);
    $items['Completed website donations without a ledger entry'] = $pdo->query(
        "SELECT d.id, d.amount, DATE(d.created_at) AS recorded FROM donations d
         LEFT JOIN tmth_ledger l ON l.donation_id = d.id
         WHERE d.status = 'completed' AND l.id IS NULL ORDER BY d.id LIMIT 50"
    )->fetchAll(PDO::FETCH_ASSOC);
    $items['Expense drafts awaiting posting'] = $pdo->query(
        "SELECT id, amount, entry_date AS recorded FROM tmth_ledger
         WHERE kind = 'expense' AND posted_at IS NULL ORDER BY id LIMIT 50"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    http_response_code(503);
    error_log('TMTH daily Accounting review failed');
    $unavailable = true;
}
require __DIR__ . '/../includes/program_staff_header.php';
?>
<h1>Daily Accounting Review</h1>
<p>Bangladesh date <?= programEscape($today) ?>. The review includes outstanding entries from earlier dates.</p>
<p><a href="accounting.php">Open Accounting</a><?php if ($isProgrammeAdmin): ?> · <a href="donations.php">Open Donations</a><?php endif; ?></p>
<?php if ($unavailable): ?><p role="alert">Some review lists could not be loaded.</p><?php endif; ?>
<?php foreach ($items as $label => $rows): ?>
    <section class="workflow-record">
        <h2><?= programEscape($label) ?></h2>
        <?php if (!$rows): ?>
            <p>No entries waiting.</p>
        <?php else: ?>
            <div class="table-scroll"><table>
                <thead><tr><th scope="col">Record ID</th><th scope="col">Amount (BDT)</th><th scope="col">Recorded date</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr><td><?= (int) $row['id'] ?></td><td><?= number_format((float) $row['amount'], 2) ?></td>
                        <td><?= programEscape($row['recorded']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php if (count($rows) === 50): ?><p>Showing the first 50 entries.</p><?php endif; ?>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
</main></body></html>

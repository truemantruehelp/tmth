<?php

require_once '../includes/config.php';
require_once '../includes/accounting.php';
require_once '../includes/accounting_quick.php';

header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
if (!isLoggedIn() || empty($_SESSION['password_authenticated'])) {
    redirect('../login.php?next=accounting');
}
try {
    $role = accountingAccess($pdo);
} catch (PDOException $exception) {
    http_response_code(503);
    exit('Accounting is temporarily unavailable.');
}
if (!$role) {
    http_response_code(403);
    exit('Accounting access is required.');
}

$quickEmbed = filter_input(INPUT_GET, 'chat') === '1';
if ($quickEmbed) {
    header('Content-Security-Policy: frame-ancestors \'self\'');
    header('X-Frame-Options: SAMEORIGIN');
}
$isAdminAccount = $role === 'admin';
$receiptTypes = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png'];
if ($_SERVER['REQUEST_METHOD'] === 'GET' && filter_has_var(INPUT_GET, 'receipt')) {
    $receiptId = filter_input(INPUT_GET, 'receipt', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $statement = $pdo->prepare('SELECT file_type, file_data FROM tmth_ledger_receipts WHERE ledger_id = ?');
    $statement->execute([$receiptId ?: 0]);
    $receipt = $statement->fetch(PDO::FETCH_ASSOC);
    if (!$receipt || !isset($receiptTypes[$receipt['file_type']])) {
        http_response_code(404);
        exit('Receipt not found.');
    }
    header('Content-Type: ' . $receiptTypes[$receipt['file_type']]);
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="tmth-receipt-' . $receiptId . '.' . $receipt['file_type'] . '"');
    echo $receipt['file_data'];
    exit;
}
$actor = (int) $_SESSION['user_id'];
$_SESSION['accounting_token'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['accounting_token'];
$nonce = bin2hex(random_bytes(16));
$error = '';
$notice = $_SESSION['accounting_notice'] ?? '';
unset($_SESSION['accounting_notice']);
$today = accountingToday();
$quickText = filter_input(INPUT_POST, 'quick_text') ?? '';
$quickDate = filter_input(INPUT_POST, 'quick_date') ?? $today;
$quickPreview = [];
$quickSignature = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($token, (string) filter_input(INPUT_POST, 'token'))) {
        http_response_code(403);
        exit('Refresh the page and try again.');
    }
    try {
        $action = filter_input(INPUT_POST, 'action');
        if ($action !== 'quick_preview') {
            $pdo->beginTransaction();
        }
        switch ($action) {
            case 'quick_preview':
            case 'quick_save':
                $entries = accountingQuickEntries($quickText, $quickDate);
                $quickNonce = (string) filter_input(INPUT_POST, 'quick_nonce');
                if (!preg_match('/\A[a-f0-9]{32}\z/', $quickNonce)) {
                    throw new InvalidArgumentException('Refresh the page and try again.');
                }
                $signature = hash_hmac('sha256', $quickNonce . "\n" . $quickDate . "\n" . $quickText, $token);
                if ($action === 'quick_preview') {
                    $quickPreview = $entries;
                    $quickSignature = $signature;
                    break;
                }
                if (!hash_equals($signature, (string) filter_input(INPUT_POST, 'quick_signature'))) {
                    throw new InvalidArgumentException('Review the updated entries before saving.');
                }
                foreach ($entries as $index => $entry) {
                    try {
                        accountingSaveDraft($pdo, $entry, $actor, hash_hmac('sha256', $signature . ':' . $index, $token), true);
                    } catch (InvalidArgumentException $exception) {
                        throw new InvalidArgumentException('Entry ' . ($index + 1) . ': ' . $exception->getMessage());
                    }
                }
                break;
            case 'draft':
                $nonce = (string) filter_input(INPUT_POST, 'nonce');
                if (!preg_match('/\A[a-f0-9]{32}\z/', $nonce)) {
                    throw new InvalidArgumentException('Refresh the page and try again.');
                }
                accountingSaveDraft($pdo, $_POST, $actor, hash_hmac('sha256', $nonce, $token));
                break;
            case 'receipt':
                $entryId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $file = $_FILES['receipt_file'] ?? [];
                if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
                    $file['size'] < 1 || $file['size'] > 2 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) {
                    throw new InvalidArgumentException('Choose a JPEG, PNG or PDF receipt up to 2 MB.');
                }
                if (!class_exists('finfo')) {
                    throw new InvalidArgumentException('Receipt uploads require PHP Fileinfo.');
                }
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
                $type = array_search($mime, $receiptTypes, true);
                $data = file_get_contents($file['tmp_name'], false, null, 0, 2 * 1024 * 1024 + 1);
                if ($type === false || $data === false || strlen($data) !== $file['size']) {
                    throw new InvalidArgumentException('Choose a readable JPEG, PNG or PDF receipt.');
                }
                $statement = $pdo->prepare('SELECT created_by, posted_at FROM tmth_ledger WHERE id = ? FOR UPDATE');
                $statement->execute([$entryId ?: 0]);
                $draft = $statement->fetch(PDO::FETCH_ASSOC);
                if (!$draft || $draft['posted_at'] !== null || (!$isAdminAccount && (int) $draft['created_by'] !== $actor)) {
                    throw new InvalidArgumentException('Attach receipts to your own unposted drafts. Administrators can attach to any draft.');
                }
                $statement = $pdo->prepare(
                    'INSERT INTO tmth_ledger_receipts (ledger_id, file_type, file_data, uploaded_by)
                     VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE file_type = VALUES(file_type), file_data = VALUES(file_data),
                         uploaded_by = VALUES(uploaded_by), uploaded_at = CURRENT_TIMESTAMP'
                );
                $statement->bindValue(1, $entryId, PDO::PARAM_INT);
                $statement->bindValue(2, $type);
                $statement->bindValue(3, $data, PDO::PARAM_LOB);
                $statement->bindValue(4, $actor, PDO::PARAM_INT);
                $statement->execute();
                break;
            case 'post':
            case 'reverse':
            case 'discard':
                if (!$isAdminAccount) {
                    throw new InvalidArgumentException('An administrator must approve this action.');
                }
                accountingUpdate($pdo, $action, (int) filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT),
                    $actor, trim((string) filter_input(INPUT_POST, 'reason')));
                break;
            case 'assign':
            case 'revoke':
                if (!$isAdminAccount) {
                    throw new InvalidArgumentException('Administrator access is required.');
                }
                $userId = (int) filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
                if ($action === 'assign') {
                    $statement = $pdo->prepare(
                        "INSERT INTO tmth_accountants (user_id)
                         SELECT id FROM users WHERE id = ? AND role = 'user' AND status = 'active'
                         AND COALESCE(is_guest, 0) = 0"
                    );
                    $statement->execute([$userId]);
                    if (!$statement->rowCount()) {
                        throw new InvalidArgumentException('Use the ID of an active regular account.');
                    }
                } else {
                    $pdo->prepare('DELETE FROM tmth_accountants WHERE user_id = ?')->execute([$userId]);
                }
                break;
            case 'activity':
                if (!$isAdminAccount) {
                    throw new InvalidArgumentException('Administrator access is required.');
                }
                $activity = workflowFields([
                    'activity_reference' => ['Enter a unique activity reference.', 100, true],
                    'title' => ['Enter the activity title.', 180, true],
                    'completed_on' => ['Enter the completion date.', 10, true],
                ]);
                if (!workflowDate($activity['completed_on']) || $activity['completed_on'] > $today) {
                    throw new InvalidArgumentException('Enter a valid completion date through today.');
                }
                $pdo->prepare(
                    'INSERT INTO tmth_completed_activities (reference, title, completed_on, recorded_by) VALUES (?, ?, ?, ?)'
                )->execute([...array_values($activity), $actor]);
                break;
            default:
                throw new InvalidArgumentException('Unknown accounting action.');
        }
        if ($action !== 'quick_preview') {
            $pdo->commit();
            $_SESSION['accounting_notice'] = $action === 'quick_save'
                ? count($entries) . ' drafts saved for administrator review.'
                : 'Saved successfully.';
            redirect($quickEmbed ? 'accounting.php?chat=1#quick-entry'
                : (in_array($action, ['quick_save', 'receipt'], true) ? 'accounting.php#drafts' : 'accounting.php'));
        }
    } catch (InvalidArgumentException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception->getMessage() ?: 'Check the required fields and try again.';
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception->getCode() === '23000'
            ? 'That record, receipt, or submission already exists.'
            : 'The accounting change could not be saved. Try again.';
        error_log('TMTH accounting write failed: ' . $exception->getCode());
    }
}

$from = filter_input(INPUT_GET, 'from') ?: substr($today, 0, 7) . '-01';
$to = filter_input(INPUT_GET, 'to') ?: $today;
if (!workflowDate($from) || !workflowDate($to) || $from > $to) {
    http_response_code(400);
    exit('Enter a valid date range.');
}

$events = accountingEvents();
$parameters = [$from, $to];
$totals = $pdo->prepare(
    "SELECT campaign_id, CASE WHEN campaign_id IS NULL THEN 'Unassigned' ELSE MAX(campaign_title) END AS project,
        SUM(CASE WHEN kind <> 'expense' THEN movement ELSE 0 END) AS income,
        SUM(CASE WHEN kind = 'expense' THEN movement ELSE 0 END) AS expenses,
        SUM(CASE WHEN kind = 'expense' THEN -movement ELSE movement END) AS net
     FROM ($events) entries WHERE event_date BETWEEN ? AND ?
     GROUP BY campaign_id WITH ROLLUP"
);
$totals->execute($parameters);
$summary = $totals->fetchAll(PDO::FETCH_ASSOC);
$overall = array_pop($summary) ?: ['income' => '0', 'expenses' => '0', 'net' => '0'];

$detailSql = "SELECT entries.*, EXISTS (SELECT 1 FROM tmth_ledger_receipts r WHERE r.ledger_id = entries.id) AS has_receipt
    FROM ($events) entries WHERE event_date BETWEEN ? AND ? ORDER BY event_date DESC, id DESC, event";
if (filter_input(INPUT_GET, 'export') === 'csv') {
    $details = $pdo->prepare($detailSql);
    $details->execute($parameters);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="tmth-ledger.csv"');
    $out = fopen('php://output', 'w');
    $fields = ['event_date', 'id', 'event', 'kind', 'category', 'movement', 'payment_method', 'reference',
        'notes', 'campaign_id', 'campaign_title', 'donation_id', 'created_by', 'created_at', 'posted_by',
        'posted_at', 'reversal_by', 'reversal_at', 'reversal_reason'];
    fputcsv($out, $fields, ',', '"', '');
    while ($row = $details->fetch(PDO::FETCH_ASSOC)) {
        $cells = [];
        foreach ($fields as $field) {
            $cells[] = $field === 'movement' ? $row[$field] : accountingCsvCell($row[$field]);
        }
        fputcsv($out, $cells, ',', '"', '');
    }
    fclose($out);
    exit;
}

$page = max(1, min(1000000, (int) filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT)));
$offset = ($page - 1) * 50;
$details = $pdo->prepare("$detailSql LIMIT 51 OFFSET $offset");
$details->execute($parameters);
$rows = $details->fetchAll(PDO::FETCH_ASSOC);
$hasNext = count($rows) > 50;
$drafts = $pdo->query('SELECT l.*, EXISTS (SELECT 1 FROM tmth_ledger_receipts r WHERE r.ledger_id = l.id) AS has_receipt
    FROM tmth_ledger l WHERE l.posted_at IS NULL ORDER BY l.id')->fetchAll(PDO::FETCH_ASSOC);
$projects = $pdo->query('SELECT id, title FROM campaigns ORDER BY title')->fetchAll(PDO::FETCH_ASSOC);
$accountants = $isAdminAccount
    ? $pdo->query('SELECT u.id, u.name FROM tmth_accountants a JOIN users u ON u.id = a.user_id ORDER BY u.name')->fetchAll(PDO::FETCH_ASSOC)
    : [];
$unreconciled = $pdo->query(
    "SELECT d.id, d.donor_id, d.amount, d.payment_method, d.transaction_id, d.created_at, d.status, d.campaign_id
     FROM donations d LEFT JOIN tmth_ledger l ON l.donation_id = d.id
     WHERE l.id IS NULL AND d.status IN ('pending', 'completed') ORDER BY d.id DESC LIMIT 25"
)->fetchAll(PDO::FETCH_ASSOC);

function ledgerEscape($value): string
{
    return programEscape((string) $value);
}

function ledgerMoney($value): string
{
    return number_format((float) $value, 2);
}

$query = http_build_query(['from' => $from, 'to' => $to]);
$todayQuery = http_build_query(['from' => $today, 'to' => $today]);
$isDailyClose = $from === $today && $to === $today;
$todayDraftCount = count(array_filter($drafts, static fn(array $row): bool => $row['entry_date'] === $today));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Accounting | TMTH staff</title>
    <link rel="stylesheet" href="../assets/css/program-staff.css">
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<?php if (!$quickEmbed): ?>
<header class="masthead"><div class="wrap">
    <strong>True Man True Help</strong>
    <nav aria-label="Staff navigation">
        <?php if ($isAdminAccount): ?><a href="index.php">Admin dashboard</a><a href="users.php">Users</a><?php endif; ?>
        <a href="../logout.php">Sign out</a>
    </nav>
</div></header>
<?php endif; ?>
<main class="wrap" id="main-content" tabindex="-1">
<?php if (!$quickEmbed): ?><h1>Accounting</h1><?php endif; ?>
<?php if ($error): ?><p class="notice error" role="alert"><?= ledgerEscape($error) ?></p><?php endif; ?>
<?php if ($notice): ?><p class="notice" role="status"><?= ledgerEscape($notice) ?></p><?php endif; ?>

<section aria-labelledby="quick-entry">
<h2 id="quick-entry">Quick daily entry</h2>
<p>Paste one transaction per line using the format below, or paste matching columns from a spreadsheet. Reference and donor name are optional.</p>
<p><code>Type | Amount | Method | Purpose | Reference | Donor name</code><br>
<code>অনুদান | ১০০০ | বিকাশ | চিকিৎসা সহায়তা</code><br>
<code>expense | 750 | cash | PM</code></p>
<p>Types are donation, income and expense. Payment methods are cash, bKash, bank, PayPal, Stripe and other.</p>
<details>
    <summary>Category shortcuts</summary>
    <p>Use a shortcut in either case, or type a custom purpose.</p>
    <ul>
        <?php foreach (accountingQuickCategories() as $shortcut => $category): ?>
            <li><code><?= ledgerEscape($shortcut) ?></code> <?= ledgerEscape($category) ?></li>
        <?php endforeach; ?>
    </ul>
</details>
<form method="post" action="<?= $quickEmbed ? '?chat=1#quick-entry' : '#quick-entry' ?>" class="workflow-form">
    <input type="hidden" name="token" value="<?= $token ?>">
    <input type="hidden" name="quick_nonce" value="<?= ledgerEscape(filter_input(INPUT_POST, 'quick_nonce') ?: $nonce) ?>">
    <input type="hidden" name="quick_signature" value="<?= $quickSignature ?>">
    <label>Transaction date <input type="date" name="quick_date" value="<?= ledgerEscape($quickDate) ?>" max="<?= $today ?>" required></label>
    <label>Transactions <textarea name="quick_text" rows="5" maxlength="20000" required><?= ledgerEscape($quickText) ?></textarea></label>
    <div><button name="action" value="quick_preview">Review entries</button></div>
    <?php if ($quickPreview): ?>
        <div class="table-scroll"><table>
            <thead><tr><th>Type</th><th>Amount (BDT)</th><th>Method</th><th>Purpose</th><th>Reference</th><th>Donor</th></tr></thead>
            <tbody><?php foreach ($quickPreview as $entry): ?>
                <tr><td><?= ledgerEscape(ucfirst($entry['kind'])) ?></td><td><?= ledgerMoney($entry['amount']) ?></td>
                    <td><?= ledgerEscape($entry['method']) ?></td><td><?= ledgerEscape($entry['category']) ?></td>
                    <td><?= ledgerEscape($entry['reference'] ?: 'Auto-generated internal reference') ?></td>
                    <td><?= ledgerEscape($entry['notes']) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <button name="action" value="quick_save">Save <?= count($quickPreview) ?> drafts</button>
    <?php endif; ?>
</form>
</section>
<?php if ($quickEmbed): ?>
    <p><a href="accounting.php?<?= ledgerEscape($todayQuery) ?>#ledger-report" target="_top">Open daily close</a>
        · <a href="accounting.php#drafts" target="_top">Review drafts or attach receipts</a></p>
<?php else: ?>

<h2 id="ledger-report"><?= $isDailyClose ? 'Daily close' : 'Ledger report' ?></h2>
<?php if (!$isDailyClose): ?>
    <p><a href="?<?= ledgerEscape($todayQuery) ?>#ledger-report">Open daily close</a></p>
<?php else: ?>
    <p>Bangladesh date <?= ledgerEscape($today) ?>.
        <a href="#drafts"><?= $todayDraftCount ?> <?= $todayDraftCount === 1 ? 'draft' : 'drafts' ?> dated today awaiting review</a>.
        Posted totals include reversals recorded today.</p>
<?php endif; ?>
<form method="get" class="filters">
    <label>From <input type="date" name="from" value="<?= ledgerEscape($from) ?>" required></label>
    <label>Through <input type="date" name="to" value="<?= ledgerEscape($to) ?>" required></label>
    <button>Filter</button>
    <a href="?<?= ledgerEscape($query) ?>&amp;export=csv">Export CSV</a>
    <a href="statement.php">TMTH Accounts Statement</a>
    <?php if ($isAdminAccount): ?><a href="monthly_statement.php">Send monthly ledger to donors</a><?php endif; ?>
</form>
<p><strong>Posted income</strong> BDT <?= ledgerMoney($overall['income']) ?> ·
    <strong>Posted expenses</strong> BDT <?= ledgerMoney($overall['expenses']) ?> ·
    <strong>Net movement</strong> BDT <?= ledgerMoney($overall['net']) ?></p>
<details>
    <summary>Project breakdown</summary>
    <div class="table-scroll"><table>
        <thead><tr><th>Project</th><th>Income (BDT)</th><th>Expenses (BDT)</th><th>Net (BDT)</th></tr></thead>
        <tbody>
        <?php foreach ($summary as $project): ?>
            <tr><td><?= ledgerEscape($project['project']) ?></td>
                <td><?= ledgerMoney($project['income']) ?></td><td><?= ledgerMoney($project['expenses']) ?></td>
                <td><?= ledgerMoney($project['net']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</details>

<h2 id="donation-reconciliation">New draft or website donation reconciliation</h2>
<p>Click a donation ID in the list below to fill this form. Confirm the payment date, enter a category and add a receipt reference if it is missing. You can also enter the website donation ID manually.</p>
<form method="post" class="filters" id="accounting-draft-form">
    <p id="accounting-donation-selection" role="status" hidden></p>
    <input type="hidden" name="token" value="<?= $token ?>">
    <input type="hidden" name="nonce" value="<?= $nonce ?>">
    <input type="hidden" name="action" value="draft">
    <label>Transaction date <input type="date" name="entry_date" value="<?= $today ?>" required></label>
    <label>Type <select name="kind"><option value="donation">Donation</option><option value="income">Other income</option><option value="expense">Expense</option></select></label>
    <label>Category <input name="category" maxlength="80" required></label>
    <label>Amount (BDT) <input name="amount" inputmode="decimal" maxlength="13"></label>
    <label>Payment method <select name="method"><option value="">Select method</option>
        <?php foreach (['bank_transfer' => 'Bank transfer', 'cash' => 'Cash', 'bikash' => 'bKash', 'paypal' => 'PayPal', 'stripe' => 'Stripe', 'other' => 'Other'] as $value => $label): ?>
            <option value="<?= $value ?>"><?= $label ?></option>
        <?php endforeach; ?>
    </select></label>
    <label>Receipt or reference <input name="reference" maxlength="255"></label>
    <label>Project <select name="campaign_id"><option value="">Unassigned</option>
        <?php foreach ($projects as $project): ?><option value="<?= (int) $project['id'] ?>"><?= ledgerEscape($project['title']) ?></option><?php endforeach; ?>
    </select></label>
    <label>Website donation ID <input type="number" min="1" name="donation_id"></label>
    <label>Donor account ID <input type="number" min="1" name="donor_id"></label>
    <label>Notes <input name="notes" maxlength="2000"></label>
    <button>Save draft</button>
</form>

<details>
    <summary>Recent website donations awaiting reconciliation</summary>
    <div class="table-scroll"><table>
        <thead><tr><th>ID</th><th>Donor account</th><th>Amount (BDT)</th><th>Receipt</th><th>Method</th><th>Recorded</th><th>Website status</th></tr></thead>
        <tbody>
        <?php foreach ($unreconciled as $donation): ?>
            <tr><td>
                <button type="button" class="reconcile-donation"
                    aria-label="Fill form for website donation <?= (int) $donation['id'] ?>"
                    data-id="<?= (int) $donation['id'] ?>"
                    data-donor="<?= ledgerEscape($donation['donor_id']) ?>"
                    data-amount="<?= ledgerEscape($donation['amount']) ?>"
                    data-method="<?= ledgerEscape($donation['payment_method']) ?>"
                    data-project="<?= ledgerEscape($donation['campaign_id']) ?>"
                    data-receipt="<?= ledgerEscape($donation['transaction_id']) ?>"><?= (int) $donation['id'] ?></button>
            </td><td><?= ledgerEscape($donation['donor_id']) ?></td>
                <td><?= ledgerMoney($donation['amount']) ?></td><td><?= ledgerEscape($donation['transaction_id']) ?></td>
                <td><?= ledgerEscape($donation['payment_method']) ?></td><td><?= ledgerEscape($donation['created_at']) ?></td>
                <td><?= ledgerEscape($donation['status']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</details>

<h2 id="drafts">Drafts awaiting administrator review</h2>
<?php if (!$drafts): ?><p>No entries are awaiting review.</p><?php endif; ?>
<?php foreach ($drafts as $row): ?>
    <article class="workflow-record">
        <strong>#<?= (int) $row['id'] ?> · <?= ledgerEscape($row['kind']) ?> · BDT <?= ledgerMoney($row['amount']) ?></strong>
        <p><?= ledgerEscape(implode(' · ', array_filter([$row['entry_date'], $row['category'], $row['payment_method'], $row['reference'], $row['campaign_title'], $row['notes']]))) ?></p>
        <p>Created by account <?= (int) $row['created_by'] ?> on <?= ledgerEscape($row['created_at']) ?>.
        <?php if ($row['donation_id']): ?> Website donation #<?= (int) $row['donation_id'] ?>.<?php endif; ?>
        <?php if ($row['donor_id']): ?> Donor account #<?= (int) $row['donor_id'] ?>.<?php endif; ?></p>
        <?php if ($row['has_receipt']): ?>
            <p><a href="?receipt=<?= (int) $row['id'] ?>">Download receipt</a></p>
        <?php endif; ?>
        <?php if ($isAdminAccount || (int) $row['created_by'] === $actor): ?>
            <form method="post" enctype="multipart/form-data" class="status-form">
                <input type="hidden" name="token" value="<?= $token ?>">
                <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                <label>Receipt (JPEG, PNG or PDF, up to 2 MB)
                    <input type="file" name="receipt_file" accept="image/jpeg,image/png,application/pdf" required>
                </label>
                <button name="action" value="receipt"><?= $row['has_receipt'] ? 'Replace receipt' : 'Attach receipt' ?></button>
            </form>
        <?php endif; ?>
        <?php if ($isAdminAccount): ?>
            <form method="post" class="status-form">
                <input type="hidden" name="token" value="<?= $token ?>">
                <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                <button name="action" value="post">Verify and post</button>
                <button name="action" value="discard">Discard draft</button>
            </form>
        <?php endif; ?>
    </article>
<?php endforeach; ?>

<h2>Posted ledger</h2>
<div class="table-scroll"><table>
    <thead><tr><th>Date and entry</th><th>Transaction</th><th>Amount (BDT)</th><th>Details and audit</th></tr></thead>
    <tbody>
    <?php foreach (array_slice($rows, 0, 50) as $row): ?>
        <tr>
            <td><?= ledgerEscape($row['event_date']) ?><br>#<?= (int) $row['id'] ?> <?= ledgerEscape($row['event']) ?></td>
            <td><?= ledgerEscape($row['kind']) ?> · <?= ledgerEscape($row['category']) ?><br><?= ledgerEscape($row['campaign_title']) ?></td>
            <td><?= ledgerMoney($row['movement']) ?></td>
            <td>
                <?= ledgerEscape($row['payment_method']) ?> · <?= ledgerEscape($row['reference']) ?><br>
                <?= ledgerEscape($row['notes']) ?><br>
                <?php if ($row['has_receipt']): ?><a href="?receipt=<?= (int) $row['id'] ?>">Download receipt</a><br><?php endif; ?>
                <?php if ($row['donation_id']): ?>Website donation #<?= (int) $row['donation_id'] ?><br><?php endif; ?>
                Created by #<?= (int) $row['created_by'] ?> on <?= ledgerEscape($row['created_at']) ?><br>
                Posted by #<?= (int) $row['posted_by'] ?> on <?= ledgerEscape($row['posted_at']) ?><br>
                <?php if ($row['reversal_at']): ?>
                    Reversed by #<?= (int) $row['reversal_by'] ?> on <?= ledgerEscape($row['reversal_at']) ?>.
                    <?= ledgerEscape($row['reversal_reason']) ?>
                <?php elseif ($isAdminAccount): ?>
                    <form method="post" class="status-form">
                        <input type="hidden" name="token" value="<?= $token ?>">
                        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                        <label>Reversal reason <input name="reason" maxlength="500" required></label>
                        <button name="action" value="reverse">Record reversal</button>
                    </form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<nav class="pagination" aria-label="Ledger pages">
    <?php if ($page > 1): ?><a href="?<?= ledgerEscape($query) ?>&amp;page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
    <?php if ($hasNext): ?><a href="?<?= ledgerEscape($query) ?>&amp;page=<?= $page + 1 ?>">Next</a><?php endif; ?>
</nav>

<?php if ($isAdminAccount): ?>
<h2>Accountant access</h2>
<form method="post" class="filters">
    <input type="hidden" name="token" value="<?= $token ?>">
    <label>User ID <input type="number" name="user_id" min="1" required></label>
    <button name="action" value="assign">Grant accountant access</button>
    <button name="action" value="revoke">Remove access</button>
</form>
<ul><?php foreach ($accountants as $accountant): ?>
    <li>#<?= (int) $accountant['id'] ?> <?= ledgerEscape($accountant['name']) ?></li>
<?php endforeach; ?></ul>

<h2>Record a completed activity</h2>
<form method="post" class="filters">
    <input type="hidden" name="token" value="<?= $token ?>">
    <label>Activity reference <input name="activity_reference" maxlength="100" required></label>
    <label>Activity title <input name="title" maxlength="180" required></label>
    <label>Completion date <input type="date" name="completed_on" max="<?= $today ?>" required></label>
    <button name="action" value="activity">Record activity</button>
</form>
<?php endif; ?>
<?php endif; ?>
</main>
<script>
const draftForm = document.getElementById('accounting-draft-form');
if (draftForm) {
    const fields = draftForm.elements;
    const selection = document.getElementById('accounting-donation-selection');
    document.querySelectorAll('.reconcile-donation').forEach((button) => {
        button.addEventListener('click', () => {
            const donation = button.dataset;
            if (fields.donation_id.value !== donation.id) {
                fields.category.value = '';
                fields.notes.value = '';
                fields.reference.value = donation.receipt;
            }
            fields.kind.value = 'donation';
            fields.donation_id.value = donation.id;
            fields.donor_id.value = '';
            fields.amount.value = donation.amount;
            fields.method.value = donation.method;
            fields.campaign_id.value = donation.project;

            const donor = donation.donor ? ' for donor account #' + donation.donor : '';
            selection.textContent = 'Website donation #' + donation.id + ' selected' + donor + '. Confirm the payment date before saving.';
            selection.hidden = false;
            document.getElementById('donation-reconciliation').scrollIntoView({ block: 'start' });
            fields.category.focus({ preventScroll: true });
        });
    });
}
</script>
</body>
</html>

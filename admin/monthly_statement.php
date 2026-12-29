<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/accounting.php';
require_once __DIR__ . '/../includes/monthly_statement.php';
header('Cache-Control: no-store, private');
header('X-Frame-Options: DENY');
if (accountingAccess($pdo) !== 'admin') {
    http_response_code(403);
    exit('Administrator access required.');
}
$last = (new DateTimeImmutable(accountingToday()))->modify('first day of previous month')->format('Y-m');
$month = $_GET['month'] ?? $last;
if (!is_string($month) || !preg_match('/^[0-9]{4}-[0-9]{2}$/D', $month)
    || !workflowDate($month . '-01') || $month > $last) {
    http_response_code(400);
    exit('Choose a completed month.');
}
$from = $month . '-01';
$to = (new DateTimeImmutable($from))->format('Y-m-t');
$actor = (int) $_SESSION['user_id'];
$token = $_SESSION['monthly_token'][$actor] ??= bin2hex(random_bytes(32));
try {
    $lookup = $pdo->prepare('SELECT body FROM tmth_monthly_statement WHERE period=?');
    $lookup->execute([$month]);
    $saved = $lookup->fetchColumn();
    $body = $saved ?: monthlyBody($pdo, $from, $to);
    if (!$saved) {
        $recipients = monthlyRecipients($pdo->query(monthlyDonors() . ' ORDER BY u.id'));
        $digest = hash('sha256', $body . json_encode($recipients));
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!is_string($_POST['token'] ?? null) || !hash_equals($token, $_POST['token'])) {
            http_response_code(403);
            exit('Refresh and try again.');
        }
        $action = $_POST['action'] ?? '';
        if (!$saved && $action === 'approve' && $recipients && ($_POST['digest'] ?? '') === $digest) {
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO tmth_monthly_statement(period,body,approved_by) VALUES (?,?,?)')
                ->execute([$month, $body, $actor]);
            $insert = $pdo->prepare('INSERT INTO tmth_statement_delivery(period,recipient_hash,user_id) VALUES (?,?,?)');
            foreach ($recipients as $hash => $id) $insert->execute([$month, $hash, $id]);
            $pdo->commit();
        } elseif ($saved && $action === 'retry') {
            $pdo->prepare("UPDATE tmth_statement_delivery SET state='queued' WHERE period=? AND state='failed'")
                ->execute([$month]);
        } elseif ($saved && $action === 'send') {
            monthlyDeliverOne($pdo, $month, $body);
            header('Content-Type: application/json');
            $count = $pdo->prepare("SELECT COUNT(*) FROM tmth_statement_delivery WHERE period=? AND state='queued'");
            $count->execute([$month]);
            exit(json_encode(['remaining' => (int) $count->fetchColumn()]));
        } else {
            http_response_code(409);
            exit('The statement or recipient list changed. Refresh and review again.');
        }
        $_SESSION['monthly_start'][$actor] = $month;
        redirect("monthly_statement.php?month=$month");
    }
    $startDelivery = ($_SESSION['monthly_start'][$actor] ?? null) === $month;
    unset($_SESSION['monthly_start'][$actor]);
    $counts = $pdo->prepare('SELECT state, COUNT(*) FROM tmth_statement_delivery WHERE period=? GROUP BY state');
    $counts->execute([$month]);
    $stats = $counts->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(503);
    exit('Monthly statements unavailable. Check the monthly statements migration and reload.');
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Monthly donor ledger</title>
<style>
body{max-width:70rem;margin:2rem auto;padding:0 4%;font:16px/1.6 system-ui;color:#173643}
pre{overflow:auto;padding:1rem;background:#eef6f5}button,input{padding:.6rem;font:inherit}
button{background:#006252;color:white;border:none;border-radius:.4rem;cursor:pointer}
</style></head><body>
<a href="accounting.php">Back to Accounting</a>
<h1>Monthly donor ledger</h1>
<form><label>Completed month <input type="month" name="month" value="<?= $month ?>" max="<?= $last ?>" required></label>
<button>Review month</button></form>
<p>Each active registered donor with a valid email and an unreversed posted donation receives one individual email. Keep this page open during delivery. You can resume later.</p>
<pre><?= htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></pre>
<form method="post" action="?month=<?= $month ?>">
<input type="hidden" name="token" value="<?= $token ?>">
<?php if (!$saved): ?>
<input type="hidden" name="digest" value="<?= $digest ?>">
<button name="action" value="approve" <?= !$recipients ? 'disabled' : '' ?>>Approve and send to <?= count($recipients) ?> donors</button>
<?php else: ?>
<p><?php foreach (['sent','queued','sending','failed','skipped'] as $state): ?>
<?= ucfirst($state) ?> <?= (int) ($stats[$state] ?? 0) ?> &nbsp;
<?php endforeach; ?></p>
<?php if (!empty($stats['failed'])): ?><button name="action" value="retry">Retry failed emails</button><?php endif; ?>
<?php if (!empty($stats['queued'])): ?>
<button type="button" id="resume">Resume delivery</button><p id="progress" role="status"></p>
<script>
const resume = document.getElementById('resume'), progress = document.getElementById('progress');
resume.onclick = async () => {
    resume.disabled = true;
    progress.textContent = 'Sending individual emails…';
    try {
        while (true) {
            const data = new FormData(resume.form);
            data.set('action','send');
            const response = await fetch(resume.form.action, {method:'POST',body:data});
            if (!response.ok) throw Error();
            const {remaining} = await response.json();
            if (!remaining) return location.replace(resume.form.action);
            progress.textContent = remaining + ' emails remaining';
        }
    } catch {
        progress.textContent = 'Delivery interrupted. Reload to check progress.';
    }
};
<?php if ($startDelivery): ?>resume.click();<?php endif; ?>
</script>
<?php endif; endif; ?>
</form></body></html>

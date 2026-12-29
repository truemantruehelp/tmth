<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/accounting.php';
require_once __DIR__ . '/../includes/accounts_statement.php';
require_once __DIR__ . '/../includes/program_notifications.php';

header('Cache-Control: no-store, private');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
$today = accountingToday();
$start = $_GET['from'] ?? '';
$from = $start === '' ? '1000-01-01' : $start;
$to = $_GET['to'] ?? $today;
if (!is_string($from) || !is_string($to) || !preg_match('~^[0-9-]{10}$~D', $from) || !preg_match('~^[0-9-]{10}$~D', $to)
    || !workflowDate($from) || !workflowDate($to)
    || $from > $to || $to > $today) {
    http_response_code(400);
    exit('Choose a valid date range ending today or earlier.');
}

try {
    if (!accountingAccess($pdo)) {
        http_response_code(403);
        exit('Accounting access is required.');
    }
    $events = accountingEvents();
    $query = $pdo->prepare("SELECT event_date, id, event, kind, category, campaign_title,
        ROUND(movement * 100, 0) AS poisha FROM ($events) movements
        WHERE event_date <= ? ORDER BY event_date, id, event");
    $query->execute([$to]);
    $body = tmthAccountsStatement($query, $from, $to);
    $actor = (int) $_SESSION['user_id'];
    $notice = $_SESSION['accounts_notice'][$actor] ?? '';
    unset($_SESSION['accounts_notice'][$actor]);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_SESSION['accounts_token'][$actor] ?? null;
        if (!$token || !is_string($_POST['token'] ?? null) || !hash_equals($token, $_POST['token'])) {
            http_response_code(403);
            exit('Refresh the statement and try again.');
        }
        unset($_SESSION['accounts_token'][$actor]);
        $notice = 'Please wait one minute between email requests.';
        if (time() - ($_SESSION['accounts_attempt'][$actor] ?? 0) >= 60) {
            $_SESSION['accounts_attempt'][$actor] = time();
            $recipient = $pdo->prepare('SELECT email FROM users WHERE id = ?');
            $recipient->execute([$actor]);
            $email = trim((string) $recipient->fetchColumn());
            $notice = filter_var($email, FILTER_VALIDATE_EMAIL)
                && sendTmthEmail(tmthMailConfig(), $email, 'TMTH accounts statement', $body)
                ? 'Statement sent to your registered email.' : 'Unable to send. Check your registered email and mail settings.';
        }
        $_SESSION['accounts_notice'][$actor] = $notice;
        redirect('statement.php?' . http_build_query(['from' => $start, 'to' => $to]));
    }
    $_SESSION['accounts_token'][$actor] ??= bin2hex(random_bytes(32));
} catch (PDOException $exception) {
    http_response_code(503);
    exit('Accounting is temporarily unavailable.');
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>TMTH Accounts Statement</title>
<style>
body{font:16px/1.6 system-ui;color:#173643;max-width:76rem;margin:auto;padding:2rem 5%}
form{display:flex;gap:1rem;align-items:end;flex-wrap:wrap;margin:1rem 0}
input,button{display:block;font:inherit;padding:.45rem;border:1px solid #678;border-radius:.4rem}
button{background:#006252;color:white;padding-inline:1rem;cursor:pointer}
pre{overflow:auto;background:#f2f7f6;padding:1rem;font:15px/1.7 monospace}
@media print{nav,form,h1,[role=status]{display:none}pre{white-space:pre-wrap;overflow-wrap:anywhere;font-size:10pt}}
</style></head><body>
<nav><a href="accounting.php">Back to Accounting</a></nav>
<h1>TMTH Accounts Statement</h1>
<form method="get">
<label>From (blank for all history)<input type="date" name="from" value="<?= $start ?>" max="<?= $today ?>"></label>
<label>Through<input type="date" name="to" value="<?= $to ?>" max="<?= $today ?>" required></label>
<button>Show statement</button><a href="statement.php">All history</a>
</form>
<?php if ($notice): ?><p role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
<form method="post">
<input type="hidden" name="token" value="<?= $_SESSION['accounts_token'][$actor] ?>">
<button>Email displayed statement to my registered address</button>
<button type="button" onclick="window.print()">Print / Save PDF</button>
</form>
<pre><?= htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></pre>
</body></html>

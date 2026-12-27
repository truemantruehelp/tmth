<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
requireProgramAccess($pdo, true);
require_once __DIR__ . '/../includes/newsletter.php';
newsletterReady($pdo);
$owner = (int)$_SESSION['user_id'];
$slot = 'newsletter_job_' . $owner;
$_SESSION['news_csrf'] ??= bin2hex(random_bytes(32));
$csrf = $_SESSION['news_csrf'];
$count = (int)$pdo->query('SELECT COUNT(*) FROM tmth_newsletter WHERE confirmed IS NOT NULL')->fetchColumn();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
        http_response_code(403);
        exit('Refresh this page.');
    }
    $action = $_POST['action'] ?? '';
    if ($action === 'start' && !isset($_SESSION[$slot]) && $count) {
        $subject = trim((string)($_POST['subject'] ?? ''));
        $body = trim((string)($_POST['body'] ?? ''));
        if ($subject === '' || $body === '' || preg_match('/[\r\n]/', $subject)
            || strlen($subject)>600 || strlen($body)>40000) exit('Check the subject and message.');
        $_SESSION[$slot] = ['subject'=>$subject, 'body'=>$body, 'until'=>time(),
            'cursor'=>'', 'sent'=>0, 'failed'=>0, 'done'=>false];
        $_SESSION['news_csrf'] = bin2hex(random_bytes(32));
    } elseif ($action === 'clear') {
        unset($_SESSION[$slot]);
        $_SESSION['news_csrf'] = bin2hex(random_bytes(32));
    } elseif ($action === 'next' && isset($_SESSION[$slot])) {
        // The PHP session lock serializes requests. Recheck consent before each send.
        $job = &$_SESSION[$slot];
        $stmt = $pdo->prepare('SELECT email,stop_key FROM tmth_newsletter
            WHERE confirmed<=? AND email>? ORDER BY email LIMIT 1');
        $stmt->execute([$job['until'], $job['cursor']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$job['done'] && $row) {
            $text = $job['body'] . "\n\n— True Man True Help\nসদস্যতা বাতিল করুন / Unsubscribe:\n"
                . 'https://tmth.online/newsletter.php?stop=' . $row['stop_key'];
            $ok = sendTmthEmail(tmthMailConfig(), $row['email'], $job['subject'], $text);
            $job[$ok ? 'sent' : 'failed']++;
            $job['cursor'] = $row['email'];
        } else $job['done'] = true;
        header('Content-Type: application/json');
        echo json_encode(['done'=>$job['done'],'sent'=>$job['sent'],'failed'=>$job['failed']]);
        exit;
    }
    header('Location: newsletter.php', true, 303);
    exit;
}
$job = $_SESSION[$slot] ?? null;
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Newsletter · TMTH Admin</title>
<style>
body{background:#f5f6ef;color:#123f35;font:16px/1.6 system-ui;margin:5vh auto;padding:16px;max-width:720px}
main{padding:5%;background:white;border-radius:18px;margin-top:20px}a{color:inherit}
input,textarea,button{box-sizing:border-box;font:inherit;padding:12px;border:1px solid #bacfc3;border-radius:9px;margin:6px 0 20px}
input,textarea{width:100%}button{background:#14634c;color:white;cursor:pointer}button:disabled{opacity:.55}
</style>
<a href="index.php">← Admin dashboard</a><main>
<h1>Newsletter</h1><p><?= $count ?> confirmed subscribers</p>
<form method="post">
<input type="hidden" name="csrf" value="<?= $csrf ?>">
<?php if (!$job): ?>
<label>Subject<input name="subject" required maxlength="150"></label>
<label>Message<textarea name="body" rows="10" required maxlength="10000"></textarea></label>
<p>Each subscriber receives a separate plain text email with an unsubscribe link.</p>
<button name="action" value="start" <?= !$count ? 'disabled' : '' ?>>Review newsletter</button>
<?php else: ?>
<h2><?= htmlspecialchars($job['subject']) ?></h2>
<p style="white-space:pre-wrap;overflow-wrap:anywhere"><?= htmlspecialchars($job['body']) ?></p>
<p id="status" role="status"><?= $job['done'] ? 'Finished. ' : '' ?>Sent <?= $job['sent'] ?> · Failed <?= $job['failed'] ?></p>
<?php if (!$job['done']): ?>
<p>Keep this tab open while sending. Reload to resume in this session.</p>
<button type="button" id="send"><?= $job['cursor'] ? 'Resume sending' : 'Send to confirmed subscribers' ?></button>
<?php endif ?>
<button name="action" value="clear"><?= $job['done'] ? 'New newsletter' : 'Discard remaining messages' ?></button>
<?php endif ?>
</form></main>
<script>
document.querySelector('#send')?.addEventListener('click', async function () {
    this.disabled = true;
    const data = new FormData(this.form);
    data.set('action','next');
    const status = document.querySelector('#status');
    try {
        while (true) {
            const response = await fetch('newsletter.php', {method:'POST', body:data});
            if (!response.ok) throw Error();
            const result = await response.json();
            status.textContent = 'Sent ' + result.sent + ' · Failed ' + result.failed;
            if (result.done) return location.reload();
            if (result.failed && !result.sent) throw Error();
            await new Promise(resolve => setTimeout(resolve, 1000));
        }
    } catch {
        status.textContent += ' · Paused. Check mail settings and reload before resuming.';
    }
});
</script></html>

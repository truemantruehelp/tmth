<?php
require_once __DIR__ . '/includes/config.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

$kind = filter_input(INPUT_GET, 'kind') === 'request' ? 'request' : 'donation';
$isLookup = isset($_GET['code']) || $_SERVER['REQUEST_METHOD'] === 'POST';
$code = trim((string) ($_SERVER['REQUEST_METHOD'] === 'POST'
    ? filter_input(INPUT_POST, 'code') : filter_input(INPUT_GET, 'code')));
$receipt = filter_input(INPUT_GET, 'receipt') === '1';
$entry = null;
$error = '';
$escape = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

if ($isLookup) {
    try {
        if (preg_match('/\A[a-f0-9]{64}\z/D', $code)) {
            $lookup = $pdo->prepare('SELECT record_type, record_id FROM tmth_public_tracking WHERE token_hash = ?');
            $lookup->execute([hash('sha256', $code)]);
            $tracking = $lookup->fetch(PDO::FETCH_ASSOC);
            $lookup->closeCursor();
            if ($tracking && $tracking['record_type'] === 'donation') {
                $lookup = $pdo->prepare(
                    'SELECT d.id, d.amount, d.status, l.posted_at, l.entry_date, l.reversal_at
                     FROM donations d LEFT JOIN tmth_ledger l ON l.donation_id = d.id
                     WHERE d.id = ?'
                );
                $lookup->execute([$tracking['record_id']]);
                $entry = $lookup->fetch(PDO::FETCH_ASSOC);
                $kind = 'donation';
            } elseif ($tracking && $tracking['record_type'] === 'request') {
                $lookup = $pdo->prepare(
                    'SELECT r.program, r.status, EXISTS (SELECT 1 FROM tmth_gp_encounters e WHERE e.request_id = r.id) AS seen,
                         (SELECT decision FROM tmth_training_reviews t WHERE t.request_id = r.id ORDER BY t.id DESC LIMIT 1) AS decision
                     FROM tmth_program_requests r WHERE r.id = ?'
                );
                $lookup->execute([$tracking['record_id']]);
                $entry = $lookup->fetch(PDO::FETCH_ASSOC);
                $kind = 'request';
            }
        }
        if (!$entry) {
            http_response_code(404);
            $error = 'এই ট্র্যাকিং কোডের জন্য কোনো রেকর্ড পাওয়া যায়নি।';
        }
    } catch (PDOException $exception) {
        http_response_code(503);
        error_log('TMTH public tracking lookup failed');
        $error = 'ট্র্যাকিং সেবা সাময়িকভাবে বন্ধ আছে। পরে আবার চেষ্টা করুন।';
    }
}
$verified = $entry && $kind === 'donation' && $entry['status'] === 'completed'
    && $entry['posted_at'] !== null && $entry['reversal_at'] === null;
if ($receipt && !$verified) {
    http_response_code(404);
    $error = 'যাচাইকৃত রসিদ এখন পাওয়া যাচ্ছে না।';
}
$status = '';
if ($entry) {
    if ($kind === 'donation') {
        $status = $verified ? 'যাচাই করা হয়েছে' : match ($entry['status']) {
            'refunded' => 'ফেরত দেওয়া হয়েছে',
            'failed' => 'যোগাযোগ প্রয়োজন',
            default => 'যাচাইয়ের অপেক্ষায়',
        };
    } else {
        $status = match (true) {
            $entry['program'] === 'training' && $entry['decision'] === 'completed' => 'সম্পন্ন',
            $entry['program'] === 'training' && $entry['decision'] === 'accepted' => 'আবেদন গৃহীত',
            $entry['program'] === 'training' && $entry['decision'] === 'declined' => 'আবেদন গৃহীত হয়নি',
            $entry['program'] === 'training' && $entry['decision'] === 'waitlisted' => 'অপেক্ষমাণ তালিকায়',
            $entry['program'] === 'gp' && (bool) $entry['seen'] => 'পরামর্শ দেওয়া হয়েছে',
            $entry['status'] === 'closed' => 'অনুরোধ বন্ধ',
            $entry['status'] === 'contacted' => 'যোগাযোগ করা হয়েছে',
            default => 'অনুরোধ পাওয়া গেছে',
        };
    }
}
$title = $receipt ? 'যাচাইকৃত অনুদানের রসিদ' : ($kind === 'donation' ? 'অনুদানের অবস্থা দেখুন' : 'আবেদনের অবস্থা দেখুন');
?>
<!doctype html>
<html lang="bn">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $escape($title) ?> | TMTH</title>
<style>
body{margin:0;background:#edf7f3;color:#163b31;font:1rem/1.65 system-ui,sans-serif}
main{max-width:42rem;margin:3rem auto;padding:1.5rem;background:white;border-radius:1rem}
label,input{display:block}input{box-sizing:border-box;width:100%;margin:.5rem 0 1rem;padding:.6rem}
button{padding:.55rem .9rem}a{color:#136046}
@media(max-width:45rem){main{margin:1rem}}
</style>
</head>
<body><main>
<p>True Man True Help (TMTH)</p>
<h1><?= $escape($title) ?></h1>
<?php if ($error !== ''): ?><p role="alert"><?= $escape($error) ?></p><?php endif; ?>
<?php if ($entry && (!$receipt || $verified)): ?>
    <p><strong>অবস্থা</strong> <?= $escape($status) ?></p>
    <?php if ($kind === 'donation'): ?>
        <p><strong>অনুদান</strong> BDT <?= number_format((float) $entry['amount'], 2) ?></p>
        <?php if ($verified): ?>
            <p><strong>রসিদ নম্বর</strong> TMTH-D-<?= (int) $entry['id'] ?> · <?= $escape((string) $entry['entry_date']) ?></p>
            <?php if ($receipt): ?>
                <p>রসিদ সংরক্ষণ করতে ব্রাউজারের Print থেকে Save as PDF বেছে নিন।</p>
            <?php else: ?>
                <p><a href="track.php?receipt=1&amp;code=<?= $escape($code) ?>">রসিদ খুলুন ও PDF হিসেবে সংরক্ষণ করুন</a></p>
            <?php endif; ?>
        <?php endif; ?>
    <?php else: ?>
        <p><?= $entry['program'] === 'gp' ? 'জিপি সেবা' : 'দক্ষতা উন্নয়ন প্রশিক্ষণ' ?></p>
    <?php endif; ?>
    <p>এই ব্যক্তিগত লিংকটি সংরক্ষণ করুন।</p>
<?php elseif (!$receipt): ?>
    <form method="post" action="track.php?kind=<?= $escape($kind) ?>">
        <label for="code">জমা দেওয়ার পর পাওয়া ট্র্যাকিং কোড</label>
        <input id="code" name="code" maxlength="64" required autocomplete="off" spellcheck="false">
        <button type="submit">অবস্থা দেখুন</button>
    </form>
<?php endif; ?>
<p><a href="index.php">TMTH হোমপেজ</a></p>
</main></body>
</html>

<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/program_access.php';
require_once __DIR__ . '/includes/gp_clinical_safety.php';
require_once __DIR__ . '/includes/gp_referral_directory.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');

$posted = $_SERVER['REQUEST_METHOD'] === 'POST';
$token = (string) filter_input($posted ? INPUT_POST : INPUT_GET, 'token');
$validToken = preg_match('/\A[a-f0-9]{64}\z/', $token);
$error = '';
$referral = null;
$specialties = gpReferralSpecialties();
$priorities = ['routine' => 'Routine', 'time_sensitive' => 'Time-sensitive', 'immediate' => 'Immediate'];

if ($posted && $validToken) {
    $code = strtoupper(trim((string) filter_input(INPUT_POST, 'code')));
    try {
        $pdo->beginTransaction();
        // Lock the referral first, in the same order as the emailing workflow.
        $lock = $pdo->prepare('SELECT r.status FROM tmth_gp_government_referrals r
            WHERE r.id = (SELECT s.referral_id FROM tmth_gp_referral_letter_shares s WHERE s.token_hash = ?) FOR UPDATE');
        $tokenHash = hash('sha256', $token);
        $lock->execute([$tokenHash]);
        $status = $lock->fetchColumn();
        if ($status && $status !== 'cancelled') {
            $lookup = $pdo->prepare('SELECT r.*, e.request_id, e.doctor_id, e.patient_name,
                issuer.professional_name, issuer.registration_number, issuer.qualifications,
                issuer.designation, issuer.specialty AS issuer_specialty, issuer.issued_at, s.code_hash
                FROM tmth_gp_referral_letter_shares s
                JOIN tmth_gp_government_referrals r ON r.id = s.referral_id
                JOIN tmth_gp_encounters e ON e.id = r.encounter_id
                JOIN tmth_gp_referral_letter_issuers issuer ON issuer.referral_id = r.id
                WHERE s.token_hash = ? AND s.used_at IS NULL AND s.attempts < 5
                  AND s.sent_at >= CURRENT_TIMESTAMP - INTERVAL 48 HOUR FOR UPDATE');
            $lookup->execute([$tokenHash]);
            $candidate = $lookup->fetch(PDO::FETCH_ASSOC);
            if ($candidate && hash_equals($candidate['code_hash'], hash('sha256', $code))) {
                $used = $pdo->prepare('UPDATE tmth_gp_referral_letter_shares SET used_at = CURRENT_TIMESTAMP WHERE referral_id = ?');
                $used->execute([$candidate['id']]);
                gpAudit($pdo, (int) $candidate['doctor_id'], 'referral_letter_retrieved',
                    (int) $candidate['request_id'], (int) $candidate['encounter_id']);
                $referral = $candidate;
            } elseif ($candidate) {
                $attempt = $pdo->prepare('UPDATE tmth_gp_referral_letter_shares SET attempts = attempts + 1 WHERE referral_id = ?');
                $attempt->execute([$candidate['id']]);
            }
        }
        $pdo->commit();
        if (!$referral) {
            http_response_code(403);
            $error = 'এই লিংক বা কোড দিয়ে চিঠি খোলা যায়নি। কোডটি যাচাই করুন অথবা TMTH চিকিৎসকের সঙ্গে যোগাযোগ করুন।';
        }
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('TMTH GP referral letter retrieval unavailable');
        http_response_code(503);
        exit('Referral letter retrieval temporarily unavailable.');
    }
} elseif (!$validToken) {
    http_response_code(404);
    $error = 'TMTH থেকে ইমেইলে পাঠানো লিংকটি খুলুন।';
}
?>
<!doctype html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>রেফারেল পত্র | True Man True Help</title>
    <link rel="stylesheet" href="assets/css/program-staff.css">
</head>
<body>
<main class="wrap">
    <?php if ($referral): ?>
        <?php require __DIR__ . '/includes/gp_referral_letter.php'; ?>
        <p class="screen-only">এখনই চিঠিটি প্রিন্ট করুন অথবা PDF হিসেবে সংরক্ষণ করুন।</p>
    <?php else: ?>
        <h1>TMTH হাসপাতাল রেফারেল পত্র</h1>
        <?php if ($error): ?><p class="notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
        <?php if ($validToken): ?>
            <form method="post" action="gp-referral-letter.php" class="workflow-form">
                <input type="hidden" name="token" value="<?= programEscape($token) ?>">
                <label>চিকিৎসকের দেওয়া কোড
                    <input name="code" minlength="12" maxlength="12" pattern="[A-Fa-f0-9]{12}" autocomplete="off" required>
                </label>
                <button type="submit">রেফারেল পত্র খুলুন</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>

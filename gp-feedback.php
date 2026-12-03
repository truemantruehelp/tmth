<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/program_access.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');

$posted = $_SERVER['REQUEST_METHOD'] === 'POST';
$token = (string) filter_input($posted ? INPUT_POST : INPUT_GET, 'token');
$error = '';
$message = '';
$rating = null;
$clear = '';
$invite = false;

if (preg_match('/\A[a-f0-9]{64}\z/', $token)) {
    $hash = hash('sha256', $token);
    try {
        $lookup = $pdo->prepare('SELECT responded_at, invited_at >= CURRENT_TIMESTAMP - INTERVAL 30 DAY AS valid
                                 FROM tmth_gp_patient_feedback WHERE token_hash = ?');
        if ($posted) {
            $rating = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
            $clear = (string) filter_input(INPUT_POST, 'clear');
            if (!$rating || !in_array($clear, ['', 'yes', 'no'], true)) {
                $error = 'Choose a rating from 1 to 5 and check your answers.';
            } else {
                $update = $pdo->prepare('UPDATE tmth_gp_patient_feedback
                    SET rating = ?, next_steps_clear = ?, responded_at = CURRENT_TIMESTAMP
                    WHERE token_hash = ? AND responded_at IS NULL
                      AND invited_at >= CURRENT_TIMESTAMP - INTERVAL 30 DAY');
                $update->execute([$rating, $clear === '' ? null : (int) ($clear === 'yes'), $hash]);
            }
        }
        $lookup->execute([$hash]);
        $invite = $lookup->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $exception) {
        error_log('TMTH GP feedback form unavailable');
        http_response_code(503);
        exit('Feedback is temporarily unavailable.');
    }
}

if ($invite && $invite['responded_at'] !== null) {
    $message = 'Thank you. Feedback has been recorded for this visit.';
} elseif (!$invite || !$invite['valid']) {
    http_response_code(404);
    $message = 'This feedback link is invalid or has expired.';
} elseif ($error) {
    http_response_code(422);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Patient feedback | True Man True Help</title>
    <link rel="stylesheet" href="assets/css/program-staff.css">
</head>
<body>
<header class="masthead"><div class="wrap"><strong>True Man True Help</strong></div></header>
<main class="wrap">
    <h1>Patient feedback</h1>
    <?php if ($message): ?>
        <p class="notice" role="status"><?= programEscape($message) ?></p>
    <?php else: ?>
        <p>Your answers are optional to share. Your doctor sees feedback as totals and averages.</p>
        <?php if ($error): ?><p class="notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
        <form class="workflow-form" method="post" action="gp-feedback.php">
            <input type="hidden" name="token" value="<?= programEscape($token) ?>">
            <label>How would you rate your visit?
                <select name="rating" required>
                    <option value="">Choose a rating</option>
                    <?php foreach ([5 => 'Very good', 4 => 'Good', 3 => 'Fair', 2 => 'Poor', 1 => 'Very poor'] as $value => $label): ?>
                        <option value="<?= $value ?>" <?= $rating === $value ? 'selected' : '' ?>><?= $value ?> / 5 · <?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Did the doctor explain what to do next? (Optional)
                <select name="clear">
                    <option value="">Skip this question</option>
                    <option value="yes" <?= $clear === 'yes' ? 'selected' : '' ?>>Yes</option>
                    <option value="no" <?= $clear === 'no' ? 'selected' : '' ?>>No</option>
                </select>
            </label>
            <button type="submit">Submit feedback</button>
        </form>
    <?php endif; ?>
</main>
</body>
</html>

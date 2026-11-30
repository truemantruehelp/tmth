<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';

$access = requireProgramAccess($pdo);
if (!in_array($access, ['admin', 'training'], true)) {
    http_response_code(403);
    exit('Training staff access is required.');
}

$isProgrammeAdmin = $access === 'admin';
$pageTitle = 'Training certificate';
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$_SESSION['tmth_certificate_token'] ??= bin2hex(random_bytes(32));
$error = '';
$course = '';
try {
    $statement = $pdo->prepare("SELECT applicant_name FROM tmth_program_requests WHERE id = ? AND program = 'training'");
    $statement->execute([$id ?: 0]);
    $name = $statement->fetchColumn();
    if ($name === false) {
        http_response_code(404);
        exit('Training application not found.');
    }

    $find = $pdo->prepare('SELECT * FROM tmth_training_certificates WHERE request_id = ?');
    $find->execute([$id]);
    $certificate = $find->fetch(PDO::FETCH_ASSOC);
    $review = $pdo->prepare(
        'SELECT decision, batch FROM tmth_training_reviews WHERE request_id = ? ORDER BY id DESC LIMIT 1'
    );
    $review->execute([$id]);
    $completed = $review->fetch(PDO::FETCH_ASSOC);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['tmth_certificate_token'], (string) filter_input(INPUT_POST, 'token'))) {
            http_response_code(403);
            exit('Refresh this page and try again.');
        }

        if ($certificate) {
            header('Location: training_certificate.php?id=' . $id, true, 303);
            exit;
        }

        $course = trim((string) filter_input(INPUT_POST, 'course_title'));
        if (!preg_match('/\A[^\x00-\x1f\x7f]{1,150}\z/u', $course)) {
            http_response_code(422);
            $error = 'Enter the course title.';
        } else {
            $issue = $pdo->prepare(
                "INSERT INTO tmth_training_certificates
                   (request_id, certificate_id, recipient_name, course_title, batch, completed_on, issued_by)
                 SELECT request.id, ?, request.applicant_name, ?, review.batch,
                        DATE(review.created_at), ?
                 FROM tmth_program_requests request
                 JOIN tmth_training_reviews review ON review.id = (
                     SELECT id FROM tmth_training_reviews WHERE request_id = request.id ORDER BY id DESC LIMIT 1
                 )
                 WHERE request.id = ? AND request.program = 'training'
                   AND review.decision = 'completed' AND review.batch IS NOT NULL AND review.batch <> ''"
            );
            try {
                $issue->execute(['TMTH-' . strtoupper(bin2hex(random_bytes(16))), $course, $_SESSION['user_id'], $id]);
            } catch (PDOException $exception) {
                // A concurrent issuance can already have created this application's certificate.
                if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) throw $exception;
            }
            $find->execute([$id]);
            if ($find->fetch(PDO::FETCH_ASSOC)) {
                header('Location: training_certificate.php?id=' . $id, true, 303);
                exit;
            }
            http_response_code(422);
            $error = 'Record the training as completed and enter its batch before issuing a certificate.';
        }
    }
} catch (PDOException $exception) {
    error_log('TMTH training certificate operation failed');
    http_response_code(503);
    exit('Training certificates are temporarily unavailable.');
}

if (!$certificate):
    require __DIR__ . '/../includes/program_staff_header.php';
?>
<h1>Training certificate</h1>
<p><?= programEscape($name) ?></p>
<?php if ($error !== ''): ?><p class="notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
<?php if (($completed['decision'] ?? '') === 'completed' && !empty($completed['batch'])): ?>
    <form method="post" class="workflow-form">
        <input type="hidden" name="token" value="<?= programEscape($_SESSION['tmth_certificate_token']) ?>">
        <label>Course title <input name="course_title" maxlength="150" required value="<?= programEscape($course) ?>"></label>
        <p>Batch <?= programEscape($completed['batch']) ?>. The issued certificate will be verifiable by certificate ID.</p>
        <button type="submit">Issue certificate</button>
    </form>
<?php else: ?>
    <p>Record a Completed decision with a batch before issuing a certificate.</p>
<?php endif; ?>
<p><a href="program_case.php?id=<?= (int) $id ?>">Back to training application</a></p>
</main></body></html>
<?php else: ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>TMTH Certificate of Completion</title>
    <style>
        body { margin: 0; padding: 2rem 1rem; background: #edf3ef; color: #19392e; font: 16px/1.5 system-ui, sans-serif; }
        main { box-sizing: border-box; max-width: 900px; margin: auto; padding: clamp(1rem, 5vw, 4rem); border: 6px double #24604d; text-align: center; background: white; }
        h1 { font: bold clamp(2rem, 5vw, 3.8rem)/1.15 Georgia, serif; margin: .5rem 0 2rem; }
        .recipient { font-size: clamp(1.4rem, 4vw, 2.4rem); font-weight: bold; overflow-wrap: anywhere; }
        .reference { overflow-wrap: anywhere; }
        .actions { text-align: center; }
        @page { size: A4 landscape; margin: 14mm; }
        @media print { body { padding: 0; background: white; } main { max-width: none; break-inside: avoid; } .actions { display: none; } }
    </style>
</head>
<body>
<main>
    <p>TRUE MAN TRUE HELP</p>
    <h1>Certificate of Completion</h1>
    <p>This certifies that</p>
    <p class="recipient"><?= programEscape($certificate['recipient_name']) ?></p>
    <p>successfully completed <strong><?= programEscape($certificate['course_title']) ?></strong></p>
    <p>Batch <?= programEscape($certificate['batch']) ?> · Completed <?= programEscape($certificate['completed_on']) ?></p>
    <p class="reference">Certificate ID <strong><?= programEscape($certificate['certificate_id']) ?></strong></p>
    <p>Verify at <a href="https://tmth.online/verify_certificate.php">tmth.online/verify_certificate.php</a></p>
</main>
<p class="actions"><button type="button" onclick="window.print()">Print or save as PDF</button>
    · <a href="program_case.php?id=<?= (int) $id ?>">Back to training application</a></p>
</body>
</html>
<?php endif; ?>

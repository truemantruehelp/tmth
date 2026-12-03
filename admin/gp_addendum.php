<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/program_workflow.php';
require_once __DIR__ . '/../includes/gp_clinical_safety.php';

$access = requireProgramAccess($pdo);
if ($access !== 'gp') {
    http_response_code(403);
    exit('Doctor access is required.');
}
$isProgrammeAdmin = false;
$pageTitle = 'Clinical corrections';
$doctorId = (int) $_SESSION['user_id'];
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$_SESSION['gp_addendum_secret'] ??= bin2hex(random_bytes(32));
$token = hash_hmac('sha256', (string) $id, $_SESSION['gp_addendum_secret']);
$nonce = bin2hex(random_bytes(16));
$fields = [
    'reason' => ['Reason for correction', 255, true, 'text'],
    'correction' => ['Correction or additional clinical information', 4000, true, 'textarea'],
];
$values = [];
$error = '';

try {
    $visit = $pdo->prepare('SELECT request_id, patient_name, created_at FROM tmth_gp_encounters WHERE id = ? AND doctor_id = ?');
    $visit->execute([$id ?: 0, $doctorId]);
    $record = $visit->fetch(PDO::FETCH_ASSOC);
    if (!$record) {
        http_response_code(404);
        exit('Consultation not found.');
    }
    gpAudit($pdo, $doctorId, 'addenda_view', (int) $record['request_id'], $id);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $nonce = (string) filter_input(INPUT_POST, 'nonce');
        if (!hash_equals($token, (string) filter_input(INPUT_POST, 'token')) || !preg_match('/\A[a-f0-9]{32}\z/', $nonce)) {
            http_response_code(403);
            exit('Refresh the page and try again.');
        }
        try {
            foreach ($fields as $key => $field) {
                $values[$key] = (string) filter_input(INPUT_POST, $key);
            }
            $data = workflowFields($fields);
            $pdo->beginTransaction();
            $insert = $pdo->prepare('INSERT INTO tmth_gp_encounter_addenda (encounter_id, submission_key, reason, correction)
                VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id');
            $insert->execute([$id, hash_hmac('sha256', $nonce, $token), $data['reason'], $data['correction']]);
            if ($insert->rowCount() === 1) {
                gpAudit($pdo, $doctorId, 'addendum_saved', (int) $record['request_id'], $id);
            }
            $pdo->commit();
            header('Location: gp_addendum.php?id=' . $id, true, 303);
            exit;
        } catch (InvalidArgumentException $exception) {
            http_response_code(422);
            $error = 'Check the following field: ' . $exception->getMessage();
        }
    }
    $list = $pdo->prepare('SELECT reason, correction, created_at FROM tmth_gp_encounter_addenda
                           WHERE encounter_id = ? ORDER BY id DESC');
    $list->execute([$id]);
    $addenda = $list->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('TMTH GP clinical addenda unavailable');
    http_response_code(503);
    exit('Clinical corrections are temporarily unavailable.');
}

require __DIR__ . '/../includes/program_staff_header.php';
?>
<h1>Clinical corrections</h1>
<p><?= programEscape($record['patient_name']) ?> · <?= programEscape($record['created_at']) ?></p>
<p>Corrections are dated and attached to the original record. To issue a replacement prescription, record a new consultation and contact the patient directly.</p>
<?php if ($error): ?><p class="notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
<form class="workflow-form" method="post" action="gp_addendum.php?id=<?= (int) $id ?>">
    <input type="hidden" name="token" value="<?= programEscape($token) ?>">
    <input type="hidden" name="nonce" value="<?= programEscape($nonce) ?>">
    <?php workflowFieldInputs($fields, $values); ?>
    <button type="submit">Add correction</button>
</form>
<?php foreach ($addenda as $addendum): ?>
    <article class="workflow-record">
        <h2><?= programEscape($addendum['reason']) ?></h2>
        <p><?= programEscape($addendum['created_at']) ?></p>
        <p><?= nl2br(programEscape($addendum['correction'])) ?></p>
    </article>
<?php endforeach; ?>
<p><a href="program_case.php?id=<?= (int) $record['request_id'] ?>">Back to consultation history</a></p>
</main>
</body>
</html>

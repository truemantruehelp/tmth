<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/program_workflow.php';
require_once __DIR__ . '/../includes/gp_clinical_safety.php';
require_once __DIR__ . '/../includes/program_notifications.php';
require_once __DIR__ . '/../includes/gp_prescription_pdf.php';

header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
if (requireProgramAccess($pdo) !== 'gp') {
    http_response_code(403);
    exit('Doctor access required.');
}
$doctor = (int) $_SESSION['user_id'];
$visit = (int) filter_input(INPUT_GET, 'visit', FILTER_VALIDATE_INT);
$letter = (int) filter_input(INPUT_GET, 'letter', FILTER_VALIDATE_INT);
$fields = [
    'institution'=>['Institution and address',300,true,'textarea'],
    'recipient'=>['Recipient, department or title',160,true,'text'],
    'subject'=>['Subject',180,true,'text'],
    'reason'=>['Reason for referral or recommendation',1800,true,'textarea'],
    'summary'=>['Relevant clinical findings and investigations',2500,false,'textarea'],
    'precautions'=>['Relevant allergies, reactions and current medicines',1800,false,'textarea'],
    'request_text'=>['Requested assessment or support, including urgency',1800,true,'textarea'],
    'reply'=>['Follow-up and feedback requested',1000,false,'textarea'],
    'contact'=>['Professional contact and practice address',300,true,'text'],
];
$error = '';
$values = [];
$document = null;
$base = 'gp_letter.php?visit=' . $visit;
$url = $base . ($letter ? '&letter=' . $letter : '');
$_SESSION['gp_letter_seed'] ??= bin2hex(random_bytes(32));
$token = hash_hmac('sha256', $doctor . ':' . $url, $_SESSION['gp_letter_seed']);
$nonce = bin2hex(random_bytes(16));
try {
    $query = $pdo->prepare("SELECT e.request_id, e.patient_name, e.birth_date, p.patient_number,
        d.professional_name AS doctor_name, d.registration_number
        FROM tmth_gp_encounters e
        JOIN tmth_gp_doctor_profiles d ON d.user_id=e.doctor_id
        LEFT JOIN tmth_gp_patient_requests pr ON pr.request_id=e.request_id
        LEFT JOIN tmth_gp_patients p ON p.id=pr.patient_id
        WHERE e.id=? AND e.doctor_id=? AND d.verified_at IS NOT NULL AND TRIM(d.registration_number) <> ''");
    $query->execute([$visit,$doctor]);
    $identity = $query->fetch(PDO::FETCH_ASSOC);
    if (!$identity) {
        http_response_code(404);
        exit('A matching consultation and verified doctor profile are required.');
    }
    $requestId = (int) $identity['request_id'];
    unset($identity['request_id']);
    $audit = static function (string $event) use ($pdo,$doctor,$requestId,$visit): void {
        gpAudit($pdo,$doctor,$event,$requestId,$visit);
    };
    if ($letter) {
        $lookup = $pdo->prepare('SELECT document_json,created_at FROM tmth_gp_letters WHERE id=? AND encounter_id=? AND doctor_id=?');
        $lookup->execute([$letter,$visit,$doctor]);
        $row = $lookup->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            http_response_code(404);
            exit('Letter unavailable.');
        }
        $document = json_decode($row['document_json'],true,512,JSON_THROW_ON_ERROR);
        $document['created_at'] = $row['created_at'];
        if ($document['registration_number'] !== $identity['registration_number']) {
            http_response_code(403);
            exit('Doctor registration has changed. Review this record with the programme administrator.');
        }
    }
    $audit($letter ? 'letter_view' : 'letter_editor');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($token,(string) filter_input(INPUT_POST,'token'))) {
            http_response_code(403);
            exit('Reopen the consultation before continuing.');
        }
        $action = filter_input(INPUT_POST,'action');
        if (!$letter && $action === 'save') {
            foreach ($fields as $name => $spec) $values[$name] = (string) filter_input(INPUT_POST,$name);
            $nonce = (string) filter_input(INPUT_POST,'nonce');
            if (!preg_match('/^[a-f0-9]{32}$/D',$nonce) || filter_input(INPUT_POST,'review') !== 'yes') {
                throw new InvalidArgumentException('Confirm your review of the letter.');
            }
            $snapshot = $identity + workflowFields($fields);
            $pdo->beginTransaction();
            $save = $pdo->prepare('INSERT INTO tmth_gp_letters (encounter_id,doctor_id,submission_key,document_json)
                VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
            $save->execute([$visit,$doctor,hash_hmac('sha256',$nonce,$token),json_encode($snapshot,JSON_THROW_ON_ERROR)]);
            $newId = (int) $pdo->lastInsertId();
            $audit('letter_saved');
            $pdo->commit();
            header('Location: ' . $base . '&letter=' . $newId,true,303);
            exit;
        }
        if (!$letter || !in_array($action,['download','send'],true) || !gpPdfReady()) {
            throw new InvalidArgumentException('PDF action unavailable.');
        }
        $bytes = gpPrescriptionPdf($document,$letter);
        if ($action === 'download') {
            $audit('letter_download');
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="TMTH-Recommendation.pdf"');
            echo $bytes;
            exit;
        }
        $email = trim((string) filter_input(INPUT_POST,'email'));
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>254 ||
            filter_input(INPUT_POST,'consent') !== 'yes' || filter_input(INPUT_POST,'checked') !== 'yes') {
            throw new InvalidArgumentException('Check the email address and both confirmations.');
        }
        $audit('letter_email_attempt');
        if (sendTmthEmail(tmthMailConfig(),$email,'Private document from TMTH',
            'The authorised document is attached. Please keep it confidential.',null,$bytes,true)) {
            $_SESSION['gp_letter_seed'] = bin2hex(random_bytes(32));
            $_SESSION['gp_letter_sent'] = $letter;
            $audit('letter_email_accepted');
            header('Location: ' . $url,true,303);
            exit;
        }
        $error = 'Email acceptance was not confirmed. Check with the recipient before retrying.';
    }
    if (!$letter) {
        $list = $pdo->prepare('SELECT id,created_at FROM tmth_gp_letters WHERE encounter_id=? AND doctor_id=? ORDER BY id DESC');
        $list->execute([$visit,$doctor]);
        $previous = $list->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    $error = 'Please check the following field. ' . $e->getMessage();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(503);
    exit('The letter service is temporarily unavailable. Check the saved record before retrying.');
}
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Recommendation letter | TMTH</title>
<link rel="stylesheet" href="../assets/css/program-staff.css?v=gp80">
<link rel="stylesheet" href="../assets/css/gp-document.css?v=1">
<script defer src="../assets/js/gp-document.js"></script>
</head><body class="gp-document"><main class="wrap">
<div class="screen-only gp-doc-actions">
    <a href="program_case.php?id=<?= $requestId ?>">Consultation history</a>
    <?php if ($letter): ?>
        <a href="<?= programEscape($base) ?>">All letters for this visit</a>
        <button type="button" data-print-document>Print letter</button>
        <?php if (gpPdfReady()): ?>
            <form method="post">
                <input type="hidden" name="token" value="<?= $token ?>">
                <button name="action" value="download">Download PDF</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php if ($error): ?><p class="screen-only notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
<?php if ($document): ?>
    <?php if (($_SESSION['gp_letter_sent'] ?? null) === $letter): unset($_SESSION['gp_letter_sent']); ?>
        <p role="status" class="screen-only notice">The mail server accepted the letter.</p>
    <?php endif; ?>
    <?= gpDocument($document,$letter) ?>
    <?php if (gpPdfReady()): ?>
        <form class="workflow-form prescription-email screen-only" method="post">
            <h2>Email this letter</h2>
            <input type="hidden" name="token" value="<?= $token ?>">
            <label>Institution or authorised recipient email
                <input name="email" type="email" autocomplete="off" maxlength="254" required>
            </label>
            <label class="email-consent"><input type="checkbox" name="checked" value="yes" required>I verified the address and reviewed the saved letter.</label>
            <label class="email-consent"><input type="checkbox" name="consent" value="yes" required>The patient authorised this recipient and consented to an unencrypted PDF that cannot be revoked.</label>
            <button name="action" value="send">Email PDF attachment</button>
        </form>
    <?php endif; ?>
<?php else: ?>
    <h1>Recommendation letters</h1>
    <p><?= programEscape($identity['patient_name']) ?> · <?= programEscape($identity['doctor_name']) ?> · BMDC <?= programEscape($identity['registration_number']) ?></p>
    <?php foreach ($previous ?? [] as $item): ?>
        <p><a href="<?= programEscape($base) ?>&amp;letter=<?= (int) $item['id'] ?>">Letter RL-<?= (int) $item['id'] ?> · <?= programEscape($item['created_at']) ?></a></p>
    <?php endforeach; ?>
    <form class="workflow-form letter-editor" method="post">
        <h2>Write to an institution</h2>
        <p>Include only information needed by this recipient. The saved letter retains the patient and doctor details shown for this consultation.</p>
        <input type="hidden" name="token" value="<?= $token ?>">
        <input type="hidden" name="nonce" value="<?= programEscape($nonce) ?>">
        <?php workflowFieldInputs($fields,$values); ?>
        <label class="email-consent"><input type="checkbox" name="review" value="yes" required>I checked the patient, recipient, clinical details and request. This letter will be saved as a permanent record.</label>
        <button name="action" value="save">Save and preview letter</button>
    </form>
<?php endif; ?>
</main></body></html>

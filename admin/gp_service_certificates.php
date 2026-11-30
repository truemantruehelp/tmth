<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/program_workflow.php';

requireProgramAccess($pdo, true);
$isProgrammeAdmin = true;
$pageTitle = 'Doctor service certificates';
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$_SESSION['gp_service_certificate_token'] ??= bin2hex(random_bytes(32));
$error = '';
$doctors = [];
$issued = [];
$certificate = null;
$fields = [
    'service_role' => ['Service role', 150, true, 'text'],
    'served_from' => ['Service start date', 10, true, 'date'],
    'served_until' => ['Service end date', 10, true, 'date'],
];
$values = ['service_role' => 'GP doctor'];
$doctorId = 0;

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['gp_service_certificate_token'], (string) filter_input(INPUT_POST, 'token'))) {
            http_response_code(403);
            exit('Refresh the page and try again.');
        }
        $doctorId = filter_input(INPUT_POST, 'doctor_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        foreach ($fields as $key => $spec) {
            $values[$key] = trim((string) filter_input(INPUT_POST, $key));
        }
        try {
            $data = workflowFields($fields);
            $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
            if (!$doctorId || !workflowDate($data['served_from']) || !workflowDate($data['served_until']) ||
                $data['served_from'] > $data['served_until'] || $data['served_until'] > $today) {
                throw new InvalidArgumentException('Select a doctor and enter a valid service period ending on or before today.');
            }

            $issue = $pdo->prepare(
                'INSERT INTO tmth_gp_service_certificates
                    (certificate_id, doctor_id, doctor_name, registration_number, service_role,
                     served_from, served_until, issued_by)
                 SELECT ?, user_id, professional_name, UPPER(TRIM(registration_number)), ?, ?, ?, ?
                 FROM tmth_gp_doctor_profiles
                 WHERE user_id = ? AND verified_at IS NOT NULL AND registration_number IS NOT NULL'
            );
            $issue->execute(['TMD-' . strtoupper(bin2hex(random_bytes(16))),
                ...array_values($data), $_SESSION['user_id'], $doctorId]);
            $certificateId = $pdo->lastInsertId();
            if ($issue->rowCount() !== 1) {
                throw new InvalidArgumentException('Select a doctor whose BMDC registration has been verified in the directory.');
            }
            header('Location: gp_service_certificates.php?id=' . $certificateId, true, 303);
            exit;
        } catch (InvalidArgumentException $exception) {
            http_response_code(422);
            $error = $exception->getMessage();
        } catch (PDOException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) throw $exception;
            http_response_code(409);
            $error = 'A certificate already exists for this doctor and service period. Open it from the list below.';
        }
    }

    if ($id) {
        $query = $pdo->prepare('SELECT * FROM tmth_gp_service_certificates WHERE id = ?');
        $query->execute([$id]);
        $certificate = $query->fetch(PDO::FETCH_ASSOC);
        if (!$certificate) {
            http_response_code(404);
            exit('Doctor service certificate not found.');
        }
    } else {
        $doctors = $pdo->query(
            'SELECT user_id, professional_name, registration_number FROM tmth_gp_doctor_profiles
             WHERE verified_at IS NOT NULL AND registration_number IS NOT NULL ORDER BY professional_name, user_id'
        )->fetchAll(PDO::FETCH_ASSOC);
        $issued = $pdo->query(
            'SELECT id, doctor_name, served_from, served_until FROM tmth_gp_service_certificates ORDER BY id DESC'
        )->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $exception) {
    error_log('TMTH doctor service certificate operation failed');
    http_response_code(503);
    exit('Doctor service certificates are temporarily unavailable.');
}

if (!$certificate):
    require __DIR__ . '/../includes/program_staff_header.php';
?>
<h1>Doctor service certificates</h1>
<?php if ($error !== ''): ?><p class="notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
<?php if ($doctors): ?>
    <form method="post" class="workflow-form">
        <input type="hidden" name="token" value="<?= programEscape($_SESSION['gp_service_certificate_token']) ?>">
        <label>Doctor
            <select name="doctor_id" required>
                <option value="">Select a verified doctor</option>
                <?php foreach ($doctors as $doctor): ?>
                    <option value="<?= (int) $doctor['user_id'] ?>" <?= (int) $doctor['user_id'] === $doctorId ? 'selected' : '' ?>>
                        <?= programEscape($doctor['professional_name'] . ' · ' . $doctor['registration_number']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php workflowFieldInputs($fields, $values); ?>
        <p>Issuing publishes the doctor’s professional name, service role and dates in the public lookup for their BMDC registration number.</p>
        <button type="submit">Issue service certificate</button>
    </form>
<?php else: ?>
    <p>Verify a doctor’s registration in the <a href="gp_doctors.php">Doctor Directory</a> to issue a certificate.</p>
<?php endif; ?>
<h2>Issued certificates</h2>
<?php if (!$issued): ?><p>No service certificates have been issued.</p><?php endif; ?>
<ul>
    <?php foreach ($issued as $item): ?>
        <li><a href="?id=<?= (int) $item['id'] ?>"><?= programEscape($item['doctor_name']) ?></a>
            · <?= programEscape($item['served_from'] . ' to ' . $item['served_until']) ?></li>
    <?php endforeach; ?>
</ul>
</main></body></html>
<?php else: ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>TMTH Doctor Service Experience Certificate</title>
    <style>
        body { margin: 0; padding: 2rem 1rem; background: #edf3ef; color: #19392e; font: 16px/1.5 system-ui, sans-serif; }
        main { box-sizing: border-box; max-width: 900px; margin: auto; padding: clamp(1rem, 6vw, 4rem); border: 6px double #24604d; background: white; text-align: center; overflow-wrap: anywhere; }
        h1 { font: bold clamp(2rem, 5vw, 3.6rem)/1.15 Georgia, serif; margin: .5rem 0 2rem; }
        .recipient { font-size: 2rem; font-weight: bold; }
        .actions { text-align: center; }
        @page { size: A4 landscape; margin: 14mm; }
        @media print { body { padding: 0; background: white; } main { max-width: none; break-inside: avoid; } .actions { display: none; } }
    </style>
</head>
<body>
<main>
    <p>TRUE MAN TRUE HELP</p>
    <h1>Doctor Service Experience Certificate</h1>
    <p>This certifies that</p>
    <p class="recipient"><?= programEscape($certificate['doctor_name']) ?></p>
    <p>BMDC registration number <strong><?= programEscape($certificate['registration_number']) ?></strong></p>
    <p>Served True Man True Help as <strong><?= programEscape($certificate['service_role']) ?></strong>
       from <?= programEscape($certificate['served_from']) ?> to <?= programEscape($certificate['served_until']) ?>.</p>
    <p>Certificate ID <strong><?= programEscape($certificate['certificate_id']) ?></strong></p>
    <p>Verify at <a href="https://tmth.online/verify_doctor_service.php">tmth.online/verify_doctor_service.php</a></p>
</main>
<p class="actions"><button type="button" onclick="window.print()">Print or save as PDF</button>
    · <a href="gp_service_certificates.php">Back to service certificates</a></p>
</body>
</html>
<?php endif; ?>

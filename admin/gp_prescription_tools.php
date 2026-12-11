<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function gpPrescriptionToolsReply(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function gpPrescriptionTextLength(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    gpPrescriptionToolsReply(405, ['ok' => false, 'error' => 'POST required.']);
}

if (requireProgramAccess($pdo) !== 'gp') {
    gpPrescriptionToolsReply(403, ['ok' => false, 'error' => 'Verified doctor access is required.']);
}

$doctorId = (int) $_SESSION['user_id'];
$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) {
    gpPrescriptionToolsReply(400, ['ok' => false, 'error' => 'Invalid request.']);
}

$expectedToken = (string) ($_SESSION['gp_prescription_tools_token'] ?? '');
$providedToken = (string) ($body['token'] ?? '');
if ($expectedToken === '' || !hash_equals($expectedToken, $providedToken)) {
    gpPrescriptionToolsReply(403, ['ok' => false, 'error' => 'Refresh the consultation page and try again.']);
}

try {
    $verified = $pdo->prepare('SELECT 1 FROM tmth_gp_doctor_profiles
        WHERE user_id = ? AND verified_at IS NOT NULL AND registration_number IS NOT NULL');
    $verified->execute([$doctorId]);
    if (!$verified->fetchColumn()) {
        gpPrescriptionToolsReply(403, ['ok' => false, 'error' => 'A verified doctor profile is required.']);
    }

    $action = (string) ($body['action'] ?? '');
    if ($action === 'save_template') {
        $name = trim((string) ($body['name'] ?? ''));
        $content = trim((string) ($body['content'] ?? ''));
        if ($name === '' || gpPrescriptionTextLength($name) > 100 || $content === '' || gpPrescriptionTextLength($content) > 4000) {
            gpPrescriptionToolsReply(422, ['ok' => false, 'error' => 'Enter a template name and prescription text within the allowed lengths.']);
        }
        $save = $pdo->prepare('INSERT INTO tmth_gp_prescription_templates (doctor_id, name, content)
            VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE content = VALUES(content), updated_at = CURRENT_TIMESTAMP');
        $save->execute([$doctorId, $name, $content]);
        $find = $pdo->prepare('SELECT id FROM tmth_gp_prescription_templates WHERE doctor_id = ? AND name = ?');
        $find->execute([$doctorId, $name]);
        gpPrescriptionToolsReply(200, ['ok' => true, 'id' => (int) $find->fetchColumn(), 'name' => $name, 'content' => $content]);
    }

    if ($action === 'delete_template') {
        $id = filter_var($body['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) {
            gpPrescriptionToolsReply(422, ['ok' => false, 'error' => 'Choose a saved template.']);
        }
        $delete = $pdo->prepare('DELETE FROM tmth_gp_prescription_templates WHERE id = ? AND doctor_id = ?');
        $delete->execute([$id, $doctorId]);
        gpPrescriptionToolsReply(200, ['ok' => true]);
    }

    if ($action === 'save_medicine') {
        $medicine = preg_replace('/\s+/u', ' ', trim((string) ($body['medicine'] ?? '')));
        if (!is_string($medicine) || $medicine === '' || gpPrescriptionTextLength($medicine) > 200 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $medicine)) {
            gpPrescriptionToolsReply(422, ['ok' => false, 'error' => 'Enter a medicine name, strength and form (up to 200 characters).']);
        }
        $save = $pdo->prepare('INSERT INTO tmth_gp_doctor_medicines (doctor_id, medicine)
            VALUES (?, ?) ON DUPLICATE KEY UPDATE medicine = VALUES(medicine)');
        $save->execute([$doctorId, $medicine]);
        gpPrescriptionToolsReply(200, ['ok' => true, 'medicine' => $medicine]);
    }

    gpPrescriptionToolsReply(400, ['ok' => false, 'error' => 'Unknown action.']);
} catch (PDOException $exception) {
    error_log('TMTH GP prescription tool update failed');
    gpPrescriptionToolsReply(503, ['ok' => false, 'error' => 'Could not save your prescription tool. Try again later.']);
}

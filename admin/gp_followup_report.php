<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/gp_followup.php';
require_once __DIR__ . '/../includes/gp_clinical_safety.php';

if (requireProgramAccess($pdo) !== 'gp') {
    http_response_code(403);
    exit('Doctor access is required.');
}
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$doctorId = (int) $_SESSION['user_id'];
try {
    $statement = $pdo->prepare('SELECT report.content, report.media_type, f.encounter_id, e.request_id
        FROM tmth_gp_followup_reports report
        JOIN tmth_gp_followups f ON f.id = report.followup_id
        JOIN tmth_gp_encounters e ON e.id = f.encounter_id
        WHERE report.id = ? AND ' . gpFollowupAccessCondition());
    $statement->execute([$id ?: 0, $doctorId, $doctorId]);
    $report = $statement->fetch(PDO::FETCH_ASSOC);
    if (!$report) {
        http_response_code(404);
        exit('Report not found.');
    }
    gpAudit($pdo, $doctorId, 'followup_report_download', (int) $report['request_id'], (int) $report['encounter_id']);
    $extensions = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
    $extension = $extensions[$report['media_type']] ?? 'bin';
    header('Content-Type: application/octet-stream');
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="tmth-report-' . $id . '.' . $extension . '"');
    echo $report['content'];
} catch (PDOException $exception) {
    error_log('TMTH GP report unavailable');
    http_response_code(503);
    exit('Report temporarily unavailable.');
}

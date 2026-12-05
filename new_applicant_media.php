<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/program_access.php';
require_once __DIR__ . '/includes/new_applicant_stories.php';

header('X-Content-Type-Options: nosniff');
$mediaId = filter_input(INPUT_GET, 'media', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$mediaId) {
    http_response_code(404);
    exit;
}
$query = $pdo->prepare('SELECT m.storage_name, m.mime_type, s.id AS story_id, s.created_by,
        s.status, s.published_at
    FROM tmth_applicant_story_media AS m
    JOIN tmth_applicant_stories AS s ON s.id = m.story_id
    WHERE m.id = ?');
$query->execute([$mediaId]);
$item = $query->fetch(PDO::FETCH_ASSOC);
if (!$item) {
    http_response_code(404);
    exit;
}
$public = $item['status'] === 'approved' && $item['published_at'] !== null;
header('Cache-Control: no-store, private, max-age=0');
if (!$public) {
    $permissions = tmthApplicantPermissions($pdo);
    if (!$permissions['admin'] &&
        (!$permissions['staff'] || (int) $item['created_by'] !== (int) ($_SESSION['user_id'] ?? 0))) {
        http_response_code(404);
        exit;
    }
}
$path = tmthApplicantMediaPath($item['storage_name']);
if ($path === null || !is_file($path) || !is_readable($path)) {
    http_response_code(404);
    exit;
}
$allowedMime = ['image/jpeg', 'video/mp4', 'video/webm'];
if (!in_array($item['mime_type'], $allowedMime, true)) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . $item['mime_type']);
header('Content-Disposition: inline; filename="tmth-applicant-media"');
header('Accept-Ranges: bytes');
header('X-Frame-Options: DENY');
header('Cross-Origin-Resource-Policy: same-site');

$fileSize = (int) filesize($path);
$range = (string) ($_SERVER['HTTP_RANGE'] ?? '');
if ($range !== '' && preg_match('/\\Abytes=(\\d*)-(\\d*)\\z/', $range, $matches)) {
    $start = $matches[1] === '' ? null : (int) $matches[1];
    $end = $matches[2] === '' ? null : (int) $matches[2];
    if ($start === null && $end !== null) {
        $start = max(0, $fileSize - $end);
        $end = $fileSize - 1;
    } elseif ($start !== null && $end === null) {
        $end = $fileSize - 1;
    }
    if ($start === null || $end === null || $start > $end || $start >= $fileSize) {
        http_response_code(416);
        header('Content-Range: bytes */' . $fileSize);
        exit;
    }
    $end = min($end, $fileSize - 1);
    http_response_code(206);
    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $fileSize);
    header('Content-Length: ' . ($end - $start + 1));
    $handle = fopen($path, 'rb');
    if ($handle === false) {
        http_response_code(404);
        exit;
    }
    fseek($handle, $start);
    $remaining = $end - $start + 1;
    while ($remaining > 0 && !feof($handle)) {
        $chunk = fread($handle, min(8192, $remaining));
        if ($chunk === false || $chunk === '') {
            break;
        }
        echo $chunk;
        $remaining -= strlen($chunk);
    }
    fclose($handle);
    exit;
}
header('Content-Length: ' . $fileSize);
readfile($path);

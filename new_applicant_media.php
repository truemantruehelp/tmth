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
if ($public) {
    header('Cache-Control: public, max-age=300');
} else {
    header('Cache-Control: no-store, private');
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
header('Content-Length: ' . (string) filesize($path));
header('Content-Disposition: inline; filename="tmth-applicant-media"');
header("Content-Security-Policy: default-src 'none'; media-src 'self'; img-src 'self'; sandbox");
readfile($path);

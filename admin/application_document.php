<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/application_cases.php';

if (!isLoggedIn() || !isAdmin()) {
    http_response_code(404);
    exit;
}
$id = (int) filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$type = (string) ($_GET['type'] ?? '');
if ($id < 1 || !in_array($type, ['id_card', 'photo', 'proof'], true)) {
    http_response_code(404);
    exit;
}
$query = $pdo->prepare("SELECT $type FROM applications WHERE id = ?");
$query->execute([$id]);
$filename = $query->fetchColumn();
try {
    $path = is_string($filename) && $filename !== '' ? tmthCaseDocumentPath($filename) : null;
} catch (RuntimeException $exception) {
    $path = null;
}
if (!$path || !is_readable($path)) {
    http_response_code(404);
    exit;
}
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
$inline = in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true);
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Content-Type: ' . ($inline ? $mime : 'application/octet-stream'));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="application-' . $type . '.' . pathinfo($path, PATHINFO_EXTENSION) . '"');
readfile($path);

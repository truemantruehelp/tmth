<?php

function tmthApplicantAudit(PDO $pdo, ?int $storyId, int $actorId, string $action): void
{
    try {
        $query = $pdo->prepare(
            'INSERT INTO tmth_applicant_story_audit (story_id, actor_id, action) VALUES (?, ?, ?)'
        );
        $query->execute([$storyId, $actorId, $action]);
    } catch (Throwable $exception) {
        error_log('TMTH applicant story audit write failed');
    }
}

function tmthApplicantPermissions(PDO $pdo): array
{
    $authenticated = isLoggedIn() && !empty($_SESSION['password_authenticated']) && !isGuestUser();
    if (!$authenticated) {
        return ['admin' => false, 'staff' => false];
    }
    if (isAdmin()) {
        return ['admin' => true, 'staff' => true];
    }
    try {
        $query = $pdo->prepare(
            'SELECT 1 FROM tmth_applicant_story_staff AS access
             JOIN users AS u ON u.id = access.user_id
             WHERE access.user_id = ? AND u.status = ? AND u.role = ? AND COALESCE(u.is_guest, 0) = 0'
        );
        $query->execute([(int) $_SESSION['user_id'], 'active', 'user']);
        return ['admin' => false, 'staff' => (bool) $query->fetchColumn()];
    } catch (PDOException $exception) {
        error_log('TMTH applicant story permission lookup failed');
        return ['admin' => false, 'staff' => false];
    }
}

function tmthApplicantMediaDirectory(): string
{
    $configured = getenv('TMTH_APPLICANT_MEDIA_DIR');
    $directory = $configured ? $configured : dirname(__DIR__, 2) . '/tmth-applicant-media';
    if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new RuntimeException('Private applicant media storage could not be created.');
    }
    @chmod($directory, 0750);
    $resolved = realpath($directory);
    $publicRoot = realpath(dirname(__DIR__));
    if ($resolved === false || ($publicRoot && ($resolved === $publicRoot || str_starts_with($resolved, $publicRoot . DIRECTORY_SEPARATOR)))) {
        throw new RuntimeException('Applicant media storage must be outside the public web root.');
    }
    return $resolved;
}

function tmthApplicantMediaPath(string $storageName): ?string
{
    if (!preg_match('/\A[a-f0-9]{32}\.(?:jpg|mp4|webm)\z/', $storageName)) {
        return null;
    }
    try {
        $directory = tmthApplicantMediaDirectory();
    } catch (Throwable $exception) {
        return null;
    }
    return $directory . DIRECTORY_SEPARATOR . $storageName;
}

function tmthApplicantStorePhoto(array $file, int $maxEdge = 1600, int $maxBytes = 2 * 1024 * 1024): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
        empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) ||
        (int) ($file['size'] ?? 0) < 1 || (int) $file['size'] > 10 * 1024 * 1024) {
        throw new InvalidArgumentException('Choose a photo smaller than 10 MB.');
    }
    $info = @getimagesize($file['tmp_name']);
    $allowed = [IMAGETYPE_JPEG, IMAGETYPE_PNG];
    if (defined('IMAGETYPE_WEBP')) {
        $allowed[] = IMAGETYPE_WEBP;
    }
    if (!$info || !in_array($info[2], $allowed, true) ||
        $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 24000000) {
        throw new InvalidArgumentException('Use a JPEG, PNG or WebP photo up to 24 megapixels.');
    }
    if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
        throw new InvalidArgumentException('Photo processing requires PHP GD on the server.');
    }
    $bytes = file_get_contents($file['tmp_name']);
    $image = $bytes === false ? false : @imagecreatefromstring($bytes);
    if (!$image) {
        throw new InvalidArgumentException('The selected photo could not be read.');
    }
    $scale = min(1, $maxEdge / max($info[0], $info[1]));
    $width = max(1, (int) round($info[0] * $scale));
    $height = max(1, (int) round($info[1] * $scale));
    $resized = ($width === $info[0] && $height === $info[1]) ? $image : imagescale($image, $width, $height);
    if (!$resized) {
        imagedestroy($image);
        throw new InvalidArgumentException('The selected photo could not be resized.');
    }
    if ($resized !== $image) {
        imagedestroy($image);
    }
    $jpeg = imagecreatetruecolor($width, $height);
    if (!$jpeg) {
        imagedestroy($resized);
        throw new InvalidArgumentException('The selected photo could not be prepared for the website.');
    }
    $white = imagecolorallocate($jpeg, 255, 255, 255);
    imagefill($jpeg, 0, 0, $white);
    imagecopy($jpeg, $resized, 0, 0, 0, 0, $width, $height);
    if ($resized !== $image) {
        imagedestroy($resized);
    } else {
        imagedestroy($image);
    }
    $output = null;
    $qualities = $maxBytes < 2 * 1024 * 1024 ? [82, 72, 62, 52, 42, 32] : [82];
    foreach ($qualities as $quality) {
        ob_start();
        $encoded = imagejpeg($jpeg, null, $quality);
        $candidate = ob_get_clean();
        if (!$encoded || !is_string($candidate)) {
            break;
        }
        if (strlen($candidate) <= $maxBytes) {
            $output = $candidate;
            break;
        }
    }
    imagedestroy($jpeg);
    if ($output === null) {
        throw new InvalidArgumentException('The processed photo is too large. Choose a smaller image.');
    }
    try {
        $name = bin2hex(random_bytes(16)) . '.jpg';
        $path = tmthApplicantMediaDirectory() . DIRECTORY_SEPARATOR . $name;
    } catch (Throwable $exception) {
        throw new RuntimeException('Private applicant media storage is unavailable.');
    }
    if (file_put_contents($path, $output, LOCK_EX) !== strlen($output)) {
        @unlink($path);
        throw new RuntimeException('The photo could not be saved.');
    }
    @chmod($path, 0640);
    return ['storage_name' => $name, 'mime_type' => 'image/jpeg', 'size_bytes' => strlen($output)];
}

function tmthApplicantFfmpeg(): ?string
{
    $configured = getenv('TMTH_FFMPEG_BIN');
    if ($configured && is_executable($configured)) {
        return $configured;
    }
    foreach (['/bin/ffmpeg', '/usr/bin/ffmpeg', '/usr/local/bin/ffmpeg', '/opt/bin/ffmpeg'] as $candidate) {
        if (is_executable($candidate)) {
            return $candidate;
        }
    }
    return null;
}

function tmthApplicantFfprobe(): ?string
{
    $configured = getenv('TMTH_FFPROBE_BIN');
    if ($configured && is_executable($configured)) {
        return $configured;
    }
    foreach (['/bin/ffprobe', '/usr/bin/ffprobe', '/usr/local/bin/ffprobe', '/opt/bin/ffprobe'] as $candidate) {
        if (is_executable($candidate)) {
            return $candidate;
        }
    }
    return null;
}

function tmthApplicantProbeVideo(string $binary, string $path): array
{
    if (!function_exists('exec') ||
        in_array('exec', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true)) {
        throw new InvalidArgumentException('Video validation requires FFmpeg or FFprobe with PHP exec enabled. Photos can be uploaded without video tools.');
    }
    $command = escapeshellarg($binary)
        . ' -v error -show_entries format=duration:format_tags:stream=codec_type,width,height:stream_tags -of json '
        . escapeshellarg($path) . ' 2>&1';
    exec($command, $output, $status);
    $metadata = $status === 0 ? json_decode(implode("\n", $output), true) : null;
    $duration = isset($metadata['format']['duration']) ? (float) $metadata['format']['duration'] : 0.0;
    $videoStreams = array_values(array_filter($metadata['streams'] ?? [], static fn(array $stream): bool => ($stream['codec_type'] ?? '') === 'video'));
    if ($duration <= 0 || $duration > 45 || !$videoStreams) {
        throw new InvalidArgumentException('The server could not verify this video or it exceeds 45 seconds. Use a shorter supported clip.');
    }
    foreach ($videoStreams as $stream) {
        if ((int) ($stream['width'] ?? 0) < 1 || (int) ($stream['height'] ?? 0) < 1 ||
            (int) $stream['width'] > 640 || (int) $stream['height'] > 640) {
            throw new InvalidArgumentException('Without FFmpeg, video dimensions must be 640 × 640 or smaller. Record in the page or ask the administrator to enable FFmpeg.');
        }
    }
    $tagGroups = [$metadata['format']['tags'] ?? []];
    foreach ($metadata['streams'] ?? [] as $stream) {
        $tagGroups[] = $stream['tags'] ?? [];
    }
    foreach ($tagGroups as $tags) {
        foreach (array_keys($tags) as $tag) {
            if (preg_match('/gps|location|latitude|longitude|address|comment|description/i', (string) $tag)) {
                throw new InvalidArgumentException('Remove location and personal metadata from this video, or ask the administrator to enable FFmpeg.');
            }
        }
    }
    return $metadata;
}

function tmthApplicantStoreVideo(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
        empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) ||
        (int) ($file['size'] ?? 0) < 1 || (int) $file['size'] > 25 * 1024 * 1024) {
        throw new InvalidArgumentException('Choose a video smaller than 25 MB.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $extensions = ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov'];
    if (!isset($extensions[$mime])) {
        throw new InvalidArgumentException('Use an MP4, WebM or MOV video.');
    }
    try {
        $directory = tmthApplicantMediaDirectory();
        $temporary = $directory . DIRECTORY_SEPARATOR . bin2hex(random_bytes(16)) . '.upload';
        $targetName = bin2hex(random_bytes(16));
        $target = $directory . DIRECTORY_SEPARATOR . $targetName . '.mp4';
    } catch (Throwable $exception) {
        throw new RuntimeException('Private applicant media storage is unavailable.');
    }
    if (!move_uploaded_file($file['tmp_name'], $temporary)) {
        throw new RuntimeException('The video could not be saved.');
    }

    $ffmpeg = tmthApplicantFfmpeg();
    if ($ffmpeg !== null && function_exists('exec') &&
        !in_array('exec', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true)) {
        $command = escapeshellarg($ffmpeg)
            . ' -nostdin -hide_banner -loglevel error -y -i ' . escapeshellarg($temporary)
            . ' -t 45 -map_metadata -1 -map_chapters -1'
            . ' -vf ' . escapeshellarg('scale=640:640:force_original_aspect_ratio=decrease:force_divisible_by=2')
            . ' -c:v libx264 -preset veryfast -crf 29 -maxrate 600k -bufsize 1200k'
            . ' -c:a aac -b:a 48k -ac 1 -movflags +faststart '
            . escapeshellarg($target) . ' 2>&1';
        exec($command, $output, $status);
        @unlink($temporary);
        if ($status !== 0 || !is_file($target) || filesize($target) < 1 || filesize($target) > 8 * 1024 * 1024) {
            @unlink($target);
            throw new InvalidArgumentException('Video compression failed. Use a shorter clip or contact the site administrator.');
        }
        @chmod($target, 0640);
        return ['storage_name' => $targetName . '.mp4', 'mime_type' => 'video/mp4', 'size_bytes' => filesize($target)];
    }

    if ($mime === 'video/quicktime' || (int) $file['size'] > 8 * 1024 * 1024) {
        @unlink($temporary);
        throw new InvalidArgumentException('This host cannot compress that video. Use a clip under 8 MB or ask the administrator to enable FFmpeg.');
    }
    $ffprobe = tmthApplicantFfprobe();
    if ($ffprobe === null) {
        @unlink($temporary);
        throw new InvalidArgumentException('Server-side video validation requires FFmpeg or FFprobe. Ask the administrator to enable it, or use the photo option.');
    }
    try {
        tmthApplicantProbeVideo($ffprobe, $temporary);
    } catch (Throwable $exception) {
        @unlink($temporary);
        throw $exception;
    }
    $extension = $extensions[$mime];
    $target = $directory . DIRECTORY_SEPARATOR . $targetName . '.' . $extension;
    if (!rename($temporary, $target)) {
        @unlink($temporary);
        throw new RuntimeException('The video could not be saved.');
    }
    @chmod($target, 0640);
    return ['storage_name' => $targetName . '.' . $extension, 'mime_type' => $mime, 'size_bytes' => filesize($target)];
}

function tmthApplicantRemoveFile(string $storageName): void
{
    $path = tmthApplicantMediaPath($storageName);
    if ($path !== null && is_file($path)) {
        @unlink($path);
    }
}

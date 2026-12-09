<?php

function tmthCaseStatuses(): array
{
    return [
        'pending' => ['received', 'under_review', 'contacting_applicant'],
        'approved' => ['approved', 'awaiting_support', 'assistance_in_progress', 'completed'],
        'rejected' => ['not_approved'],
    ];
}

function tmthCaseEvent(PDO $pdo, int $id, string $event, ?int $actor = null, ?string $status = null, ?int $reference = null, ?string $note = null): void
{
    $query = $pdo->prepare(
        'INSERT INTO tmth_application_events (application_id, actor_id, event_type, public_status, reference_id, internal_note, created_at)
         VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())'
    );
    $query->execute([$id, $actor, $event, $status, $reference, $note]);
}

function tmthCasePhone(string $value): string
{
    $digits = preg_replace('/\D/', '', $value);
    if (preg_match('/\A(?:0088|88)(01\d{9})\z/', $digits, $match)) {
        return $match[1];
    }
    return $digits;
}

function tmthCaseDocumentDirectory(): string
{
    $directory = dirname(__DIR__, 2) . '/tmth-application-documents';
    if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new RuntimeException('Private application document storage is unavailable.');
    }
    $resolved = realpath($directory);
    $root = realpath(dirname(__DIR__));
    if ($resolved === false || $root === false || $resolved === $root ||
        str_starts_with($resolved, $root . DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('Private application document storage is unavailable.');
    }
    return $resolved;
}

function tmthCaseDocumentPath(string $filename): ?string
{
    if (!preg_match('/\A[A-Za-z0-9_.-]+\z/', $filename) || $filename === '.' || $filename === '..' || $filename[0] === '.') {
        return null;
    }
    $path = tmthCaseDocumentDirectory() . '/' . $filename;
    if (!is_file($path)) {
        $path = dirname(__DIR__) . '/assets/images/application/' . $filename;
    }
    return is_file($path) && !is_link($path) ? $path : null;
}

function tmthCaseIssueTracking(PDO $pdo, int $id, string $status): string
{
    $code = 'TMTH-' . strtoupper(bin2hex(random_bytes(16)));
    $query = $pdo->prepare(
        'INSERT INTO tmth_application_tracking (application_id, token_hash, public_status) VALUES (?, ?, ?)'
    );
    $query->execute([$id, hash('sha256', $code), $status]);
    return $code;
}

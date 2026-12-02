<?php

function tmthIssueTracking(PDO $pdo, string $type, int $id): ?string
{
    if ($id < 1) {
        return null;
    }
    try {
        $token = bin2hex(random_bytes(32));
        $statement = $pdo->prepare(
            'INSERT INTO tmth_public_tracking (token_hash, record_type, record_id) VALUES (?, ?, ?)'
        );
        $statement->execute([hash('sha256', $token), $type, $id]);
        return $token;
    } catch (PDOException $exception) {
        error_log('TMTH tracking link issuance failed');
        return null;
    }
}

function tmthTrackingHref(string $token): string
{
    return 'track.php?code=' . rawurlencode($token);
}

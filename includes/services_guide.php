<?php

function servicesGuidePath(): string
{
    return dirname(__DIR__, 2) . '/tmth-services-guide.pdf';
}

function claimServicesGuideRequest(string $email, string $rateKey): bool
{
    $path = dirname(__DIR__, 2) . '/tmth-services-guide-rate.json';
    $previousMask = umask(0077);
    $handle = @fopen($path, 'c+');
    umask($previousMask);
    if ($handle === false) {
        return false;
    }

    try {
        if (!flock($handle, LOCK_EX)) {
            return false;
        }
        $raw = stream_get_contents($handle);
        $state = $raw === '' ? [] : json_decode((string) $raw, true);
        if (!is_array($state)) {
            return false;
        }
        $day = gmdate('Y-m-d');
        if (($state['day'] ?? '') !== $day) {
            $state = ['day' => $day, 'recipients' => []];
        }
        $recipient = hash_hmac('sha256', strtolower($email), $rateKey);
        if (count($state['recipients']) >= 25 || in_array($recipient, $state['recipients'], true)) {
            return false;
        }
        $state['recipients'][] = $recipient;
        $encoded = json_encode($state);
        rewind($handle);
        return ftruncate($handle, 0) && fwrite($handle, $encoded) === strlen($encoded) && fflush($handle);
    } finally {
        fclose($handle);
    }
}

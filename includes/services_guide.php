<?php

function servicesGuidePath(): string
{
    return dirname(__DIR__, 2) . '/tmth-services-guide.pdf';
}

function updateServicesGuideRate(callable $change): bool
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
        $state = $change($state);
        if ($state === null) {
            return false;
        }
        $encoded = json_encode($state);
        rewind($handle);
        return ftruncate($handle, 0) && fwrite($handle, $encoded) === strlen($encoded) && fflush($handle);
    } finally {
        fclose($handle);
    }
}

function emailServicesGuide(string $email, bool $requirePdf = true): string
{
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'invalid';
    }

    $config = tmthMailConfig();
    $pdf = is_readable(servicesGuidePath()) ? servicesGuidePath() : null;
    if (($requirePdf && $pdf === null) || empty($config['smtp_password']) ||
        !is_readable(dirname(__DIR__) . '/vendor/autoload.php')) {
        return 'unavailable';
    }
    $day = gmdate('Y-m-d');
    $recipient = hash_hmac('sha256', strtolower($email), $config['smtp_password']);
    $claim = updateServicesGuideRate(static function (array $state) use ($day, $recipient): ?array {
        if (($state['day'] ?? '') !== $day) {
            $state = ['day' => $day, 'recipients' => [], 'attempts' => 0];
        }
        $state['attempts'] ??= count($state['recipients']);
        if ($state['attempts'] >= 25 || in_array($recipient, $state['recipients'], true)) {
            return null;
        }
        $state['recipients'][] = $recipient;
        ++$state['attempts'];
        return $state;
    });
    if (!$claim) {
        return 'limited';
    }

    $body = "True Man True Help (TMTH) offers GP consultations and skills development training.\n"
        . "Apply for GP services: https://tmth.online/programs.php?program=gp#request\n"
        . "Apply for training: https://tmth.online/programs.php?program=training#request\n\n"
        . "ট্রু ম্যান ট্রু হেল্পের জিপি পরামর্শ ও দক্ষতা উন্নয়ন প্রশিক্ষণের জন্য উপরের লিংকে আবেদন করুন।";
    if ($pdf !== null) {
        $body .= "\n\nThe TMTH services guide PDF is attached. সেবার পিডিএফ গাইড সংযুক্ত আছে।";
    }
    if (sendTmthEmail($config, $email, 'Your TMTH services guide | TMTH সেবার তথ্য', $body, $pdf)) {
        return 'sent';
    }
    updateServicesGuideRate(static function (array $state) use ($day, $recipient): ?array {
        if (($state['day'] ?? '') !== $day) {
            return null;
        }
        $state['recipients'] = array_values(array_diff($state['recipients'], [$recipient]));
        return $state;
    });
    return 'failed';
}

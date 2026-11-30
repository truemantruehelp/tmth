<?php

function notifyProgramTeam(): void
{
    // On cPanel this file sits in the account home directory, outside public_html.
    $path = dirname(__DIR__, 2) . '/tmth-mail.ini';
    if (!is_readable($path)) {
        return;
    }

    $config = @parse_ini_file($path, false, INI_SCANNER_RAW);
    $sender = $config['from_email'] ?? '';
    $recipient = $config['notification_email'] ?? '';
    $key = trim($config['brevo_api_key'] ?? '');
    if (!filter_var($sender, FILTER_VALIDATE_EMAIL) ||
        !filter_var($recipient, FILTER_VALIDATE_EMAIL) ||
        $key === '' || preg_match('/[\r\n]/', $key) ||
        !function_exists('curl_init')) {
        error_log('TMTH programme notification configuration is incomplete');
        return;
    }

    $request = curl_init('https://api.brevo.com/v3/smtp/email');
    if ($request === false) {
        error_log('TMTH programme notification could not initialize');
        return;
    }
    curl_setopt_array($request, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['api-key: ' . $key, 'Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_POSTFIELDS => json_encode([
            'sender' => ['name' => 'True Man True Help', 'email' => $sender],
            'to' => [['email' => $recipient]],
            'subject' => 'New TMTH programme request',
            'textContent' => 'A new request was submitted. Sign in to the TMTH staff dashboard to review it.',
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT => 4,
    ]);
    $result = curl_exec($request);
    $status = (int) curl_getinfo($request, CURLINFO_HTTP_CODE);
    curl_close($request);
    if ($result === false || $status !== 201) {
        error_log('TMTH programme notification failed (HTTP ' . $status . ')');
    }
}

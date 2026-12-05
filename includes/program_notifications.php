<?php

use PHPMailer\PHPMailer\PHPMailer;

function tmthMailConfig(): array
{
    $path = dirname(__DIR__, 2) . '/tmth-mail.ini';
    if (!is_readable($path)) {
        return [];
    }

    $config = @parse_ini_file($path, false, INI_SCANNER_RAW);
    return is_array($config) ? $config : [];
}

function tmthMailerAutoloadPath(): ?string
{
    $candidates = [
        dirname(__DIR__) . '/vendor/autoload.php',
        dirname(__DIR__, 2) . '/vendor/autoload.php',
    ];
    foreach ($candidates as $candidate) {
        if (is_readable($candidate)) {
            return $candidate;
        }
    }
    return null;
}

function sendTmthEmail(array $config, string $recipient, string $subject, string $body, ?string $pdf = null): bool
{
    $username = trim((string) ($config['smtp_username'] ?? ''));
    $password = (string) ($config['smtp_password'] ?? '');
    $recipient = trim($recipient);
    $fromEmail = trim((string) ($config['from_email'] ?? $username));
    $host = trim((string) ($config['smtp_host'] ?? getenv('TMTH_SMTP_HOST') ?: 's11643.sgp1.stableserver.net'));
    $portValue = $config['smtp_port'] ?? getenv('TMTH_SMTP_PORT') ?: '465';
    $port = filter_var($portValue, FILTER_VALIDATE_INT);
    $security = strtolower(trim((string) ($config['smtp_secure'] ?? $config['smtp_encryption'] ?? '')));
    if ($security === '') {
        $security = $port === 465 ? 'ssl' : 'tls';
    }
    $securityModes = [
        'ssl' => PHPMailer::ENCRYPTION_SMTPS,
        'smtps' => PHPMailer::ENCRYPTION_SMTPS,
        'tls' => PHPMailer::ENCRYPTION_STARTTLS,
        'starttls' => PHPMailer::ENCRYPTION_STARTTLS,
    ];
    $validHost = filter_var($host, FILTER_VALIDATE_IP)
        || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME);
    $autoload = tmthMailerAutoloadPath();
    if (!filter_var($username, FILTER_VALIDATE_EMAIL) ||
        !filter_var($fromEmail, FILTER_VALIDATE_EMAIL) ||
        !filter_var($recipient, FILTER_VALIDATE_EMAIL) ||
        $password === '' || !$validHost || $port === false || $port < 1 || $port > 65535 ||
        !isset($securityModes[$security]) || $autoload === null) {
        error_log('TMTH SMTP configuration or PHPMailer installation is incomplete');
        return false;
    }

    try {
        require_once $autoload;
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $host;
        $mail->Port = $port;
        $mail->SMTPSecure = $securityModes[$security];
        $mail->SMTPAuth = true;
        $mail->Username = $username;
        $mail->Password = $password;
        $mail->Timeout = 15;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->setFrom($fromEmail, trim((string) ($config['from_name'] ?? 'True Man True Help')));
        $mail->addAddress($recipient);
        $mail->Subject = $subject;
        $mail->Body = $body;
        if ($pdf !== null) {
            if (!is_readable($pdf)) {
                error_log('TMTH email attachment is unavailable');
                return false;
            }
            $mail->addAttachment($pdf, 'TMTH-Services-Guide.pdf', PHPMailer::ENCODING_BASE64, 'application/pdf');
        }
        return $mail->send();
    } catch (Throwable $exception) {
        error_log('TMTH SMTP delivery failed (' . get_class($exception) . ')');
        return false;
    }
}

function notifyProgramTeam(): void
{
    $config = tmthMailConfig();
    $recipient = trim($config['notification_email'] ?? '');
    if ($recipient !== '') {
        sendTmthEmail($config, $recipient, 'New TMTH programme request',
            'A new request was submitted. Sign in to the TMTH staff dashboard to review it.');
    }
}

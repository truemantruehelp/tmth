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

function sendTmthEmail(array $config, string $recipient, string $subject, string $body, ?string $pdf = null): bool
{
    $username = trim($config['smtp_username'] ?? '');
    $password = $config['smtp_password'] ?? '';
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (!filter_var($username, FILTER_VALIDATE_EMAIL) ||
        !filter_var($recipient, FILTER_VALIDATE_EMAIL) ||
        $password === '' || !is_readable($autoload)) {
        error_log('TMTH programme notification configuration is incomplete');
        return false;
    }

    try {
        require_once $autoload;
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = 's11643.sgp1.stableserver.net';
        $mail->Port = 465;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->SMTPAuth = true;
        $mail->Username = $username;
        $mail->Password = $password;
        $mail->Timeout = 5;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->setFrom($username, 'True Man True Help');
        $mail->addAddress($recipient);
        $mail->Subject = $subject;
        $mail->Body = $body;
        if ($pdf !== null) {
            $mail->addAttachment($pdf, 'TMTH-Services-Guide.pdf', PHPMailer::ENCODING_BASE64, 'application/pdf');
        }
        return $mail->send();
    } catch (Throwable $exception) {
        error_log('TMTH SMTP delivery failed');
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

<?php

use PHPMailer\PHPMailer\PHPMailer;

function notifyProgramTeam(): void
{
    $path = dirname(__DIR__, 2) . '/tmth-mail.ini';
    if (!is_readable($path)) {
        return;
    }

    $config = @parse_ini_file($path, false, INI_SCANNER_RAW);
    $username = trim($config['smtp_username'] ?? '');
    $password = $config['smtp_password'] ?? '';
    $recipient = trim($config['notification_email'] ?? '');
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (!filter_var($username, FILTER_VALIDATE_EMAIL) ||
        !filter_var($recipient, FILTER_VALIDATE_EMAIL) ||
        $password === '' || !is_readable($autoload)) {
        error_log('TMTH programme notification configuration is incomplete');
        return;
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
        $mail->Subject = 'New TMTH programme request';
        $mail->Body = 'A new request was submitted. Sign in to the TMTH staff dashboard to review it.';
        $mail->send();
    } catch (Throwable $exception) {
        error_log('TMTH programme SMTP notification failed');
    }
}

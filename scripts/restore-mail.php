<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
ini_set('display_errors', '0');
function stopMailRepair(string $reason): void {
    fwrite(STDERR, $reason . PHP_EOL);
    exit(1);
}
$home = getenv('HOME');
if (!$home || realpath(getcwd()) !== realpath($home . '/public_html')) {
    stopMailRepair('Run from public_html.');
}
require_once getcwd() . '/includes/program_notifications.php';
$path = $home . '/tmth-mail.ini';
$config = tmthMailConfig();
$user = trim($config['smtp_username'] ?? '');
$password = $config['smtp_password'] ?? '';
if (!filter_var($user, FILTER_VALIDATE_EMAIL) || $password === '' ||
    !filter_var(trim($config['from_email'] ?? $user), FILTER_VALIDATE_EMAIL)) {
    stopMailRepair('Check smtp_username, smtp_password and from_email in ~/tmth-mail.ini.');
}
if (!tmthMailerAutoloadPath() || !extension_loaded('openssl')) {
    stopMailRepair('PHPMailer or OpenSSL missing. Check Composer dependencies.');
}
try {
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = 'mail.tmth.online';
    $mail->Port = 465;
    $mail->SMTPSecure = 'ssl';
    $mail->SMTPAuth = true;
    $mail->Username = $user;
    $mail->Password = $password;
    $mail->Timeout = 15;
    if (!$mail->smtpConnect()) {
        stopMailRepair('SMTP connection failed.');
    }
    $mail->smtpClose();
} catch (Throwable $e) {
    stopMailRepair('SMTP login failed. Check TLS, port 465 and mailbox credentials. INI unchanged.');
}
$raw = file_get_contents($path);
if ($raw === false || is_link($path)) {
    stopMailRepair('Cannot safely update INI.');
}
$settings = ['smtp_host'=>'mail.tmth.online', 'smtp_port'=>'465', 'smtp_secure'=>'ssl', 'smtp_encryption'=>'ssl'];
$updated = preg_replace('/^[ \t]*smtp_(host|port|secure|encryption)[ \t]*=.*$/mi', '', $raw);
if ($updated === null) {
    stopMailRepair('INI processing failed.');
}
$updated = ltrim($updated, "\r\n");
foreach ($settings as $key => $value) {
    $updated = "$key = $value\n" . $updated;
}
$parsed = @parse_ini_string($updated, false, INI_SCANNER_RAW);
$expected = array_replace($config, $settings);
if (!is_array($parsed) || $parsed != $expected || $parsed['smtp_password'] !== $password) {
    stopMailRepair('INI verification failed. Original retained.');
}
if ($updated !== $raw) {
    umask(0077);
    $backup = tempnam($home, 'tmth-mail-backup-');
    $tmp = tempnam($home, 'tmth-mail-new-');
    if (!$backup || !$tmp || dirname($backup) !== $home || dirname($tmp) !== $home ||
        file_put_contents($backup, $raw) !== strlen($raw) ||
        file_put_contents($tmp, $updated) !== strlen($updated) ||
        file_get_contents($path) !== $raw || !rename($tmp, $path)) {
        stopMailRepair('Could not safely save INI.');
    }
    echo "Private backup saved at $backup\n";
}
echo "SMTP login OK. mail.tmth.online SSL 465 configured. No message sent.\n";

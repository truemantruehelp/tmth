<?php

function programAccess(PDO $pdo): ?string
{
    $role=tmthActiveRole($pdo);
    return in_array($role,['admin','gp','training'],true) ? $role : null;
}

function programLoginDestination(PDO $pdo): string
{
    if (isAdmin()) {
        return 'admin/index.php';
    }

    try {
        return match (programAccess($pdo)) {
            'gp' => 'admin/gp_dashboard.php',
            'training' => 'admin/program_requests.php',
            default => 'dashboard.php',
        };
    } catch (PDOException $exception) {
        error_log('TMTH programme access lookup unavailable');
    }

    return 'dashboard.php';
}

function requireProgramAccess(PDO $pdo, bool $adminOnly = false): string
{
    header('Cache-Control: no-store, private');
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, nofollow');

    if (!isLoggedIn() || empty($_SESSION['password_authenticated'])) {
        $destinations = [
            'gp_dashboard.php' => 'doctor-dashboard',
            'gp_doctors.php' => 'doctor-directory',
            'gp_enrollments.php' => 'doctor-applications',
            'gp_service_certificates.php' => 'doctor-certificates',
            'discord_notifications.php' => 'discord-announcements',
        ];
        $page = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        redirect('../login.php?next=' . ($destinations[$page] ?? 'programs'));
    }

    try {
        $access = programAccess($pdo);
    } catch (PDOException $exception) {
        error_log('TMTH programme access lookup unavailable');
        http_response_code(503);
        exit('Programme services are temporarily unavailable.');
    }

    if ($access === null || ($adminOnly && $access !== 'admin')) {
        http_response_code(403);
        exit('Your account does not have access to this service.');
    }

    return $access;
}

function programEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

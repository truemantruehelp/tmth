<?php
$staffDirectory = dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
$staffSiteDirectory = basename($staffDirectory) === 'admin' ? dirname($staffDirectory) : $staffDirectory;
$staffUrl = static function (string $path) use ($staffSiteDirectory): string {
    return programEscape(rtrim($staffSiteDirectory, '/') . '/' . $path);
};
?>
<!doctype html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="<?= $staffUrl('assets/images/tmth-mark.png') ?>">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= programEscape($pageTitle) ?> | TMTH staff</title>
    <link rel="stylesheet" href="<?= $staffUrl('assets/css/program-staff.css?v=gp80') ?>">
    <?php if (($access ?? null) === 'gp'): ?>
    <link rel="stylesheet" href="<?= $staffUrl('assets/css/gp-rx.css?v=1') ?>">
    <?php endif; ?>
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<header class="masthead">
    <div class="wrap">
        <strong><img src="<?= $staffUrl('assets/images/tmth-mark.png') ?>" width="40" height="40" alt="" style="vertical-align:middle; margin-inline-end:.35rem"> True Man True Help</strong>
        <nav aria-label="Staff navigation">
            <?php if (($access ?? null) === 'gp'): ?>
                <a href="<?= $staffUrl('admin/gp_dashboard.php') ?>">Doctor dashboard</a>
                <a href="<?= $staffUrl('admin/program_requests.php#start-rx') ?>">Create prescription</a>
            <?php endif; ?>
            <?php if (in_array(($access ?? null), ['gp', 'training', 'admin'], true)): ?><a href="<?= $staffUrl('admin/program_requests.php') ?>">Requests</a><?php endif; ?>
            <?php if (!empty($canManageApplicantStories)): ?><a href="<?= $staffUrl('new_applicant_stories.php') ?>">New Applicant Stories</a><?php endif; ?>
            <?php if (($access ?? null) === 'gp'): ?>
                <a href="<?= $staffUrl('admin/gp_patient.php') ?>">Patient dashboard</a>
                <a href="<?= $staffUrl('admin/gp_doctors.php') ?>">My doctor profile</a>
            <?php endif; ?>
            <?php if (!empty($isProgrammeAdmin)): ?>
                <a href="<?= $staffUrl('admin/program_staff.php') ?>">Staff access</a>
                <a href="<?= $staffUrl('admin/gp_doctors.php') ?>">Doctor directory</a>
                <a href="<?= $staffUrl('admin/gp_enrollments.php') ?>">Doctor applications</a>
                <a href="<?= $staffUrl('admin/discord_notifications.php') ?>">Discord announcements</a>
                <a href="<?= $staffUrl('admin/index.php') ?>">Admin dashboard</a>
            <?php endif; ?>
            <?php if (in_array(($access ?? ''), ['gp','admin'], true)): ?>
                <a href="<?= $staffUrl('how-to-use.php') ?>?guide=<?= $access === 'gp' ? 'doctor' : 'admin' ?>">How to use TMTH</a>
            <?php endif; ?>
            <a href="<?= $staffUrl('roles.php') ?>">Switch role</a>
            <a href="<?= $staffUrl('logout.php') ?>">Sign out</a>
        </nav>
    </div>
</header>
<main class="wrap" id="main-content" tabindex="-1">

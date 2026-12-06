<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= programEscape($pageTitle) ?> | TMTH staff</title>
    <link rel="stylesheet" href="../assets/css/program-staff.css?v=gp3">
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<header class="masthead">
    <div class="wrap">
        <strong>True Man True Help</strong>
        <nav aria-label="Staff navigation">
            <?php if (($access ?? null) === 'gp'): ?>
                <a href="gp_dashboard.php">Doctor dashboard</a>
            <?php endif; ?>
            <?php if (in_array(($access ?? null), ['gp', 'training', 'admin'], true)): ?><a href="program_requests.php">Requests</a><?php endif; ?>
            <?php if (!empty($canManageApplicantStories)): ?><a href="new_applicant_stories.php">New Applicant Stories</a><?php endif; ?>
            <?php if (($access ?? null) === 'gp'): ?>
                <a href="gp_patient.php">Patient lookup</a>
                <a href="gp_doctors.php">My doctor profile</a>
            <?php endif; ?>
            <?php if ($isProgrammeAdmin): ?>
                <a href="/admin/program_staff.php">Staff access</a>
                <a href="gp_doctors.php">Doctor directory</a>
                <a href="gp_enrollments.php">Doctor applications</a>
                <a href="discord_notifications.php">Discord announcements</a>
                <a href="index.php">Admin dashboard</a>
            <?php endif; ?>
            <a href="../logout.php">Sign out</a>
        </nav>
    </div>
</header>
<main class="wrap" id="main-content" tabindex="-1">

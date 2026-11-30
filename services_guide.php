<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/program_access.php';
require_once __DIR__ . '/includes/program_notifications.php';
require_once __DIR__ . '/includes/services_guide.php';

header('Cache-Control: no-store, private');
$_SESSION['tmth_guide_token'] ??= bin2hex(random_bytes(32));
$error = '';
$ready = is_readable(servicesGuidePath());
$sent = !empty($_SESSION['tmth_guide_sent']);
unset($_SESSION['tmth_guide_sent']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) filter_input(INPUT_POST, 'email'));
    $config = tmthMailConfig();
    if (!hash_equals($_SESSION['tmth_guide_token'], (string) filter_input(INPUT_POST, 'token'))) {
        http_response_code(403);
        $error = 'Refresh this page and try again. পেজটি রিফ্রেশ করে আবার চেষ্টা করুন।';
    } elseif (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(422);
        $error = 'Enter a valid email address. একটি সঠিক ইমেইল ঠিকানা দিন।';
    } elseif (!$ready || empty($config['smtp_password']) || !is_readable(__DIR__ . '/vendor/autoload.php')) {
        http_response_code(503);
        $error = 'Email delivery is temporarily unavailable. ইমেইল সেবা সাময়িকভাবে বন্ধ আছে।';
    } elseif (!claimServicesGuideRequest($email, $config['smtp_password'])) {
        http_response_code(429);
        $error = 'This inbox may already have received the guide, or today’s sending limit was reached. আগে ইনবক্স দেখুন অথবা আগামীকাল চেষ্টা করুন।';
    } elseif (!sendTmthEmail($config, $email, 'Your TMTH services guide | TMTH সেবার তথ্য',
        "Thank you for your interest in True Man True Help. Our programmes include GP consultations and skills development training. The requested services guide is attached.\n\n"
        . "ট্রু ম্যান ট্রু হেল্পের সেবার তথ্য সংযুক্ত পিডিএফে পাবেন।\n\nhttps://tmth.online/programs.php",
        servicesGuidePath())) {
        http_response_code(503);
        $error = 'The email could not be sent. ইমেইল পাঠানো যায়নি।';
    } else {
        $_SESSION['tmth_guide_sent'] = true;
        unset($_SESSION['tmth_guide_token']);
        header('Location: services_guide.php', true, 303);
        exit;
    }
}

$page_title = 'Email me the TMTH services guide';
include __DIR__ . '/includes/header.php';
?>
<main class="container py-5">
    <section class="card p-4 mx-auto" style="max-width: 42rem" aria-labelledby="guide-heading">
        <h1 class="h3" id="guide-heading">Email me the TMTH services guide</h1>
        <p lang="bn">জিপি স্বাস্থ্যসেবা ও দক্ষতা উন্নয়ন প্রশিক্ষণের তথ্য ইমেইলে নিন।</p>
        <?php if ($error !== ''): ?>
            <p class="alert alert-danger" role="alert"><?= programEscape($error) ?></p>
        <?php elseif ($sent): ?>
            <p class="alert alert-success" role="status">Guide sent. Check your inbox or spam folder. <span lang="bn">গাইড পাঠানো হয়েছে। ইনবক্স বা স্প্যাম ফোল্ডার দেখুন।</span></p>
        <?php endif; ?>
        <?php if ($ready): ?>
            <form method="post">
                <input type="hidden" name="token" value="<?= programEscape($_SESSION['tmth_guide_token']) ?>">
                <label class="form-label" for="guide-email">Your email address / <span lang="bn">আপনার ইমেইল</span></label>
                <input class="form-control mb-3" type="email" id="guide-email" name="email" maxlength="254" autocomplete="email" required>
                <p>We use this address to send the guide you request.</p>
                <button class="btn btn-primary" type="submit">Email me the PDF</button>
            </form>
        <?php else: ?>
            <p>The guide will be available here once TMTH publishes it.</p>
        <?php endif; ?>
        <p class="mt-3 mb-0"><a href="programs.php">View programmes and apply</a></p>
    </section>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>

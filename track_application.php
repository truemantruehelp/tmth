<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/config.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

$page_title = 'Track a Financial Help Application | TMTH';
$csrfKey = 'tmth_application_tracking_csrf';
$_SESSION[$csrfKey] ??= bin2hex(random_bytes(32));
$token = (string) $_SESSION[$csrfKey];
$message = '';
$result = null;
$statusLabels = [
    'received' => ['Application received', 'আবেদন গ্রহণ করা হয়েছে'],
    'under_review' => ['Under review', 'পর্যালোচনা চলছে'],
    'contacting_applicant' => ['TMTH is contacting the applicant', 'TMTH আবেদনকারীর সঙ্গে যোগাযোগ করছে'],
    'approved' => ['Application approved', 'আবেদন অনুমোদিত হয়েছে'],
    'awaiting_support' => ['Waiting for assistance to be arranged', 'সহায়তার ব্যবস্থা করা হচ্ছে'],
    'assistance_in_progress' => ['Assistance is in progress', 'সহায়তা কার্যক্রম চলছে'],
    'completed' => ['Assistance completed', 'সহায়তা সম্পন্ন হয়েছে'],
    'not_approved' => ['Application review completed', 'আবেদনের পর্যালোচনা সম্পন্ন হয়েছে'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($token, $postedToken)) {
        http_response_code(403);
        exit('Refresh the page and try again.');
    }

    $trackingCode = strtoupper(preg_replace('/\s+/', '', (string) ($_POST['tracking_code'] ?? '')));
    if (!preg_match('/\ATMTH-[A-F0-9]{32}\z/', $trackingCode)) {
        $message = 'We could not find a matching tracking code. Check the code and try again. / ট্র্যাকিং কোডটি মিলছে না। কোডটি দেখে আবার চেষ্টা করুন।';
    } else {
        try {
            $query = $pdo->prepare(
                'SELECT public_status, status_updated_at
                 FROM tmth_application_tracking
                 WHERE token_hash = ?
                 LIMIT 1'
            );
            $query->execute([hash('sha256', $trackingCode)]);
            $row = $query->fetch(PDO::FETCH_ASSOC);
            if ($row && isset($statusLabels[$row['public_status']])) {
                $result = [
                    'label' => $statusLabels[$row['public_status']],
                    'updated_at' => (string) $row['status_updated_at'],
                ];
            } else {
                $message = 'We could not find a matching tracking code. Check the code and try again. / ট্র্যাকিং কোডটি মিলছে না। কোডটি দেখে আবার চেষ্টা করুন।';
            }
        } catch (PDOException $exception) {
            error_log('TMTH application tracking lookup unavailable');
            $message = 'Status checking is temporarily unavailable. Please contact TMTH. / আবেদনের অবস্থা দেখা যাচ্ছে না। TMTH-এর সঙ্গে যোগাযোগ করুন।';
        }
    }
}

include __DIR__ . '/includes/header.php';
?>
<main class="container py-5" style="max-width: 760px">
    <div class="mb-4">
        <p class="text-uppercase text-primary fw-semibold mb-2">Applicant support</p>
        <h1 class="h2">Track your financial help application</h1>
        <p class="text-muted">আর্থিক সহায়তার আবেদনের অবস্থা দেখুন</p>
        <p>Enter the private tracking code shown after you submitted your application. This page only shows the current public status; it never displays your application details or staff notes.</p>
        <p lang="bn">আবেদন জমা দেওয়ার পর দেখানো ব্যক্তিগত ট্র্যাকিং কোডটি লিখুন। এখানে শুধু বর্তমান অবস্থা দেখা যাবে—আবেদনের ব্যক্তিগত তথ্য বা কর্মীদের নোট দেখানো হয় না।</p>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alert alert-warning" role="alert"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <form method="post" class="card card-body shadow-sm mb-4" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
        <label class="form-label fw-semibold" for="tracking_code">Application tracking code · আবেদনের ট্র্যাকিং কোড</label>
        <input class="form-control form-control-lg text-uppercase" id="tracking_code" name="tracking_code" type="text"
               maxlength="37" pattern="TMTH-[A-Fa-f0-9]{32}" placeholder="TMTH-0123456789ABCDEF0123456789ABCDEF"
               autocomplete="off" autocapitalize="characters" spellcheck="false" required>
        <p class="form-text">Keep this code private. TMTH cannot recover it if it is lost. / কোডটি গোপন রাখুন। হারিয়ে গেলে TMTH এটি পুনরুদ্ধার করতে পারবে না।</p>
        <button class="btn btn-primary" type="submit">Check status · অবস্থা দেখুন</button>
    </form>

    <?php if ($result !== null): ?>
        <section class="card border-success shadow-sm" aria-live="polite">
            <div class="card-body">
                <h2 class="h5">Current status · বর্তমান অবস্থা</h2>
                <p class="fs-5 mb-2"><?= htmlspecialchars($result['label'][0], ENT_QUOTES, 'UTF-8') ?></p>
                <p lang="bn" class="mb-2"><?= htmlspecialchars($result['label'][1], ENT_QUOTES, 'UTF-8') ?></p>
                <p class="small text-muted mb-0">Last updated · সর্বশেষ হালনাগাদ:
                    <time datetime="<?= htmlspecialchars($result['updated_at'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($result['updated_at'], ENT_QUOTES, 'UTF-8') ?> UTC</time>
                </p>
                <p class="small text-muted mt-3 mb-0">For help, contact TMTH using the contact details on this website. / সহায়তার জন্য ওয়েবসাইটে দেওয়া যোগাযোগের তথ্য ব্যবহার করুন।</p>
            </div>
        </section>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>

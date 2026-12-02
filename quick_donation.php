<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/mobile_donation.php';
require_once __DIR__ . '/includes/program_access.php';
require_once __DIR__ . '/includes/public_tracking.php';

header('Cache-Control: no-store, private');
$_SESSION['tmth_quick_donation_token'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['tmth_quick_donation_token'];
$receipt = $_SESSION['tmth_quick_donation_receipt'] ?? null;
$trackingCode = $_SESSION['tmth_quick_donation_tracking'] ?? null;
unset($_SESSION['tmth_quick_donation_receipt'], $_SESSION['tmth_quick_donation_tracking']);
$draft = $_SESSION['tmth_quick_donation_draft'] ?? [];
unset($_SESSION['tmth_quick_donation_draft']);
$campaignId = (int) ($draft['campaign'] ?? 0);
$amount = $draft['amount'] ?? '';
$signedIn = isLoggedIn() && !empty($_SESSION['password_authenticated']) && !isGuestUser();
$mode = $signedIn ? 'account' : 'guest';
$transaction = '';
$error = '';

$campaigns = $pdo->query(
    "SELECT p.id, p.title, c.name AS category FROM campaigns p
     LEFT JOIN categories c ON c.id = p.category_id
     WHERE p.status = 'active' ORDER BY c.name, p.title"
)->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($token, (string) filter_input(INPUT_POST, 'token'))) {
        http_response_code(403);
        exit('Refresh the donation page before submitting again.');
    }

    $campaignId = (int) filter_input(INPUT_POST, 'campaign', FILTER_VALIDATE_INT);
    $amount = trim((string) filter_input(INPUT_POST, 'amount'));
    $validAmount = tmthDonationAmount($amount);
    $transaction = strtoupper(trim((string) filter_input(INPUT_POST, 'transaction')));
    $mode = (string) filter_input(INPUT_POST, 'mode');
    if (!isset($campaigns[$campaignId]) || $validAmount === null || !in_array($mode, ['account', 'guest'], true)) {
        $error = 'Choose an active cause, a valid BDT amount and a donor option.';
    } elseif ($mode === 'account' && !$signedIn) {
        $_SESSION['tmth_quick_donation_draft'] = ['campaign' => $campaignId, 'amount' => $validAmount];
        header('Location: login.php?next=chat-donation', true, 303);
        exit;
    } elseif (!preg_match('/\A[A-Z0-9]{6,30}\z/', $transaction)) {
        $error = 'Enter the bKash transaction ID shown after payment.';
    } else {
        $duplicate = $pdo->prepare(
            "SELECT id FROM donations WHERE payment_method = 'bikash' AND UPPER(TRIM(transaction_id)) = ?
             AND status IN ('pending', 'completed') LIMIT 1"
        );
        $duplicate->execute([$transaction]);
        if ($duplicate->fetchColumn()) {
            $error = 'This transaction ID has already been submitted. Contact TMTH if you need help.';
        } else {
            $guest = $mode === 'guest';
            $donation = createDonation(
                $campaignId, $guest ? 'Anonymous donor' : ($_SESSION['user_name'] ?? 'TMTH donor'),
                $guest ? null : ($_SESSION['user_email'] ?? null), $validAmount, 'bikash', '', $guest,
                $guest ? null : (int) $_SESSION['user_id'], 'pending', $transaction
            );
            if ($donation) {
                unset($_SESSION['tmth_quick_donation_token']);
                $_SESSION['tmth_quick_donation_receipt'] = (int) $donation;
                $_SESSION['tmth_quick_donation_tracking'] = tmthIssueTracking($pdo, 'donation', (int) $donation);
                header('Location: quick_donation.php', true, 303);
                exit;
            }
            $error = 'Your donation could not be submitted. Contact TMTH if the payment has already been sent.';
        }
    }
}

$page_title = 'Quick donation';
include __DIR__ . '/includes/header.php';
?>
<main class="container py-5">
    <section class="card shadow-sm p-4 mx-auto" style="max-width: 40rem" aria-labelledby="quick-donation-title">
        <h1 id="quick-donation-title" class="h3">Make a donation</h1>
        <?php if ($receipt): ?>
            <p class="alert alert-success" role="status">Donation #<?= (int) $receipt ?> submitted for payment verification.</p>
            <?php if ($trackingCode): ?><p><a href="<?= htmlspecialchars(tmthTrackingHref($trackingCode), ENT_QUOTES, 'UTF-8') ?>">Save your private donation tracking link</a></p><?php endif; ?>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <p class="alert alert-danger" role="alert"><?= programEscape($error) ?></p>
        <?php endif; ?>
        <?php if ($campaigns && !$receipt): ?>
            <form method="post" class="vstack gap-3">
                <input type="hidden" name="token" value="<?= programEscape($token) ?>">
                <label>Amount (BDT) / টাকার পরিমাণ
                    <input class="form-control" name="amount" inputmode="decimal" maxlength="15" required
                        value="<?= programEscape($amount) ?>">
                </label>
                <label>Cause / অনুদানের খাত
                    <select class="form-select" name="campaign" required>
                        <option value="">Choose a cause</option>
                        <?php foreach ($campaigns as $id => $campaign): ?>
                            <option value="<?= (int) $id ?>" <?= $campaignId === (int) $id ? 'selected' : '' ?>>
                                <?= programEscape(implode(' · ', array_filter([$campaign['category'], $campaign['title']]))) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <fieldset>
                    <legend class="h6">How would you like to donate?</legend>
                    <label class="d-block"><input type="radio" name="mode" value="guest" <?= $mode === 'guest' ? 'checked' : '' ?>>
                        Continue anonymously / নাম প্রকাশ না করে
                    </label>
                    <label class="d-block"><input type="radio" name="mode" value="account" <?= $mode === 'account' ? 'checked' : '' ?>>
                        <?= $signedIn ? 'Use my TMTH account' : 'Sign in to my TMTH account' ?>
                    </label>
                </fieldset>
                <p class="mb-0">Send the amount using bKash <strong>Send Money</strong> to <strong><?= TMTH_DONATION_MOBILE ?></strong>.
                    Then enter the transaction ID from your payment receipt.</p>
                <label>bKash transaction ID
                    <input class="form-control" name="transaction" maxlength="30" autocomplete="off"
                           value="<?= programEscape($transaction) ?>">
                </label>
                <button class="btn btn-success">Continue</button>
            </form>
        <?php elseif (!$receipt): ?>
            <p>There are currently no active causes accepting donations.</p>
        <?php endif; ?>
    </section>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>

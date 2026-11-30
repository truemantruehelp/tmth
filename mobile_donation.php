<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/mobile_donation.php';

$providers = [
    'bkash' => ['bKash', 'https://play.google.com/store/apps/details?id=com.bKash.customerapp'],
    'nagad' => ['Nagad', 'https://play.google.com/store/apps/details?id=com.konasl.nagad'],
];
$method = (string) filter_input(INPUT_GET, 'method');
$amount = tmthDonationAmount((string) filter_input(INPUT_GET, 'amount'));
$page_title = 'Mobile donation';
include __DIR__ . '/includes/header.php';
?>
<main class="container py-5">
    <section class="card shadow-sm p-4 p-md-5 mx-auto" style="max-width: 40rem" aria-labelledby="mobile-donation-title">
        <h1 class="h3" id="mobile-donation-title">Mobile donation</h1>
        <?php if (!isset($providers[$method]) || $amount === null): ?>
            <p>Choose a wallet and enter the amount you want to donate.</p>
            <form method="get" class="vstack gap-3">
                <label class="form-label">Wallet
                    <select class="form-select" name="method" required>
                        <option value="bkash" <?= $method === 'bkash' ? 'selected' : '' ?>>bKash</option>
                        <option value="nagad" <?= $method === 'nagad' ? 'selected' : '' ?>>Nagad</option>
                    </select>
                </label>
                <label class="form-label">Amount in BDT
                    <input class="form-control" name="amount" type="number" min="0.01" max="9999999" step="0.01" required>
                </label>
                <div><button class="btn btn-success">Continue</button></div>
            </form>
        <?php else: ?>
            <p>Use <strong>Send Money</strong> in the <?= $providers[$method][0] ?> app. Check the recipient and amount before confirming.</p>
            <p lang="bn">অ্যাপে সেন্ড মানি ব্যবহার করুন। নিশ্চিত করার আগে প্রাপকের নম্বর ও টাকার পরিমাণ মিলিয়ে নিন।</p>
            <div class="rounded-3 bg-light p-3 mb-3">
                <label for="recipient-number" class="form-label">Recipient mobile</label>
                <div class="input-group mb-3">
                    <input class="form-control" id="recipient-number" readonly value="<?= TMTH_DONATION_MOBILE ?>">
                    <button class="btn btn-outline-success" type="button" data-copy="recipient-number">Copy number</button>
                </div>
                <label for="donation-amount" class="form-label">Amount (BDT)</label>
                <div class="input-group">
                    <input class="form-control" id="donation-amount" readonly value="<?= htmlspecialchars($amount, ENT_QUOTES) ?>">
                    <button class="btn btn-outline-success" type="button" data-copy="donation-amount">Copy amount</button>
                </div>
                <p class="small mt-2 mb-0" id="copy-status" role="status"></p>
            </div>
            <a class="btn btn-success" href="<?= htmlspecialchars($providers[$method][1], ENT_QUOTES) ?>">View the official <?= $providers[$method][0] ?> app</a>
            <?php if ($method === 'bkash'): ?>
                <p class="mt-3 mb-0"><a href="https://www.bkash.com/en/products-services/send-money">bKash Send Money instructions</a></p>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</main>
<script>
document.querySelectorAll('[data-copy]').forEach(button => {
    button.addEventListener('click', async () => {
        const field = document.getElementById(button.dataset.copy);
        const status = document.getElementById('copy-status');
        try {
            await navigator.clipboard.writeText(field.value);
            status.textContent = 'Copied.';
        } catch {
            field.focus();
            field.select();
            status.textContent = 'Copy the selected value.';
        }
    });
});
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>

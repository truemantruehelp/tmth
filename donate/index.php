<?php
chdir(dirname(__DIR__));
require_once 'includes/config.php';
require_once 'includes/campaign_cover.php';

$bn = ($_GET['lang'] ?? '') === 'bn';
$t = static fn($en, $bangla) => $bn ? $bangla : $en;
$esc = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$funds = [];
$projects = [];
try {
    $rows = $pdo->query("
        SELECT f.id AS fund_id, f.name, f.description, c.id, c.title
        FROM categories f
        LEFT JOIN campaigns c ON c.category_id = f.id AND c.status = 'active'
        WHERE f.status = 'active'
        ORDER BY f.name, c.created_at DESC, c.id DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
        $key = (int)$row['fund_id'];
        $funds[$key] ??= $row;
        if ($row['id']) $projects[$key][] = $row;
    }
} catch (Throwable $error) {
    http_response_code(503);
    error_log('Donation directory unavailable');
}
$selected = filter_input(INPUT_GET, 'fund', FILTER_VALIDATE_INT) ?: array_key_first($projects);
if (!isset($projects[$selected])) $selected = array_key_first($projects);
$link = static fn($id, $lang) => '/donate/?' . http_build_query(['fund'=>$id, 'lang'=>$lang]);
?>
<!doctype html>
<html lang="<?= $t('en','bn') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<base href="/">
<title><?= $t('Donate','অনুদান দিন') ?> · True Man True Help</title>
<link rel="stylesheet" href="/assets/css/site-shell.css?v=20261211">
<link rel="stylesheet" href="/assets/css/giving.css">
</head>
<body>
<?php include 'includes/site_nav.php'; ?>
<main class="giving">
<header><div><small>TRUE MAN TRUE HELP &nbsp; / &nbsp; <?= $t('DONATIONS','অনুদান') ?></small>
<h1><?= $t('Choose where to give','কোথায় অনুদান দেবেন বেছে নিন') ?></h1></div>
<a href="<?= $esc($link($selected,$t('bn','en'))) ?>" lang="<?= $t('bn','en') ?>"><?= $t('বাংলা','English') ?></a></header>
<?php if ($selected !== null):
    $current = $funds[$selected]; ?>
<section id="give">
<article>
<img src="<?= $esc(tmthDonationCover($current['name'])) ?>" alt="">
<div><small><?= $t('WHAT YOUR GIFT SUPPORTS','আপনার অনুদানের উদ্দেশ্য') ?></small>
<h2><?= $esc($current['name']) ?></h2>
<p><?= $esc($current['description']) ?></p>
<a href="/campaigns.php?category=<?= $selected ?>"><?= $t('View campaign details','প্রকল্পের বিস্তারিত দেখুন') ?> ↗</a></div>
</article>
<form action="/donate.php" method="get">
<h2><?= $t('Your donation','আপনার অনুদান') ?></h2>
<label for="fund"><?= $t('Fund','তহবিল') ?></label>
<select id="fund">
<?php foreach ($projects as $id=>$group): ?>
<option value="<?= $esc($link($id,$t('en','bn'))) ?>#give" <?= $selected === $id ? 'selected' : '' ?>><?= $esc($funds[$id]['name']) ?></option>
<?php endforeach ?>
</select>
<noscript><style>#fund,label[for=fund]{display:none}</style><a href="<?= $esc($link($selected,$t('en','bn'))) ?>#all"><?= $t('Change fund','তহবিল পরিবর্তন করুন') ?></a></noscript>
<label for="project"><?= $t('Campaign','প্রকল্প') ?></label>
<select id="project" name="campaign" required>
<?php foreach ($projects[$selected] as $item): ?>
<option value="<?= (int)$item['id'] ?>"><?= $esc($item['title']) ?></option>
<?php endforeach ?>
</select>
<label for="amount"><?= $t('Amount (BDT)','পরিমাণ (টাকা)') ?></label>
<div class="presets" hidden>
<?php foreach ([100,500,1000,2000,5000,10000] as $value): ?>
<button type="button" data-value="<?= $value ?>" aria-pressed="false">৳<?= number_format($value) ?></button>
<?php endforeach ?>
</div>
<input id="amount" name="amount" type="number" inputmode="numeric" min="1" required placeholder="<?= $t('Enter amount','পরিমাণ লিখুন') ?>">
<button type="submit"><?= $t('Continue to checkout','পরবর্তী ধাপে যান') ?> →</button>
<p><?= $t('On the next page you can dedicate your gift, give anonymously and choose how to pay.','পরের ধাপে অন্যের নামে বা বেনামে অনুদান দিতে এবং পেমেন্ট পদ্ধতি বেছে নিতে পারবেন।') ?></p>
</form>
</section>
<?php else: ?>
<p><?= $t('No campaigns available right now.','এই মুহূর্তে কোনো প্রকল্প পাওয়া যাচ্ছে না।') ?> <a href="/campaigns.php"><?= $t('Browse campaigns','প্রকল্প দেখুন') ?></a></p>
<?php endif ?>
<h2 id="all"><?= $t('Explore all funds','সকল তহবিল') ?></h2>
<div class="funds">
<?php foreach ($projects + $funds as $id=>$_): $fund = $funds[$id]; ?>
<article>
<img loading="lazy" src="<?= $esc(tmthDonationCover($fund['name'])) ?>" alt="">
<div><h3><?= $esc($fund['name']) ?></h3>
<p><?= $esc($fund['description']) ?></p>
<?php if (isset($projects[$id])): ?>
<a href="<?= $esc($link($id,$t('en','bn'))) ?>#give"><?= $t('Select fund','বেছে নিন') ?> →</a>
<?php else: ?><span><?= $t('No active campaign','সক্রিয় প্রকল্প নেই') ?></span><?php endif ?>
</div></article>
<?php endforeach ?>
</div>
</main>
<?php include 'includes/newsletter_form.php'; ?>
<?php include 'includes/chat_widget.php'; ?>
<script>
const fundSelect = document.querySelector('#fund');
if (fundSelect) {
    fundSelect.addEventListener('change', () => location.assign(fundSelect.value));
    window.addEventListener('pageshow', () => {
        fundSelect.selectedIndex = [...fundSelect.options].findIndex(option => option.defaultSelected);
    });
    const amountInput = document.querySelector('#amount');
    const presets = document.querySelector('.presets');
    presets.hidden = false;
    function highlightAmount() {
        for (const button of presets.children) {
            button.setAttribute('aria-pressed', button.dataset.value === amountInput.value);
        }
    }
    presets.addEventListener('click', event => {
        if (!event.target.dataset.value) return;
        amountInput.value = event.target.dataset.value;
        highlightAmount();
    });
    amountInput.addEventListener('input', highlightAmount);
    window.addEventListener('pageshow', highlightAmount);
}
</script>
</body>
</html>

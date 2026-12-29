<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/accountability.php';
hubHeaders();
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
$pages = [
    'reports'=>['Transparency centre','Read public reports, registration information and governance updates approved for release.'],
    'impact'=>['Impact dashboard','Explore the work recorded by TMTH. Figures refresh each time you open this page.'],
    'policies'=>['Policies','Read the policies TMTH has approved for public use.'],
    'partners'=>['Partner with us','Propose a local project, research collaboration or international partnership in Bangladesh.'],
    'concerns'=>['Report a concern','Report a complaint, safeguarding issue, fraud or misconduct. You can leave your contact details blank.']
];
$view = filter_input(INPUT_GET,'view') ?: 'reports';
if (!isset($pages[$view])) { http_response_code(404); exit('Page unavailable.'); }
$token = hubToken('public-'.$view);
$error = '';
$receipt = $_SESSION['hub_receipt'][$view] ?? '';
unset($_SESSION['hub_receipt'][$view]);
$available = true;
try {
    if (isset(HUB_CHANNELS[$view])) {
        $available = $view === 'partners' || hubReviewer($pdo);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (time() - ($_SESSION['hub_last'][$view] ?? 0) < 60) {
                throw new InvalidArgumentException('Please wait one minute before submitting another message.');
            }
            $_SESSION['hub_receipt'][$view] = hubReceive($pdo,$view,$_POST);
            $_SESSION['hub_last'][$view] = time();
            unset($_SESSION['hub_token']['public-'.$view]);
            redirect('accountability.php?view='.$view);
        }
    } elseif ($view === 'impact') {
        $stats = accountingImpact($pdo);
    } else {
        $condition = $view === 'policies' ? "topic='policy'" : "topic<>'policy'";
        $docs = hubQuery($pdo,"SELECT topic,title,body,version_label,published_at FROM tmth_publications
            WHERE state='published' AND $condition ORDER BY published_at DESC,id DESC")->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (InvalidArgumentException $e) {
    $error = $e->getMessage();
} catch (PDOException $e) {
    http_response_code(503);
    $available = false;
    $error = 'This service is temporarily unavailable. Please try again later.';
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $pages[$view][0] ?> · TMTH</title><link rel="stylesheet" href="assets/css/accountability.css"></head>
<body><main>
<div class="brand"><a href="index.php"><img src="assets/images/tmth-mark.png" width="44" height="44" alt="">TrueManTrueHelp</a><a href="index.php">Back to home</a></div>
<header><small>Accountability · Bangladesh</small><h1><?= $pages[$view][0] ?></h1><p><?= $pages[$view][1] ?></p></header>
<nav aria-label="Accountability"><?php foreach ($pages as $key => [$label]): ?>
<a href="?view=<?= $key ?>" <?= $key === $view ? 'aria-current="page"' : '' ?>><?= $label ?></a>
<?php endforeach; ?></nav>
<?php if ($error): ?><div role="alert" class="notice"><?= programEscape($error) ?></div><?php endif; ?>
<?php if ($receipt): ?>
<section role="status"><h2>Submission received</h2>Keep this reference for your records <strong><?= programEscape($receipt) ?></strong>.
Your message is private. Follow-up is possible only if you provided contact details.</section>
<?php elseif (!$available): ?>
<?php if (!$error): ?><section>Online reporting is paused until a designated reviewer is available. If someone is in immediate danger, contact local emergency services.</section><?php endif; ?>
<?php elseif ($view === 'impact'): ?>
<div class="grid">
<?php foreach (['received'=>'Net donations (BDT)','donors'=>'Donor accounts','projects'=>'Completed campaigns','activities'=>'Completed activities'] as $key=>$label): ?>
<div class="metric"><?= $label ?><b><?= number_format((float) $stats[$key], $key === 'received' ? 2 : 0) ?></b></div>
<?php endforeach; ?></div>
<section><h2>What these figures mean</h2>
<p>Donations include posted contributions after reversals. Donors count distinct linked accounts. Activities count recorded events and services, which may reach the same people more than once.</p>
<p>These totals describe activity. They do not measure individual outcomes or unique beneficiaries.</p>
<small>All records · Updated <?= accountingToday() ?> (Bangladesh)</small></section>
<?php elseif (isset($docs)): ?>
<?php if (!$docs): ?><section>No publications in this section yet.</section><?php endif; ?>
<?php foreach ($docs as $doc): ?><article><span class="tag"><?= programEscape(HUB_TOPICS[$doc['topic']]) ?></span>
<h2><?= programEscape($doc['title']) ?></h2><small><?= programEscape($doc['version_label']) ?> · Published <?= programEscape(substr($doc['published_at'],0,10)) ?></small>
<p class="copy"><?= programEscape($doc['body']) ?></p></article><?php endforeach; ?>
<?php if ($docs): ?><button type="button" id="print">Print or save PDF</button><script src="assets/js/accountability-print.js"></script><?php endif; ?>
<?php else: $partner = $view === 'partners'; $values = array_filter($_POST,'is_string'); ?>
<section>
<?php if (!$partner): ?>
<div class="notice warn">This inbox is not monitored continuously. If someone is in immediate danger, contact local emergency services.</div>
<p>Only designated reviewers can open concerns in TMTH. The form stores no account ID. Server logs may still identify your device. Avoid names of children, identity numbers and medical details.</p>
<?php else: ?><p>TMTH administrators will review your proposal. Please exclude individual beneficiary information and financial credentials.</p><?php endif; ?>
<form method="post" autocomplete="off">
<input type="hidden" name="token" value="<?= $token ?>">
<label>Topic<select name="topic" required><option value="">Choose a topic</option>
<?php foreach (HUB_CHANNELS[$view] as $topic): ?><option <?= ($values['topic'] ?? '') === $topic ? 'selected' : '' ?>><?= $topic ?></option><?php endforeach; ?>
</select></label>
<?php if ($partner): ?><label>Organization and country<input name="organization" value="<?= programEscape($values['organization'] ?? '') ?>" required maxlength="160"></label><?php endif; ?>
<label><?= $partner ? 'Work email' : 'Safe contact email (optional)' ?><input type="email" name="contact" maxlength="254" <?= $partner ? 'required' : '' ?> value="<?= programEscape($values['contact'] ?? '') ?>"></label>
<label><?= $partner ? 'Proposed work, location, timeline and support needed' : 'What happened, when and where? Include any immediate safety concerns.' ?>
<textarea name="message" required rows="6" maxlength="4000"><?= programEscape($values['message'] ?? '') ?></textarea></label>
<label><input type="checkbox" name="agree" value="yes" required> I understand TMTH will store this information for review and may contact me at the address provided.</label>
<button><?= $partner ? 'Submit proposal' : 'Send private report' ?></button>
</form></section>
<?php endif; ?></main></body></html>

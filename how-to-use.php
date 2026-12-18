<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/program_access.php';
require_once __DIR__ . '/includes/program_notifications.php';
require_once __DIR__ . '/includes/services_guide.php';
header('Cache-Control: private, no-store');
$guides = json_decode(file_get_contents(__DIR__ . '/assets/guides/gp.json'), true, 32, JSON_THROW_ON_ERROR);
$guideKey = (string)filter_input(INPUT_GET, 'guide');
if (!isset($guides[$guideKey])) $guideKey = 'patient';
$manual = $guides[$guideKey];
$langIndex = filter_input(INPUT_GET, 'lang') === 'bn' ? 1 : 0;
$locale = $langIndex ? 'bn' : 'en';
$guideUrl = 'how-to-use.php?guide=' . $guideKey . '&lang=' . $locale;
$attachment = __DIR__ . '/assets/guides/' . $guideKey . '.pdf';
$_SESSION['tmth_help_csrf'] ??= bin2hex(random_bytes(32));
$guideMessage = '';
$guideSent = ($_SESSION['tmth_help_sent'] ?? null) === $guideKey;
unset($_SESSION['tmth_help_sent']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $guideSent = false;
    $address = trim((string)filter_input(INPUT_POST, 'email'));
    if (!hash_equals($_SESSION['tmth_help_csrf'], (string)filter_input(INPUT_POST,'token'))) {
        http_response_code(403);
        $guideMessage = 'Refresh this page and try again. পেজটি আবার খুলুন।';
    } elseif (strlen($address) > 254 || !filter_var($address, FILTER_VALIDATE_EMAIL) ||
        filter_input(INPUT_POST,'own') !== 'yes' || filter_input(INPUT_POST,'guide') !== $guideKey) {
        http_response_code(422);
        $guideMessage = 'Check your address and confirm your request. নিজের ইমেইল ঠিকানা নিশ্চিত করুন।';
    } else {
        try {
            $mailSettings = tmthMailConfig();
            if (empty($mailSettings['smtp_password']) || !is_readable($attachment) || tmthMailerAutoloadPath() === null) {
                throw new RuntimeException();
            }
            // Use the existing daily quota, with a separate recipient hash for each guide.
            if (!claimServicesGuideRequest($address, hash_hmac('sha256', 'help-' . $guideKey, $mailSettings['smtp_password']))) {
                http_response_code(429);
                $guideMessage = 'Email limit reached. Download the PDF above. ইমেইলের সীমা শেষ। উপরে PDF ডাউনলোড করুন।';
            } else {
                $subject = 'TMTH GP care | ' . $manual['title'][0];
                $body = "Your requested guide is attached in English and Bangla.\nবাংলা ও ইংরেজি নির্দেশিকা সংযুক্ত আছে।\n\nhttps://tmth.online/" . $guideUrl;
                if (!sendTmthEmail($mailSettings, $address, $subject, $body, $attachment)) throw new RuntimeException();
                $_SESSION['tmth_help_sent'] = $guideKey;
                header('Location: ' . $guideUrl . '#email-guide', true, 303);
                exit;
            }
        } catch (Throwable $failure) {
            http_response_code(503);
            $guideMessage = 'Email unavailable. Download the PDF above. ইমেইল পাঠানো যাচ্ছে না। PDF ডাউনলোড করুন।';
        }
    }
}
$page_title = 'How to use TMTH';
include __DIR__ . '/includes/header.php';
?>
<style>
.tmth-help{width:min(940px,92%);margin:38px auto 64px;color:#153b46;line-height:1.65}
.tmth-help h1,.tmth-help h2,.tmth-help h3{color:#123e49;line-height:1.35}
.tmth-help nav,.tmth-help .help-actions{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin:20px 0}
.tmth-help nav a,.tmth-help .help-actions a,.tmth-help button{display:inline-block;padding:10px 16px;border:1px solid #87b4ac;border-radius:9px;font-weight:600;color:#075848;background:#fff;text-decoration:none}
.tmth-help a[aria-current=page],.tmth-help button,.tmth-help .help-actions a:first-child{color:white;background:#006455}
.tmth-help a:focus-visible,.tmth-help button:focus-visible{outline:3px solid #d89423;outline-offset:3px}
.tmth-help ol{padding-left:1.7rem}
.tmth-help li{padding:14px 0 14px 10px;border-top:1px solid #d8e6e4}
.tmth-help li::marker{font-weight:bold;color:#007363}
.tmth-help h3{font-size:1.18rem;margin:0 0 4px}
.tmth-help aside,.tmth-help section{padding:clamp(16px,3vw,28px);background:#edf7f4;border-radius:14px;margin:20px 0}
.tmth-help input[type=email]{width:100%;max-width:32rem;display:block;border:1px solid #62988e;padding:10px;border-radius:8px;margin:6px 0 14px}
.tmth-help button{display:block;margin-top:16px}
</style>
<main class="tmth-help">
<h1>How to use TMTH</h1>
<p>GP care guides · <span lang="bn">স্বাস্থ্যসেবা ব্যবহারের নির্দেশিকা</span></p>
<nav aria-label="Choose a guide">
<?php foreach ($guides as $key=>$item): ?>
<a href="?guide=<?= $key ?>&amp;lang=<?= $locale ?>" <?= $key===$guideKey ? 'aria-current="page"' : '' ?>><?= programEscape($item['title'][0]) ?> · <span lang="bn"><?= programEscape($item['title'][1]) ?></span></a>
<?php endforeach; ?>
</nav>
<nav aria-label="Reading language">
<a href="?guide=<?= $guideKey ?>&amp;lang=en" <?= !$langIndex ? 'aria-current="page"' : '' ?>>English</a>
<a href="?guide=<?= $guideKey ?>&amp;lang=bn" lang="bn" <?= $langIndex ? 'aria-current="page"' : '' ?>>বাংলা</a>
</nav>
<article lang="<?= $locale ?>">
<h2><?= programEscape($manual['title'][$langIndex]) ?></h2>
<div class="help-actions">
<a href="assets/guides/<?= $guideKey ?>.pdf" download="TMTH-<?= $guideKey ?>.pdf"><?= $langIndex ? 'PDF ডাউনলোড করুন' : 'Download PDF' ?></a>
<a href="#email-guide"><?= $langIndex ? 'ইমেইলে নিন' : 'Email me the PDF' ?></a>
<a href="<?= programEscape($manual['link']) ?>"><?= $langIndex ? 'সেবা খুলুন' : 'Open ' . ['patient'=>'appointment form','doctor'=>'doctor dashboard','admin'=>'admin dashboard'][$guideKey] ?></a>
</div>
<ol><?php foreach ($manual['steps'] as $step): ?>
<li><h3><?= programEscape($step[$langIndex]) ?></h3><?= programEscape($step[$langIndex+2]) ?></li>
<?php endforeach; ?></ol>
<aside><?= programEscape($manual['tip'][$langIndex]) ?></aside>
</article>
<section id="email-guide">
<h2><?= programEscape($manual['title'][0]) ?> · PDF</h2>
<p>Both languages are included. <span lang="bn">একই PDF-এ বাংলা ও ইংরেজি আছে।</span></p>
<?php if ($guideSent): ?><p role="status">The mail server accepted your guide. Check your inbox or spam folder. ইনবক্স বা স্প্যাম ফোল্ডার দেখুন।</p>
<?php elseif ($guideMessage): ?><p role="alert"><?= programEscape($guideMessage) ?></p><?php endif; ?>
<form action="<?= programEscape($guideUrl) ?>#email-guide" method="post">
<input type="hidden" name="token" value="<?= programEscape($_SESSION['tmth_help_csrf']) ?>">
<input type="hidden" name="guide" value="<?= $guideKey ?>">
<label for="guide-address">Your email address · আপনার ইমেইল</label>
<input type="email" name="email" id="guide-address" maxlength="254" autocomplete="email" required>
<label><input type="checkbox" name="own" value="yes" required> Send this guide to my own inbox. আমার ইমেইলে এই নির্দেশিকা পাঠান।</label>
<button type="submit">Email me the PDF · ইমেইলে নিন</button>
</form>
</section>
<a href="services_guide.php">GP and skills training services overview</a>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>

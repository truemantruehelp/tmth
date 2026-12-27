<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/newsletter.php';
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex');
$labels = ['confirm'=>'সদস্যতা নিশ্চিত করুন', 'stop'=>'সদস্যতা বাতিল করুন'];
$action = isset($_GET['confirm']) ? 'confirm' : 'stop';
$key = $_GET[$action] ?? '';
$prompt = is_string($key) && preg_match('/^[a-f0-9]{64}$/D', $key);
$message = 'লিংকটি সঠিক নয় অথবা এর মেয়াদ শেষ হয়েছে।';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $prompt = false;
    $action = $_POST['action'] ?? '';
    $email = strtolower(trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : ''));
    try {
        newsletterReady($pdo);
        if ($action === 'join') {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email)>254) {
                $message = 'সঠিক ইমেইল ঠিকানা লিখুন।';
            } else {
                $message = 'নতুন সদস্যতার জন্য ইনবক্স বা স্প্যাম ফোল্ডার দেখুন। ২৪ ঘণ্টার মধ্যে ইমেইলের লিংকে গিয়ে নিশ্চিত করুন।';
                if (time() >= ($_SESSION['news_next'] ?? 0)) {
                    $_SESSION['news_next'] = time()+60;
                    if (!newsletterJoin($pdo, $email)) throw new RuntimeException();
                } else $message = 'আবার চেষ্টা করার আগে এক মিনিট অপেক্ষা করুন।';
            }
        } elseif (is_string($action) && is_string($_POST['key'] ?? null)
            && newsletterChange($pdo, $action, $_POST['key'])) {
            $message = $action === 'confirm' ? 'ধন্যবাদ! আপনার সদস্যতা নিশ্চিত হয়েছে।' : 'আপনার সদস্যতা বাতিল হয়েছে।';
        }
    } catch (Throwable $e) {
        error_log('Newsletter request failed');
        http_response_code(503);
        $message = 'এখন অনুরোধটি সম্পন্ন করা যাচ্ছে না। পরে আবার চেষ্টা করুন।';
    }
}
?>
<!doctype html><html lang="bn"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>TMTH | নিউজলেটার</title>
<style>body{background:#f5f6ef;color:#123f35;font:18px/1.65 system-ui;margin:12vh auto;padding:20px;max-width:480px}button{font:inherit;color:white;background:#14634c;padding:12px 22px;border:0;border-radius:10px;cursor:pointer}a{color:inherit;display:block;margin-top:30px}</style>
<main><strong>TRUE MAN TRUE HELP</strong><h1>নিউজলেটার</h1>
<?php if ($prompt): ?>
<form method="post" action="/newsletter.php">
<input type="hidden" name="key" value="<?= $key ?>">
<button name="action" value="<?= $action ?>"><?= $labels[$action] ?></button></form>
<?php else: ?><p><?= $message ?></p><?php endif ?>
<a href="/">← হোমপেজে ফিরুন</a></main></html>

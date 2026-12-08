<?php
require_once 'includes/config.php';
require_once 'includes/tmth_assistant.php';
require_once 'includes/tmth_chat_email.php';
require_once 'includes/mobile_donation.php';
require_once 'includes/tmth_research_answers.php';
require_once 'includes/tmth_manual_knowledge.php';
require_once 'includes/accounting.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: same-origin');
$_SESSION['tmth_chat_token'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['tmth_chat_token'];
try {
    $canEnterAccounts = accountingAccess($pdo) !== null;
} catch (PDOException $exception) {
    $canEnterAccounts = false;
}

function tmthChatDonorReport(PDO $pdo, ?int $verifiedAccount = null): array
{
    $account = $verifiedAccount;
    if ($account === null && !empty($_SESSION['password_authenticated']) && !isGuestUser()) {
        $account = tmthDonorAccount($pdo);
    }
    if ($account === null) {
        $_SESSION['tmth_donor_chat_prompt_until'] = time() + 600;
        $_SESSION['tmth_donor_chat_step'] = isset($_SESSION['tmth_donor_code']) ? 'code' : 'id';
        return [
            'text' => $_SESSION['tmth_donor_chat_step'] === 'code'
                ? 'Enter the six-digit code from your email.'
                : 'Enter your donor user ID, for example 22. TMTH will send a code to the email registered on your account.',
            'links' => [['label' => 'Sign in securely', 'url' => 'login.php?next=tmth-chat']],
        ];
    }

    $user = $pdo->prepare('SELECT name FROM users WHERE id = ?');
    $user->execute([$account]);
    $name = (string) $user->fetchColumn();
    $lines = ['Your TMTH account: ' . $name . ' (#' . $account . ')'];
    $links = [['label' => 'View all donations and project reports', 'url' => 'donation_history.php']];

    $projects = $pdo->prepare(
        "SELECT c.id, c.title, SUM(d.amount) AS donated
         FROM tmth_ledger d JOIN campaigns c ON c.id = d.campaign_id
         WHERE d.donor_id = ? AND d.kind = 'donation'
           AND d.posted_at IS NOT NULL AND d.reversal_at IS NULL
         GROUP BY c.id, c.title
         ORDER BY MAX(d.posted_at) DESC, c.id DESC LIMIT 6"
    );
    $projects->execute([$account]);
    $rows = $projects->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) {
        $lines[] = 'No verified project donations are linked to this account yet.';
        return ['text' => implode("\n", $lines), 'links' => $links];
    }

    $totals = $pdo->prepare(
        "SELECT SUM(CASE WHEN kind IN ('donation', 'income') THEN amount ELSE 0 END) AS income,
                SUM(CASE WHEN kind = 'expense' THEN amount ELSE 0 END) AS spent
         FROM tmth_ledger WHERE campaign_id = ? AND posted_at IS NOT NULL AND reversal_at IS NULL"
    );

    foreach (array_slice($rows, 0, 5) as $project) {
        $id = (int) $project['id'];
        $totals->execute([$id]);
        $total = $totals->fetch(PDO::FETCH_ASSOC);
        $donated = (float) $project['donated'];
        $income = (float) $total['income'];
        $spent = (float) $total['spent'];
        $share = $income > 0 ? min($donated, $spent * $donated / $income) : 0;
        $lines[] = "\n" . $project['title'] . ' · Your donation: ৳' . number_format($donated, 2)
            . ' · Project spent: ৳' . number_format($spent, 2)
            . ' · Estimated share spent: ৳' . number_format($share, 2);
        $links[] = ['label' => 'Spending and recipients for ' . $project['title'], 'url' => 'donor_project_report.php?campaign=' . $id];
    }
    if (count($rows) > 5) {
        $lines[] = 'See your donation history for more projects.';
    }
    $lines[] = "\nProject funds are pooled, so your share of spending is an estimate. Open each project report to see published recipients and any phone numbers they agreed to share.";
    return ['text' => implode("\n", $lines), 'links' => $links];
}

function tmthChatSendDonorCode(PDO $pdo, string $identifier, bool $byId): string
{
    $message = 'If the account is eligible, TMTH will email a verification code to the registered address. Enter just the six-digit code here within 10 minutes.';
    if (($_SESSION['tmth_donor_code_next_request'] ?? 0) > time()) {
        return $message;
    }
    $_SESSION['tmth_donor_code_next_request'] = time() + 60;
    $_SESSION['tmth_donor_chat_prompt_until'] = time() + 600;
    $_SESSION['tmth_donor_chat_step'] = 'code';
    unset($_SESSION['tmth_donor_code']);

    $identifierColumn = $byId ? 'id' : 'email';
    $user = $pdo->prepare(
        "SELECT id, email FROM users WHERE $identifierColumn = ? AND status = 'active' AND role = 'user'
         AND COALESCE(is_guest, 0) = 0 LIMIT 1"
    );
    $user->execute([$identifier]);
    $account = $user->fetch(PDO::FETCH_ASSOC);
    if (!$account || !filter_var($account['email'], FILTER_VALIDATE_EMAIL)) {
        return $message;
    }

    $key = hash('sha256', strtolower($account['email']), true);
    $limit = $pdo->prepare(
        'INSERT IGNORE INTO tmth_chat_email_code_limits (address_key, next_send_at) VALUES (?, UTC_TIMESTAMP())'
    );
    $limit->execute([$key]);
    $limit = $pdo->prepare(
        'UPDATE tmth_chat_email_code_limits SET next_send_at = UTC_TIMESTAMP() + INTERVAL 2 MINUTE
         WHERE address_key = ? AND next_send_at <= UTC_TIMESTAMP()'
    );
    $limit->execute([$key]);
    if ($limit->rowCount() !== 1) {
        return $message;
    }

    $code = (string) random_int(100000, 999999);
    $headers = "From: TMTH <noreply@tmth.online>\r\nContent-Type: text/plain; charset=UTF-8\r\n";
    if (sendEmail($account['email'], 'TMTH donor chat verification', "Your TMTH donor chat code is " . $code
        . ". It expires in 10 minutes. Enter it only in the TMTH chat that requested it.", $headers)) {
        $_SESSION['tmth_donor_code'] = [
            'id' => (int) $account['id'],
            'email' => $account['email'],
            'hash' => password_hash($code, PASSWORD_DEFAULT),
            'expires' => time() + 600,
            'attempts' => 0,
        ];
    }
    return $message;
}

function tmthChatVerifyDonorCode(PDO $pdo, string $code): array
{
    $failure = ['text' => 'The code could not be verified. Check the six digits. To request a fresh code, type Donor followed by your user ID, for example Donor 22.', 'links' => []];
    $challenge = $_SESSION['tmth_donor_code'] ?? null;
    if (!$challenge || $challenge['expires'] <= time()) {
        unset($_SESSION['tmth_donor_code']);
        return $failure;
    }
    if (!password_verify($code, $challenge['hash'])) {
        if (++$_SESSION['tmth_donor_code']['attempts'] >= 5) {
            unset($_SESSION['tmth_donor_code']);
        }
        return $failure;
    }

    unset($_SESSION['tmth_donor_code'], $_SESSION['tmth_donor_chat_prompt_until'], $_SESSION['tmth_donor_chat_step']);
    $user = $pdo->prepare(
        "SELECT id FROM users WHERE id = ? AND email = ? AND status = 'active' AND role = 'user'
         AND COALESCE(is_guest, 0) = 0"
    );
    $user->execute([$challenge['id'], $challenge['email']]);
    return $user->fetchColumn() ? tmthChatDonorReport($pdo, $challenge['id']) : $failure;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $answer = ['text' => '', 'links' => []];
    $question = trim((string) filter_input(INPUT_POST, 'question'));
    $donorPromptActive = ($_SESSION['tmth_donor_chat_prompt_until'] ?? 0) > time();
    $donorEmail = preg_replace('/\AVerify donor\s+/i', '', $question);
    $donorCode = preg_replace('/\AVerify\s+/i', '', $question);
    $donorId = preg_replace('/\A(?:Verify\s+)?Donor\s+/i', '', $question);
    $waitingForId = $donorPromptActive && ($_SESSION['tmth_donor_chat_step'] ?? '') === 'id';
    $validDonorId = ($waitingForId || $donorId !== $question)
        && preg_match('/\A[1-9][0-9]{0,9}\z/', $donorId);
    $validDonorEmail = ($donorPromptActive || $donorEmail !== $question)
        && filter_var($donorEmail, FILTER_VALIDATE_EMAIL);
    if (!hash_equals($token, (string) filter_input(INPUT_POST, 'token'))) {
        http_response_code(403);
        $answer['text'] = 'Refresh this page and try again.';
    } elseif (strlen($question) > 1200 || $question === '' || !preg_match('//u', $question)) {
        http_response_code(422);
        $answer['text'] = 'Enter a short question.';
    } elseif ($validDonorId || $validDonorEmail) {
        try {
            $answer['text'] = tmthChatSendDonorCode($pdo, $validDonorId ? $donorId : $donorEmail, (bool) $validDonorId);
        } catch (PDOException $exception) {
            error_log('TMTH donor chat email verification unavailable');
            $answer['text'] = 'Email verification is temporarily unavailable. Please try again later.';
        }
    } elseif ((($donorPromptActive && !$waitingForId) || isset($_SESSION['tmth_donor_code']) || $donorCode !== $question)
        && preg_match('/\A[0-9]{6}\z/', $donorCode)) {
        try {
            $answer = tmthChatVerifyDonorCode($pdo, $donorCode);
        } catch (PDOException $exception) {
            error_log('TMTH donor chat verified report unavailable');
            $answer['text'] = 'Your project report is temporarily unavailable. Please try again later.';
        }
    } elseif (preg_match('/password|passcode|\botp\b|পাসওয়ার্ড|ওটিপি/iu', $question)) {
        $answer['text'] = 'Use TMTH sign-in for account access. Keep passwords and verification codes out of chat.';
        $answer['links'][] = ['label' => 'Sign in securely', 'url' => 'login.php?next=tmth-chat'];
    } elseif (preg_match('/\b(?:financial\s+(?:help|assistance|aid)|emergency\s+(?:help|assistance)|general\s+assistance|help\s+application)\b|\b(?:apply|application|applying|request|submit)\b.{0,50}\b(?:financial|money|help|assistance|aid|support)\b|\b(?:financial|money|help|assistance|aid|support)\b.{0,50}\b(?:apply|application|applying|form)\b|আর্থিক\s*(?:সহায়তা|সহায়তা|সাহায্য)|জরুরি\s*(?:সহায়তা|সহায়তা|সাহায্য)|সাধারণ\s*(?:সহায়তা|সহায়তা)|(?:সহায়তা|সহায়তা|সাহায্য)\s*(?:আবেদন|ফরম)|সাহায্য\s*চাই|\barthik\s+(?:sahajjo|shahajjo|sahayota)\b|\b(?:sahajjo|shahajjo)\s+(?:chai|apply|application)/iu', $question)) {
        $bangla = (bool) preg_match('/[\x{0980}-\x{09FF}]/u', $question);
        $answer['text'] = $bangla
            ? 'TMTH-এর আর্থিক সহায়তার জন্য অনলাইন আবেদন ফর্ম ব্যবহার করুন। ফর্মে চাওয়া তথ্য ও কাগজপত্র শুধু ওই ফর্মে দিন—চ্যাটে এনআইডি, ব্যাংক তথ্য বা ব্যক্তিগত কাগজ পাঠাবেন না। TMTH আবেদন পর্যালোচনা করে যোগাযোগ করবে; আবেদন জমা দিলেই সহায়তা নিশ্চিত হয় না।'
            : 'Use TMTH’s Apply for Financial Help form to submit a request. Describe your needs truthfully and attach only documents requested by the form. Do not send your NID, bank details, or private documents in this chat. TMTH reviews each request and contacts applicants; applying does not guarantee approval.';
        $answer['links'][] = [
            'label' => $bangla ? 'আর্থিক সহায়তার আবেদন করুন' : 'Apply for Financial Help',
            'url' => 'application.php',
        ];
    } elseif (preg_match('/\\A(?:accounting|quick (?:daily )?entry|add accounting entry|হিসাব|হিসাব লিখুন|হিসাব এন্ট্রি)[.!?]?\\z/iu', $question)) {
        $answer['text'] = $canEnterAccounts
            ? 'Open Quick accounting entry to review and save transaction drafts.'
            : 'Quick accounting entry is available to TMTH accountants and administrators after sign-in.';
        $answer['links'][] = $canEnterAccounts
            ? ['label' => 'Open Quick accounting entry', 'url' => 'tmth_chat.php?accounting=1#staff-accounting']
            : ['label' => 'Staff sign-in', 'url' => 'login.php?next=chat-accounting'];
    } elseif (preg_match('/\bmy (?:donor (?:account|name|username)|account name|username|project spending)\b|\bwhere\b.{0,80}\b(?:my (?:money|donations?)|i donated)\b|\bmy (?:money|donations?)\b.{0,80}\b(?:spent|used|recipients?|receivers?|beneficiaries|projects?)\b|\b(?:projects?|spending|recipients?|receivers?|beneficiaries|spent)\b.{0,100}\b(?:my (?:money|donations?)|i (?:donated|contributed))\b|আমার.{0,60}(?:দাতার নাম|অ্যাকাউন্টের নাম|(?:অনুদান|দান).{0,35}(?:খরচ|ব্যয়|ব্যয়|প্রকল্প|প্রাপক))/iu', $question)) {
        try {
            $answer = tmthChatDonorReport($pdo);
        } catch (PDOException $exception) {
            error_log('TMTH chat donor project report lookup failed');
            http_response_code(503);
            $answer['text'] = 'Your project report is temporarily unavailable. Try opening your donation history.';
            $answer['links'][] = ['label' => 'Open your donation history', 'url' => 'donation_history.php'];
        }
    } elseif ($guideAnswer = tmthChatGuideAnswer($question)) {
        $answer = $guideAnswer;
    } else {
        try {
            $history = preg_match('/(?:\bmy\b.*\b(?:donations?|payments?|giving|transactions?|receipts?)\b|donat(?:ion|e) history|payment history|my history|আমার.*(?:দান|অনুদান)|অনুদানের ইতিহাস)/iu', $question);
            if ($history) {
                $account = tmthDonorAccount($pdo);
                if ($account === null) {
                    $answer['text'] = 'Sign in with your TMTH account to see your own donation records.';
                    $answer['links'][] = ['label' => 'Sign in securely', 'url' => 'login.php?next=tmth-chat'];
                } else {
                    $records = tmthDonorRecords($pdo, $account, 5);
                    $lines = [];
                    foreach ($records as $record) {
                        $lines[] = substr($record['created_at'], 0, 10) . ' · BDT ' . number_format((float) $record['amount'], 2)
                            . ' · ' . ($record['title'] ?: 'General donation') . ' · ' . ucfirst($record['status'] ?: 'Unknown');
                    }
                    $answer['text'] = $lines ? "Your latest donation records\n" . implode("\n", $lines) : 'No donations are linked to your signed-in account.';
                    $answer['links'][] = ['label' => 'Open your donation history', 'url' => 'donation_history.php'];
                }
            } elseif ($donationHandoff = tmthChatDonationHandoff($question)) {
                $answer = $donationHandoff;
            } elseif (preg_match('/\b(?:current|ongoing|running|active|latest)\b.{0,45}\bprojects?\b|\bprojects?\b.{0,45}\b(?:current|ongoing|running|active|now|currently)\b|বর্তমান.{0,30}প্রকল্প|চলমান.{0,30}(?:প্রকল্প|কার্যক্রম)|এখন.{0,30}(?:প্রকল্প|কার্যক্রম)|কী কী প্রকল্প|কি কি প্রকল্প/iu', $question)) {
                $bangla = (bool) preg_match('/[\x{0980}-\x{09FF}]/u', $question);
                $projects = $bangla ? [
                    'সারা বছর খাদ্য সহায়তা — অতিদরিদ্র পরিবার, বিধবা নারী ও এতিম শিশুদের জন্য।',
                    'সারা বছর চিকিৎসা সহায়তা — প্রয়োজনীয় ওষুধ ও চিকিৎসকের ফি দিতে সহায়তা।',
                    'জীবিকা উন্নয়ন — ছাগল পালন, ভ্যান, সেলাই মেশিন ও ছোট ব্যবসা শুরুর সহায়তা।',
                    'দক্ষতা উন্নয়ন প্রশিক্ষণ — প্রশিক্ষণ পরিচালনা ও রক্ষণাবেক্ষণ, প্রশিক্ষকের সম্মানী এবং শিক্ষার্থীদের প্রশিক্ষণ ফিতে সহায়তা।',
                    'মাদ্রাসার শিশুদের জন্য খাদ্য সহায়তা।',
                    'শীতবস্ত্র বিতরণ এবং আকস্মিক সংকটে জরুরি সহায়তা।',
                    'অসহায় পরিবারের ছোট ঘর নির্মাণে এবং ঋণের চাপে থাকা মানুষের জন্য সহায়তা।',
                    'সদকার পশু জবাই, যাকাত ও ফিতরা প্রকল্প।',
                ] : [
                    'Year-round food assistance for families in extreme poverty, widows and orphaned children.',
                    'Year-round medical assistance with medicines and doctor’s fees.',
                    'Livelihood support through goat rearing, vans, sewing machines and help starting small businesses.',
                    'Skills development training, including running costs, trainer fees and support with student training fees.',
                    'Food assistance for children in madrasas.',
                    'Winter clothing distribution and emergency aid when unexpected crises arise.',
                    'Help with the cost of building small homes for families in need, and support for people facing debt hardship.',
                    'Animal sacrifice for sadaqah, as well as zakat and fitra projects.',
                ];
                $answer['text'] = ($bangla ? "TMTH-এর চলমান ও মৌসুমি প্রকল্প\n\n" : "TMTH’s ongoing and seasonal projects\n\n")
                    . '• ' . implode("\n• ", $projects);
                $answer['links'][] = ['label' => $bangla ? 'ক্যাম্পেইন দেখুন' : 'Browse TMTH campaigns', 'url' => 'campaigns.php'];
            } elseif (preg_match('/\bfounder\b|\bwho\b.{0,40}\b(?:founded|started|established)\b|প্রতিষ্ঠাতা|কে.{0,25}প্রতিষ্ঠা/iu', $question)) {
                $answer['text'] = preg_match('/[\x{0980}-\x{09FF}]/u', $question)
                    ? 'True Man True Help (TMTH)-এর প্রতিষ্ঠাতা ইঞ্জি. আব্দুল আল মামুন।'
                    : 'True Man True Help (TMTH) was founded by Engr. Abdul Al Mamun.';
            } elseif (preg_match('/\b(?:features?|site overview|website details|what (?:can|does) (?:i|tmth|this website))\b|ওয়েবসাইটের সুবিধা|ওয়েবসাইটের সুবিধা|সব ফিচার|সব সেবা|কি কি সেবা|কী কী সেবা/iu', $question)) {
                $answer = tmthWebsiteOverview((bool) preg_match('/[\x{0980}-\x{09FF}]/u', $question));
            } elseif ($knowledgeAnswer = tmthManualKnowledgeAnswer($pdo, $question, (bool) preg_match('/[\x{0980}-\x{09FF}]/u', $question))) {
                $answer = $knowledgeAnswer;
            } elseif ($researchAnswer = tmthResearchAnswer($pdo, $question, (bool) preg_match('/[\x{0980}-\x{09FF}]/u', $question))) {
                $answer = $researchAnswer;
            } else {
                $topics = tmthTopicAnswers($pdo, $question);
                if (!$topics) {
                    $answer['text'] = 'Ask about TMTH programmes, donations, campaigns, or contact details.';
                    $answer['links'][] = ['label' => 'Contact TMTH', 'url' => 'index.php#footer-contact'];
                } else {
                    $bangla = (bool) preg_match('/[\x{0980}-\x{09FF}]/u', $question);
                    if ($topics[0]['bangla'] !== null) {
                        $topics = array_values(array_filter($topics, static fn(array $topic): bool =>
                            $topic['score'] === $topics[0]['score'] && $topic['bangla'] !== null));
                        $answer['text'] = implode("\n\n", array_column($topics, $bangla ? 'bangla' : 'summary'));
                    } else {
                        $model = tmthHostedAnswer($topics, $bangla);
                        $answer['text'] = $model ?? implode("\n\n", array_column($topics, 'summary'));
                    }
                    foreach ($topics as $topic) {
                        $answer['links'][] = ['label' => $topic['title'], 'url' => $topic['link']];
                    }
                }
            }
        } catch (PDOException $exception) {
            error_log('TMTH assistant lookup failed');
            http_response_code(503);
            $answer['text'] = 'That information is temporarily unavailable. Please try again later.';
        }
    }
    echo json_encode($answer, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$page_title = 'TMTH Assistant';
$embedded = filter_input(INPUT_GET, 'embed') === '1';
if ($embedded):
?>
<!doctype html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <base target="_top">
    <title>TMTH Assistant</title>
</head>
<body class="tmth-chat-embedded">
<?php
else:
    include 'includes/header.php';
endif;
?>
<style>
.tmth-chat-page {
    --chat-ink: #203954;
    --chat-green: #137454;
    --chat-line: #d8e6e4;
    color: var(--chat-ink);
    background: radial-gradient(ellipse at 80% 5%, #deefe8 0%, transparent 55%), #f1f6f8;
    padding: clamp(6.5rem, 9vw, 8.25rem) 1rem clamp(3rem, 7vw, 6rem);
}
.tmth-chat-shell {
    max-width: 62rem;
    margin-inline: auto;
    overflow: hidden;
    border: 1px solid var(--chat-line);
    border-radius: 1.5rem;
    background-color: #fff;
    box-shadow: 0 18px 54px #193f5420;
}
.tmth-chat-page .tmth-chat-heading {
    padding: clamp(1.6rem, 5vw, 3.4rem);
    background: linear-gradient(120deg, #203b58, #24594e);
    color: #fff;
}
.tmth-chat-page .tmth-chat-heading h1 {
    margin: 0 0 .7rem;
    color: #fff;
    font-size: clamp(2rem, 5vw, 3.5rem);
    line-height: 1.15;
    overflow-wrap: anywhere;
}
.tmth-chat-heading p { margin: 0; max-width: 61ch; color: #edf8f4; }
.tmth-chat-heading a { color: #fff; font-weight: 700; text-underline-offset: .2em; }
.tmth-chat-body { padding: clamp(1.1rem, 4vw, 2.65rem); }
.tmth-chat-prompts { display: flex; flex-wrap: wrap; gap: .55rem; margin-bottom: 1.5rem; }
.tmth-chat-prompts button {
    padding: .6rem .9rem;
    border: 1px solid #b6d9ca;
    border-radius: 999px;
    background: #edf8f3;
    color: #14543f;
    font-weight: 650;
    min-height: 44px;
}
.tmth-chat-prompts button:hover { background: #d9f0e5; }
.tmth-chat-page #tmth-messages:not(:empty) { display: grid; gap: .8rem; margin-bottom: 1.5rem; }
.tmth-chat-page #tmth-messages section { background: #f4f8fa; border-color: #dce8eb !important; }
.tmth-chat-page #tmth-messages section:nth-child(odd) { background: #eaf7f0; }
.tmth-chat-page #tmth-chat-form label { font-weight: 700; }
.tmth-chat-compose { display: flex; gap: .6rem; align-items: stretch; }
.tmth-chat-page .tmth-chat-compose input {
    min-width: 0;
    flex: 1 1 0;
    min-height: 48px;
    padding: .65rem .85rem;
    border: 1px solid #a8bbc3;
    border-radius: .7rem;
    font-size: 1rem;
}
.tmth-chat-compose button {
    min-height: 48px;
    padding: .65rem 1.15rem;
    border: 1px solid var(--chat-green);
    border-radius: .7rem;
    background: var(--chat-green);
    color: #fff;
    font-weight: 700;
}
.tmth-chat-compose button:hover { background: #0c5a42; }
.tmth-chat-compose button:disabled { opacity: .65; cursor: wait; }
.tmth-chat-page :is(a, button, input):focus-visible { outline: 3px solid #b56b10; outline-offset: 3px; }
@media (max-width: 420px) {
    .tmth-chat-page { padding-inline: .65rem; }
    .tmth-chat-prompts button { text-align: left; }
    .tmth-chat-compose { gap: .4rem; }
    .tmth-chat-compose button { padding-inline: .7rem; }
}
.tmth-chat-embedded { margin: 0; font: 1rem/1.55 system-ui, sans-serif; }
.tmth-chat-embedded *, .tmth-chat-embedded *::before { box-sizing: border-box; }
.tmth-chat-embedded .tmth-chat-page { padding: 0; background: #fff; }
.tmth-chat-embedded .tmth-chat-shell { border: 0; border-radius: 0; box-shadow: none; }
.tmth-chat-embedded .tmth-chat-heading { background: #eaf5f1; color: var(--chat-ink); padding: 1rem 1.1rem; }
.tmth-chat-embedded .tmth-chat-heading h1 { color: inherit; font-size: 1.15rem; }
.tmth-chat-embedded .tmth-chat-heading p { color: inherit; font-size: .95rem; }
.tmth-chat-embedded .tmth-chat-body { padding: 1rem; }
.tmth-chat-embedded .tmth-chat-prompts { margin-bottom: 1rem; }
.tmth-chat-embedded .tmth-chat-prompts a { display: inline-flex; align-items: center; min-height: 44px; padding: .5rem .85rem; border-radius: 999px; background: #137454; color: white; text-decoration: none; }
.tmth-chat-embedded .form-label { display: block; margin-bottom: .35rem; }
.tmth-chat-embedded #tmth-messages section { padding: .8rem; border-radius: .7rem; }
.tmth-chat-embedded #tmth-messages p { margin: .25rem 0 0; }
</style>
<main class="tmth-chat-page">
    <div class="tmth-chat-shell">
        <header class="tmth-chat-heading">
            <h1>TMTH Assistant</h1>
            <?php if ($embedded): ?>
                <p>আসসালামু আলাইকুম! আমি TMTH সহকারী। আপনি কি অনুদান দিতে চান, সহায়তা খুঁজছেন, নাকি আমাদের কাজ সম্পর্কে জানতে চান?</p>
            <?php else: ?>
            <p>Ask about TMTH programmes, campaigns, donations or your own donation history. For account questions, <a href="login.php?next=tmth-chat">sign in on the TMTH login page</a>.</p>
            <?php endif; ?>
        </header>
        <div class="tmth-chat-body">
            <?php if (isLoggedIn() && !empty($_SESSION['password_authenticated']) && isAdmin()): ?>
                <p class="tmth-chat-prompts"><a href="handover_post.php" target="_top" class="btn btn-outline-success">
                    <?= $embedded ? 'হস্তান্তরের ছবি তুলুন' : 'Take a handover photo' ?>
                </a></p>
            <?php endif; ?>
            <?php if ($canEnterAccounts): ?>
                <details id="staff-accounting" <?= filter_input(INPUT_GET, 'accounting') === '1' ? 'open' : '' ?>>
                    <summary><?= $embedded ? 'দৈনিক হিসাব লিখুন' : 'Quick accounting entry' ?></summary>
                    <iframe src="admin/accounting.php?chat=1" title="TMTH quick accounting entry"
                        loading="lazy" style="width:100%;height:34rem;border:0"></iframe>
                </details>
            <?php elseif (empty($_SESSION['password_authenticated'])): ?>
                <p class="tmth-chat-prompts"><a href="login.php?next=chat-accounting" target="_top" class="btn btn-outline-success">
                    <?= $embedded ? 'হিসাবের জন্য স্টাফ লগইন' : 'Staff sign-in for Accounting' ?>
                </a></p>
            <?php elseif (filter_input(INPUT_GET, 'accounting') === '1'): ?>
                <p id="staff-accounting">Quick accounting entry requires an admin account or Accounting access granted by an admin.</p>
            <?php endif; ?>
            <div class="tmth-chat-prompts" role="group" aria-label="Suggested questions">
                <a href="gp-world-guide.php" target="_top">
                    <?= $embedded ? 'চার দেশে জিপি সেবা' : 'GP guide in Bangla' ?>
                </a>
                <a href="free-ai-models.php" target="_top">
                    <?= $embedded ? 'ফ্রি এআই মডেল দেখুন' : 'Explore free AI models' ?>
                </a>
                <?php if ($embedded): ?>
                    <button type="button" data-chat-question="ওয়েবসাইটের সুবিধা কী কী?">ওয়েবসাইটের সুবিধা</button>
                    <?php if (is_readable(__DIR__ . '/includes/research_directory.txt')): ?>
                        <button type="button" data-chat-question="গবেষণা ডিরেক্টরি">গবেষণা ও প্রকাশনা</button>
                    <?php endif; ?>
                    <a href="campaigns.php">অনুদান দিতে চাই</a>
                    <button type="button" data-chat-question="আমি আর্থিক সহায়তার জন্য আবেদন করতে চাই">আর্থিক সহায়তার আবেদন</button>
                    <a href="programs.php">অন্যান্য সেবা চাই</a>
                    <button type="button" data-chat-question="TMTH সেবার তথ্য ইমেইলে পাঠান">সেবার তথ্য ইমেইলে নিন</button>
                    <a href="index.php#tmth-story-heading">আমাদের কাজ দেখুন</a>
                    <a href="index.php#footer-contact">যোগাযোগ করুন</a>
                    <button type="button" data-chat-question="আমার অনুদানের ইতিহাস">আমার অনুদানের ইতিহাস</button>
                <?php else: ?>
                <button type="button" data-chat-question="What are the website features?">Website features</button>
                <button type="button" data-chat-question="Send me TMTH info">Email me TMTH info</button>
                <?php if (is_readable(__DIR__ . '/includes/research_directory.txt')): ?>
                    <button type="button" data-chat-question="International research directory">Research and publications</button>
                <?php endif; ?>
                <button type="button" data-chat-question="I want to apply for financial help">Apply for Financial Help</button>
                <button type="button" data-chat-question="How can I donate?">How can I donate?</button>
                <button type="button" data-chat-question="Who receives donations?">Who receives donations?</button>
                <button type="button" data-chat-question="Show my donation history">My donation history</button>
                <button type="button" data-chat-question="Show my project spending and recipients">My project spending and recipients</button>
                <?php endif; ?>
            </div>
            <div class="tmth-chat-prompts" role="group" aria-label="Doctor services">
                <button type="button" data-gp-service="register"><?= $embedded ? 'চিকিৎসক নিবন্ধন' : 'Doctor registration' ?></button>
                <button type="button" data-gp-service="lookup"><?= $embedded ? 'চিকিৎসকের আবেদনের অবস্থা' : 'Doctor status, profile and certificates' ?></button>
            </div>
            <section id="tmth-gp-service" aria-label="Private doctor services" hidden></section>
            <div id="tmth-messages" role="log" aria-live="polite" aria-label="Conversation"></div>
            <form id="tmth-chat-form" method="post">
                <input type="hidden" name="token" value="<?= programEscape($token) ?>">
                <label class="form-label" for="tmth-question"><?= $embedded ? 'আপনার প্রশ্ন' : 'Your question' ?></label>
                <div class="tmth-chat-compose">
                    <input id="tmth-question" name="question" class="form-control" maxlength="360" autocomplete="off" required>
                    <button type="submit"><?= $embedded ? 'পাঠান' : 'Send' ?></button>
                </div>
            </form>
            <noscript><p class="mt-3">Turn on JavaScript for chat, or open <a href="donation_history.php">your donation history</a>.</p></noscript>
        </div>
    </div>
</main>
<script src="assets/js/tmth-gp-chat.js?v=2" defer></script>
<script src="assets/js/tmth-chat.js?v=gp1" defer></script>
<?php if ($embedded): ?></body></html><?php else: include 'includes/footer.php'; endif; ?>

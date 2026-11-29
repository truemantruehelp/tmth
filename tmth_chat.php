<?php
require_once 'includes/config.php';
require_once 'includes/tmth_assistant.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: same-origin');
$_SESSION['tmth_chat_token'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['tmth_chat_token'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $answer = ['text' => '', 'links' => []];
    $question = trim((string) filter_input(INPUT_POST, 'question'));
    if (!hash_equals($token, (string) filter_input(INPUT_POST, 'token'))) {
        http_response_code(403);
        $answer['text'] = 'Refresh this page and try again.';
    } elseif (strlen($question) > 1200 || $question === '' || !preg_match('//u', $question)) {
        http_response_code(422);
        $answer['text'] = 'Enter a short question.';
    } elseif (preg_match('/password|passcode|\botp\b|পাসওয়ার্ড|ওটিপি/iu', $question)) {
        $answer['text'] = 'Use TMTH sign-in for account access. Keep passwords and verification codes out of chat.';
        $answer['links'][] = ['label' => 'Sign in securely', 'url' => 'login.php?next=tmth-chat'];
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
            } else {
                $topics = tmthTopicAnswers($pdo, $question);
                if (!$topics) {
                    $answer['text'] = 'Ask about TMTH programmes, donations, campaigns, or contact details.';
                    $answer['links'][] = ['label' => 'Contact TMTH', 'url' => 'index.php#footer-contact'];
                } else {
                    $model = tmthOllamaAnswer($topics, (bool) preg_match('/[\x{0980}-\x{09FF}]/u', $question));
                    $answer['text'] = $model ?? implode("\n\n", array_column($topics, 'summary'));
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
include 'includes/header.php';
?>
<main class="container py-5" style="max-width: 50rem">
    <h1>TMTH Assistant</h1>
    <p>Ask about TMTH programmes, campaigns, donations or your own donation history. For account questions, sign in on the TMTH login page.</p>
    <div class="d-flex flex-wrap gap-2 my-3" aria-label="Suggested questions">
        <button type="button" class="btn btn-outline-success" data-chat-question="How can I donate?">How can I donate?</button>
        <button type="button" class="btn btn-outline-success" data-chat-question="Who receives donations?">Who receives donations?</button>
        <button type="button" class="btn btn-outline-success" data-chat-question="Show my donation history">My donation history</button>
    </div>
    <div id="tmth-messages" class="d-grid gap-3 mb-3" role="log" aria-live="polite" aria-label="Conversation"></div>
    <form id="tmth-chat-form" method="post">
        <input type="hidden" name="token" value="<?= programEscape($token) ?>">
        <label class="form-label" for="tmth-question">Your question</label>
        <div class="input-group">
            <input id="tmth-question" name="question" class="form-control" maxlength="360" autocomplete="off" required>
            <button class="btn btn-success" type="submit">Send</button>
        </div>
    </form>
    <noscript><p>Turn on JavaScript for chat, or open <a href="donation_history.php">your donation history</a>.</p></noscript>
</main>
<script src="assets/js/tmth-chat.js" defer></script>
<?php include 'includes/footer.php'; ?>

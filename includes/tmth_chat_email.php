<?php
require_once __DIR__ . '/program_notifications.php';
require_once __DIR__ . '/services_guide.php';

function tmthChatGuideAnswer(string $question): ?array
{
    $bangla = (bool) preg_match('/[\x{0980}-\x{09FF}]/u', $question);
    $requested = preg_match('/\b(?:send|email)\s+me\b.*\b(?:tmth|guide|info(?:rmation)?|services?|pdf)\b|(?:ইমেইল|মেইল).*(?:সেবা|তথ্য|গাইড|পিডিএফ)|(?:সেবা|তথ্য|গাইড|পিডিএফ).*(?:পাঠান|ইমেইল)/iu', $question);
    if (!$requested && (int) ($_SESSION['tmth_chat_guide_until'] ?? 0) < time()) {
        return null;
    }

    preg_match_all('/[A-Z0-9.!#$%&\x27*+\/=?^_`{|}~-]+@[A-Z0-9.-]+\.[A-Z]{2,63}/i', $question, $matches);
    $addresses = array_values(array_unique($matches[0]));
    if (!$requested && (count($addresses) !== 1 || $question !== $addresses[0]) &&
        !preg_match('/\A[^\s@]+@[^\s@]+\z/', $question)) {
        unset($_SESSION['tmth_chat_guide_until']);
        return null;
    }
    if (count($addresses) !== 1 || !filter_var($addresses[0], FILTER_VALIDATE_EMAIL)) {
        $_SESSION['tmth_chat_guide_until'] = time() + 300;
        $_SESSION['tmth_chat_guide_bangla'] = $bangla;
        return [
            'text' => $bangla ? 'TMTH সেবার তথ্য পাঠাতে আপনার একটি সঠিক ইমেইল ঠিকানা লিখুন।'
                : 'Enter one valid email address and I’ll send the TMTH services information.',
            'links' => [],
        ];
    }

    $bangla = $bangla || (!$requested && !empty($_SESSION['tmth_chat_guide_bangla']));
    unset($_SESSION['tmth_chat_guide_until'], $_SESSION['tmth_chat_guide_bangla']);
    $status = emailServicesGuide($addresses[0], false);
    $messages = [
        'sent' => ['TMTH services information sent. Check your inbox or spam folder.',
            'TMTH সেবার তথ্য পাঠানো হয়েছে। ইনবক্স বা স্প্যাম ফোল্ডার দেখুন।'],
        'limited' => ['This inbox may already have received the guide, or today’s sending limit was reached. Check your inbox or try tomorrow.',
            'এই ঠিকানায় আজ গাইড পাঠানো হয়ে থাকতে পারে অথবা আজকের সীমা শেষ হয়েছে। ইনবক্স দেখুন বা আগামীকাল চেষ্টা করুন।'],
        'unavailable' => ['Email delivery is temporarily unavailable.', 'ইমেইল সেবা সাময়িকভাবে বন্ধ আছে।'],
        'failed' => ['The email could not be sent.', 'ইমেইল পাঠানো যায়নি।'],
        'invalid' => ['Enter a valid email address.', 'একটি সঠিক ইমেইল ঠিকানা দিন।'],
    ];
    return [
        'text' => $messages[$status][$bangla ? 1 : 0],
        'links' => [['label' => $bangla ? 'TMTH সেবা' : 'View TMTH services', 'url' => 'programs.php']],
    ];
}

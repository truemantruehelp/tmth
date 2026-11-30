<?php

const TMTH_DONATION_MOBILE = '8801859135478';

function tmthDonationAmount(string $amount): ?string
{
    $amount = strtr(trim($amount), array_combine(
        preg_split('//u', '০১২৩৪৫৬৭৮৯', -1, PREG_SPLIT_NO_EMPTY), str_split('0123456789')));
    if (!preg_match('/\A(?:[0-9]{1,7}|[0-9]{1,3}(?:,[0-9]{3}){1,2})(?:\.[0-9]{1,2})?\z/', $amount)) {
        return null;
    }
    $amount = str_replace(',', '', $amount);
    return (float) $amount > 0 && (float) $amount <= 9999999 ? $amount : null;
}

function tmthChatDonationHandoff(string $question): ?array
{
    $bkash = preg_match('/\b(?:bkash|bikash|b-kash)\b|বিকাশ/iu', $question);
    $nagad = preg_match('/\bnagad\b|নগদ/iu', $question);
    $providers = array_keys(array_filter(['bkash' => $bkash, 'nagad' => $nagad]));
    $donation = preg_match('/\bdonat(?:e|es|ing|ion|ions)\b|অনুদান|দান কর/u', strtolower($question));
    $followUp = tmthDonationAmount($question);
    if ($followUp !== null && (int) ($_SESSION['tmth_donation_method_until'] ?? 0) >= time()) {
        $providers = $_SESSION['tmth_donation_methods'] ?? [];
        $amount = $followUp;
        unset($_SESSION['tmth_donation_methods'], $_SESSION['tmth_donation_method_until']);
    } elseif ($providers || $donation) {
        $amount = null;
        if (preg_match('/(?<![\d০-৯,.+\-])([\d০-৯][\d০-৯,.]*[\d০-৯]|[\d০-৯])(?![\d০-৯,.]|-\d)/u', $question, $match)) {
            $amount = tmthDonationAmount($match[1]);
        }
        if ($amount === null && $providers) {
            $_SESSION['tmth_donation_methods'] = $providers;
            $_SESSION['tmth_donation_method_until'] = time() + 300;
        }
    } else {
        unset($_SESSION['tmth_donation_methods'], $_SESSION['tmth_donation_method_until']);
        return null;
    }
    if ($amount === null) {
        return null;
    }

    $bangla = (bool) preg_match('/[\x{0980}-\x{09FF}]/u', $question);
    $names = ['bkash' => 'bKash', 'nagad' => 'Nagad'];
    $links = [];
    foreach ($providers ?: array_keys($names) as $provider) {
        $links[] = [
            'label' => $bangla ? $names[$provider] . ' দিয়ে অনুদান' : 'Continue with ' . $names[$provider],
            'url' => 'mobile_donation.php?' . http_build_query(['method' => $provider, 'amount' => $amount]),
        ];
    }
    return [
        'text' => $bangla
            ? 'আপনার অনুদানের পরিমাণ ৳' . $amount . '। নিচের লিংক খুলে নম্বর ও পরিমাণ কপি করুন, তারপর অ্যাপে লেনদেন নিশ্চিত করুন।'
            : 'Your donation amount is BDT ' . $amount . '. Continue below to copy the recipient and amount, then confirm the transfer in your wallet app.',
        'links' => $links,
    ];
}

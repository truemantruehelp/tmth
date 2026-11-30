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
    $bkash = preg_match('/\b(?:bkash|bi\s?kash|b-kash)\b|বিকাশ/iu', $question);
    $nagad = preg_match('/\bnagad\b|নগদ/iu', $question);
    $bank = preg_match('/\b(?:mtb|mutual trust bank|(?:bank|back) account|bank transfer|bank donation|bank details)\b|\bdonat\w*\b.*\bbank\b|ব্যাংক|ব্যাঙ্ক|এমটিবি/iu', $question);
    $providers = array_keys(array_filter(['bkash' => $bkash, 'nagad' => $nagad]));
    $donation = preg_match('/\bdonat(?:e|es|ing|ion|ions)\b|অনুদান|দান কর/iu', $question);
    $bangla = (bool) preg_match('/[\x{0980}-\x{09FF}]/u', $question);
    $amount = tmthDonationAmount($question);
    $followUp = $_SESSION['tmth_donation_methods'] ?? [];
    $followUpValid = (int) ($_SESSION['tmth_donation_method_until'] ?? 0) >= time();
    unset($_SESSION['tmth_donation_methods'], $_SESSION['tmth_donation_method_until']);
    if ($amount !== null && $followUpValid && $followUp) {
        $providers = $followUp;
    } elseif ($providers || $donation) {
        $amount = preg_match('/(?<![\d০-৯,.+\-])([\d০-৯][\d০-৯,.]*[\d০-৯]|[\d০-৯])(?![\d০-৯,.]|-\d)/u', $question, $match)
            ? tmthDonationAmount($match[1]) : null;
    } elseif (!$bank) {
        return null;
    }

    if (!$providers && !$bank) {
        if (!$donation || $amount === null) {
            return null;
        }
        $providers = ['bkash', 'nagad'];
    }

    if ($providers && $amount === null) {
        $_SESSION['tmth_donation_methods'] = $providers;
        $_SESSION['tmth_donation_method_until'] = time() + 300;
    }

    $details = [];
    if ($bank) {
        $details[] = $bangla
            ? "TMTH অনুদানের ব্যাংক তথ্য\n\nব্যাংক: Mutual Trust Bank (MTB)\nব্যাংকের অফিস: MTB Corporate Center\nহিসাব নম্বর: 1311001135150\nহিসাবধারী: Mr Abdul Al Mamun\nসম্বোধন: Mr\nপ্রদত্ত নাম: Abdul Al\nপদবি: Mamun\nপছন্দের প্রথম নাম: Abdul"
            : "TMTH bank donation details\n\nBank: Mutual Trust Bank (MTB)\nBank office: MTB Corporate Center\nAccount number: 1311001135150\nAccount holder: Mr Abdul Al Mamun\nTitle: Mr\nGiven name: Abdul Al\nLast name: Mamun\nPreferred first name: Abdul";
    }
    $names = $bangla ? ['bkash' => 'বিকাশ', 'nagad' => 'নগদ'] : ['bkash' => 'bKash', 'nagad' => 'Nagad'];
    $links = [];
    foreach ($providers as $provider) {
        $name = $names[$provider];
        $details[] = $name . ($bangla ? ' নম্বর: ' : ' number: ') . TMTH_DONATION_MOBILE;
        $parameters = ['method' => $provider];
        if ($amount !== null) {
            $parameters['amount'] = $amount;
        }
        $links[] = [
            'label' => $bangla ? $name . ' দিয়ে অনুদান' : 'Continue with ' . $name,
            'url' => 'mobile_donation.php?' . http_build_query($parameters),
        ];
    }
    if ($amount !== null) {
        $details[] = $bangla ? 'অনুদানের পরিমাণ: ৳' . $amount : 'Donation amount: BDT ' . $amount;
    }
    return ['text' => implode("\n\n", $details), 'links' => $links];
}

<?php

function accountingQuickCategories(): array
{
    return [
        'F' => 'Food',
        'PM' => 'Patient medicine',
        'Z' => 'Zakat',
        'FT' => 'Fitra',
        'G' => 'General',
        'SD' => 'Skill development',
        'OE' => 'Organizational expense',
        'MD' => 'Madrasa',
        'SM' => 'Sewing machine purchase',
        'CD' => "Children's clothing",
        'WD' => 'Winter clothing',
        'VP' => 'Van purchase',
    ];
}

function accountingQuickPurpose(string $purpose): string
{
    $categories = accountingQuickCategories();
    $shortcut = strtoupper($purpose);
    if (isset($categories[$shortcut])) {
        return $categories[$shortcut];
    }

    $aliases = [
        'medicine' => 'PM', 'madrasha' => 'MD', 'children dress' => 'CD',
        "children's dress" => 'CD', 'winter dress' => 'WD',
    ];
    $normalized = strtolower($purpose);
    if (isset($aliases[$normalized])) {
        return $categories[$aliases[$normalized]];
    }
    foreach ($categories as $category) {
        if (strtolower($category) === $normalized) {
            return $category;
        }
    }
    return $purpose;
}

function accountingQuickEntries(string $text, string $date): array
{
    if (!workflowDate($date) || $date > accountingToday() || strlen($text) > 20000) {
        throw new InvalidArgumentException('Use a valid date through today and up to 30 entries per batch.');
    }

    $types = ['donation' => 'donation', 'income' => 'income', 'expense' => 'expense',
        'অনুদান' => 'donation', 'আয়' => 'income', 'আয়' => 'income', 'খরচ' => 'expense'];
    $methods = ['cash' => 'cash', 'নগদ টাকা' => 'cash', 'bkash' => 'bikash', 'bikash' => 'bikash',
        'বিকাশ' => 'bikash', 'bank' => 'bank_transfer', 'ব্যাংক' => 'bank_transfer',
        'paypal' => 'paypal', 'stripe' => 'stripe', 'other' => 'other', 'অন্যান্য' => 'other'];
    $digits = array_combine(preg_split('//u', '০১২৩৪৫৬৭৮৯', -1, PREG_SPLIT_NO_EMPTY), range(0, 9));
    $entries = [];
    foreach (preg_split('/\R/u', trim($text)) ?: [] as $index => $line) {
        if (trim($line) === '') {
            continue;
        }
        $fields = array_map('trim', explode(str_contains($line, '|') ? '|' : "\t", $line));
        [$type, $amount, $method, $purpose, $reference, $donorName] = array_pad($fields, 6, '');
        if ($purpose === '') {
            throw new InvalidArgumentException(
                'Line ' . ($index + 1) . ': What was the purpose? Enter a category shortcut or a custom purpose.'
            );
        }
        $purpose = accountingQuickPurpose($purpose);
        $kind = $types[strtolower($type)] ?? '';
        $payment = $methods[strtolower($method)] ?? '';
        $amount = strtr($amount, $digits);
        if (preg_match('/\A[0-9]{1,3}(?:,[0-9]{3})+(?:\.[0-9]{1,2})?\z/', $amount)) {
            $amount = str_replace(',', '', $amount);
        }
        if (count($fields) > 6 || !$kind || !$payment
            || !preg_match('/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/', $amount) || (float) $amount <= 0
            || !preg_match('/\A[^\x00]{1,80}\z/u', $purpose)
            || !preg_match('/\A[^\x00]{0,255}\z/u', $reference)
            || !preg_match('/\A[^\x00]{0,180}\z/u', $donorName) || ($donorName !== '' && $kind !== 'donation')) {
            throw new InvalidArgumentException('Check type, amount, payment method, purpose and optional details on line ' . ($index + 1) . '.');
        }
        $entries[] = [
            'entry_date' => $date, 'kind' => $kind, 'amount' => $amount, 'method' => $payment,
            'category' => $purpose, 'reference' => $reference,
            'notes' => $kind === 'donation' ? 'Donor: ' . ($donorName ?: 'Anonymous') : '',
        ];
    }
    if (!$entries || count($entries) > 30) {
        throw new InvalidArgumentException('Enter between 1 and 30 transactions.');
    }
    return $entries;
}

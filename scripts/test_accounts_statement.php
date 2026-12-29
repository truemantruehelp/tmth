<?php
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../includes/accounts_statement.php';

$events = [];
foreach ([
    ['2026-01-01', 1, 'donation', 10005],
    ['2026-02-01', 2, 'expense', 2001],
    ['2026-02-02', 3, 'income', 3010],
    ['2026-02-03', 1, 'donation', -10005],
    ['2026-02-04', 2, 'expense', -2001],
    ['2026-03-01', 4, 'income', 999],
] as [$date, $id, $kind, $poisha]) {
    $events[] = compact('id', 'kind', 'poisha') + ['event_date' => $date,
        'event' => $poisha < 0 ? 'Reversal' : 'Posting', 'category' => 'Test', 'campaign_title' => null];
}
$body = tmthAccountsStatement($events, '2026-02-01', '2026-02-28');
foreach (['Opening ledger balance: 100.05', 'Expenses: 0.00', 'Net movement: -69.95',
    'Closing ledger balance: 30.10', '-20.01 | 80.04', '20.01 | 30.10'] as $expected) {
    if (strpos($body, $expected) === false) throw new RuntimeException($expected);
}
if (strpos(tmthAccountsStatement([], '1000-01-01', '2026-02-28'), 'No posted movements') === false) {
    throw new RuntimeException('Missing empty period message');
}
echo "Accounts tests passed\n";
require_once __DIR__ . '/../includes/monthly_statement.php';
$copy = tmthAccountsStatement($events, '2026-02-01', '2026-02-28', true);
if (strpos($copy, 'Test') !== false || strpos($copy, 'Closing ledger balance: 30.10') === false) {
    throw new RuntimeException('Donor privacy or balance');
}
$users = [['id'=>1,'email'=>'a@example.org'], ['id'=>2,'email'=>'A@example.org'], ['id'=>3,'email'=>'invalid']];
if (count(monthlyRecipients($users)) !== 1) throw new RuntimeException('Recipient filtering');
echo "Donor ledger tests passed\n";

<?php
function tmthBdt(int $value): string
{
    return ($value < 0 ? '-' : '') . sprintf('%d.%02d', intdiv(abs($value), 100), abs($value) % 100);
}

function tmthAccountsStatement(iterable $events, string $from, string $to, bool $donorCopy = false): string
{
    $opening = $balance = 0;
    $totals = ['donation' => 0, 'income' => 0, 'expense' => 0];
    $lines = [];
    foreach ($events as $row) {
        $date = $row['event_date'];
        if ($date > $to) continue;
        $kind = $row['kind'];
        $amount = (int) $row['poisha'];
        $change = $kind === 'expense' ? -$amount : $amount;
        $balance += $change;
        if ($date < $from) {
            $opening += $change;
            continue;
        }
        $totals[$kind] += $amount;
        $fields = [
            $date, '#' . $row['id'], $row['event'], $kind,
        ];
        if (!$donorCopy) {
            $fields[] = preg_replace('/[\r\n\t|]+/', ' ', $row['category']);
            $fields[] = preg_replace('/[\r\n\t|]+/', ' ', $row['campaign_title'] ?: 'Unassigned');
        }
        $lines[] = implode(' | ', array_merge($fields, [
            tmthBdt($change), tmthBdt($balance)
        ]));
    }
    $income = $totals['donation'] + $totals['income'];
    $period = $from === '1000-01-01' ? 'All records' : "From $from";
    return "TMTH accounts statement (BDT)\n$period through $to · Bangladesh dates\n"
        . "Posted ledger only. Totals include reversals on their effective dates.\n\n"
        . "Opening ledger balance: " . tmthBdt($opening)
        . "\nDonations: " . tmthBdt($totals['donation'])
        . "\nOther income: " . tmthBdt($totals['income'])
        . "\nTotal income: " . tmthBdt($income)
        . "\nExpenses: " . tmthBdt($totals['expense'])
        . "\nNet movement: " . tmthBdt($income - $totals['expense'])
        . "\nClosing ledger balance: " . tmthBdt($balance)
        . "\n\nDate | Entry | Event | Type | " . ($donorCopy ? '' : 'Category | Project | ') . "Change | Balance\n"
        . ($lines ? implode("\n", $lines) : 'No posted movements in this period.');
}

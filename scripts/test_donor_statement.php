<?php
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../includes/donor_statement.php';

$rows = [
    ['id' => 1, 'title' => "School\nfund", 'created_at' => '2026-01-05 10:10:10', 'amount' => '10.09'],
    ['id' => 2, 'title' => null, 'created_at' => '2026-01-06 00:00:00', 'amount' => '20.95'],
];
$body = tmthStatementBody($rows);
foreach (['Donations: 2', 'Total: BDT 31.04', '2026-01-05 | #1 | School fund | BDT 10.09',
          '#2 | General donation | BDT 20.95'] as $expected) {
    if (strpos($body, $expected) === false) throw new RuntimeException($expected);
}
if (tmthStatementBody([]) !== '') throw new RuntimeException('Empty statement');
echo "Statement tests passed\n";

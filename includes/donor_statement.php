<?php
require_once __DIR__ . '/program_notifications.php';

function tmthStatementBody(iterable $rows): string
{
    $lines = [];
    $total = 0;
    foreach ($rows as $row) {
        // Keep the DECIMAL donation amounts in integer poisha.
        [$whole, $fraction] = array_pad(explode('.', (string) $row['amount']), 2, '');
        $amount = (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
        $total += $amount;
        $title = preg_replace('/[\r\n\t]+/', ' ', $row['title'] ?: 'General donation');
        $lines[] = sprintf('%s | #%d | %s | BDT %d.%02d',
            substr($row['created_at'], 0, 10), $row['id'], $title, intdiv($amount, 100), $amount % 100);
    }
    if (!$lines) {
        return '';
    }

    return "TrueManTrueHelp | Donation statement\nGenerated " . gmdate('Y-m-d H:i') . " UTC\n"
        . "All completed donations made with your registered email\n"
        . sprintf("Donations: %d\nTotal: BDT %d.%02d\n\n", count($lines), intdiv($total, 100), $total % 100)
        . "Date | Donation ID | Campaign | Amount\n" . implode("\n", $lines);
}

function tmthSendStatement(PDO $pdo, int $account): string
{
    $user = $pdo->prepare("SELECT email FROM users WHERE id = ? AND status = 'active'
        AND role = 'user' AND COALESCE(is_guest, 0) = 0");
    $user->execute([$account]);
    $email = trim((string) $user->fetchColumn());
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'email';
    }

    $query = $pdo->prepare("SELECT d.id, d.created_at, d.amount, c.title
        FROM donations d LEFT JOIN campaigns c ON c.id = d.campaign_id
        WHERE d.donor_id = ? AND LOWER(TRIM(d.donor_email)) = LOWER(?) AND d.status = 'completed'
        ORDER BY d.created_at, d.id");
    $query->execute([$account, $email]);
    $body = tmthStatementBody($query);
    if ($body === '') {
        return 'empty';
    }
    return sendTmthEmail(tmthMailConfig(), $email, 'TMTH donation statement', $body) ? 'sent' : 'failed';
}

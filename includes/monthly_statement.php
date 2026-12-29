<?php
require_once __DIR__ . '/accounts_statement.php';
require_once __DIR__ . '/program_notifications.php';

function monthlyDonors(): string
{
    return "SELECT u.id, TRIM(u.email) AS email FROM users u
        WHERE u.status='active' AND u.role='user' AND COALESCE(u.is_guest,0)=0
        AND EXISTS (SELECT 1 FROM tmth_ledger l WHERE l.donor_id=u.id
            AND l.kind='donation' AND l.posted_at IS NOT NULL AND l.reversal_at IS NULL)";
}

function monthlyRecipients(iterable $users): array
{
    $recipients = [];
    foreach ($users as $user) {
        if (filter_var($user['email'], FILTER_VALIDATE_EMAIL)) {
            $recipients[hash('sha256', strtolower($user['email']))] = $user['id'];
        }
    }
    return $recipients;
}

function monthlyBody(PDO $pdo, string $from, string $to): string
{
    // Never copy free-text fields or internal record IDs into donor mail.
    $events = accountingEvents();
    $query = $pdo->prepare("SELECT event_date, event, kind, ROUND(movement*100,0) AS poisha
        FROM ($events) movements WHERE event_date <= ? ORDER BY event_date,id,event");
    $query->execute([$to]);
    $rows = (static function () use ($query, $from) {
        $number = 0;
        foreach ($query as $row) {
            $row['id'] = $row['event_date'] < $from ? 0 : ++$number;
            yield $row;
        }
    })();
    return tmthAccountsStatement($rows, $from, $to, true);
}

function monthlyDeliverOne(PDO $pdo, string $month, string $body): void
{
    $next = $pdo->prepare("SELECT user_id,recipient_hash FROM tmth_statement_delivery
        WHERE period=? AND state='queued' LIMIT 1");
    $next->execute([$month]);
    $row = $next->fetch(PDO::FETCH_ASSOC);
    if (!$row) return;
    $key = [$month, $row['recipient_hash']];
    $claim = $pdo->prepare("UPDATE tmth_statement_delivery SET state='sending'
        WHERE period=? AND recipient_hash=? AND state='queued'");
    $claim->execute($key);
    if (!$claim->rowCount()) return;
    $user = $pdo->prepare(monthlyDonors() . ' AND u.id=?');
    $user->execute([$row['user_id']]);
    $email = $user->fetchColumn(1);
    $state = 'skipped';
    if ($email && hash_equals($row['recipient_hash'], hash('sha256', strtolower($email)))) {
        $state = sendTmthEmail(tmthMailConfig(), $email, "TMTH monthly ledger | $month", $body)
            ? 'sent' : 'failed';
    }
    $pdo->prepare("UPDATE tmth_statement_delivery SET state=? WHERE period=? AND recipient_hash=?")
        ->execute(array_merge([$state], $key));
}

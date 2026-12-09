<?php

require_once __DIR__ . '/new_applicant_stories.php';

function tmthHandoverCents(string $value): int
{
    if (!preg_match('/\A([0-9]{1,10})(?:\.([0-9]{1,2}))?\z/', $value, $parts)) {
        throw new InvalidArgumentException('Enter a valid amount in BDT with up to two decimal places.');
    }
    return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
}

function tmthHandoverMoney(int $cents): string
{
    return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
}

function tmthHandoverDonorSummary(PDO $pdo, int $donorId, array $donationIds): array
{
    if (!$donationIds) {
        return [];
    }
    $placeholders = implode(', ', array_fill(0, count($donationIds), '?'));
    $query = $pdo->prepare(
        "SELECT d.id, SUM(alloc.amount) AS allocated_amount, MAX(h.shared_at IS NOT NULL) AS has_shared_handover
         FROM donations d
         JOIN tmth_handover_allocations alloc ON alloc.donation_id = d.id
         JOIN tmth_application_handovers h ON h.id = alloc.handover_id
         JOIN applications app ON app.id = h.application_id AND app.status = 'approved'
         WHERE d.donor_id = ? AND d.status = 'completed' AND d.id IN ($placeholders)
         GROUP BY d.id"
    );
    $query->execute(array_merge([$donorId], $donationIds));
    return array_column($query->fetchAll(PDO::FETCH_ASSOC), null, 'id');
}

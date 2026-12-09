<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/tmth_assistant.php';
require_once __DIR__ . '/includes/application_handovers.php';

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
$photoId = (int) filter_input(INPUT_GET, 'photo', FILTER_VALIDATE_INT);
$donationId = (int) filter_input(INPUT_GET, 'donation', FILTER_VALIDATE_INT);
$adminPhoto = $photoId > 0 && $donationId === 0 && tmthApplicantPermissions($pdo)['admin'];
$donorId = $adminPhoto ? null : tmthDonorAccount($pdo);
if (!$adminPhoto && !$donorId) {
    if ($photoId > 0) {
        http_response_code(404);
        exit;
    }
    redirect('login.php?next=donations');
    exit;
}

try {
    $donorJoin = "
        JOIN tmth_application_handovers h ON h.id = alloc.handover_id AND h.shared_at IS NOT NULL
        JOIN applications app ON app.id = h.application_id AND app.status = 'approved'
        JOIN donations d ON d.id = alloc.donation_id AND d.status = 'completed'";
    if ($photoId > 0) {
        if ($adminPhoto) {
            $query = $pdo->prepare('SELECT storage_name FROM tmth_handover_photos WHERE id = ?');
            $query->execute([$photoId]);
        } else {
            $query = $pdo->prepare(
                "SELECT p.storage_name FROM tmth_handover_allocations alloc $donorJoin
                 JOIN tmth_handover_photos p ON p.handover_id = h.id
                 WHERE p.id = ? AND d.id = ? AND d.donor_id = ? AND h.share_photos = 1"
            );
            $query->execute([$photoId, $donationId, $donorId]);
        }
        $name = $query->fetchColumn();
        $path = is_string($name) ? tmthApplicantMediaPath($name) : null;
        if (!$path || !is_file($path) || !is_readable($path)) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: image/jpeg');
        readfile($path);
        exit;
    }

    $query = $pdo->prepare(
        "SELECT h.id, h.handover_date, h.category, h.recipient_name, h.recipient_summary,
                alloc.amount, p.id AS photo_id
         FROM tmth_handover_allocations alloc $donorJoin
         LEFT JOIN tmth_handover_photos p ON p.handover_id = h.id AND h.share_photos = 1
         WHERE d.id = ? AND d.donor_id = ?
         ORDER BY h.handover_date DESC, h.id DESC, p.id"
    );
    $query->execute([$donationId, $donorId]);
    $handovers = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $id = (int) $row['id'];
        $handovers[$id] ??= $row + ['photos' => []];
        if ($row['photo_id']) {
            $handovers[$id]['photos'][] = (int) $row['photo_id'];
        }
    }
    if (!$handovers) {
        http_response_code(404);
    }
} catch (PDOException $exception) {
    error_log('TMTH donor handover lookup failed');
    http_response_code(503);
    exit('Handover records are temporarily unavailable.');
}

$page_title = 'Donation handovers';
include __DIR__ . '/includes/header.php';
?>
<main class="container py-5">
    <a href="donation_history.php">Back to my donations</a>
    <h1 class="h3 mt-3">Donation handovers</h1>
    <?php if (!$handovers): ?><p>No shared handover is available for this donation.</p><?php endif; ?>
    <?php foreach ($handovers as $entry): ?>
        <article class="card card-body mb-3">
            <h2 class="h5"><?= programEscape($entry['recipient_name']) ?></h2>
            <p class="text-muted"><?= programEscape($entry['handover_date'] . ' · ' . $entry['category']) ?></p>
            <p><?= nl2br(programEscape($entry['recipient_summary'])) ?></p>
            <p><strong>Used from your donation</strong> ৳<?= number_format((float) $entry['amount'], 2) ?></p>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($entry['photos'] as $photo): ?>
                    <a href="?donation=<?= $donationId ?>&amp;photo=<?= $photo ?>">
                        <img src="?donation=<?= $donationId ?>&amp;photo=<?= $photo ?>" alt="Handover photo" width="160" loading="lazy" class="img-thumbnail">
                    </a>
                <?php endforeach; ?>
            </div>
        </article>
    <?php endforeach; ?>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>

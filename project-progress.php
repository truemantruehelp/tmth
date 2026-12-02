<?php
require_once __DIR__ . '/includes/config.php';

$page_title = 'প্রকল্পের অগ্রগতি';
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$project = null;
$updates = [];
$spent = null;
$unavailable = false;
$escape = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
try {
    if ($id) {
        $query = $pdo->prepare("SELECT id, title, status FROM campaigns WHERE id = ? AND status IN ('active','completed')");
        $query->execute([$id]);
        $project = $query->fetch(PDO::FETCH_ASSOC);
        if ($project) {
            $query = $pdo->prepare(
                'SELECT u.title, u.summary, u.next_step, u.published_at, h.id AS handover
                 FROM tmth_project_updates u LEFT JOIN tmth_handover_posts h
                   ON h.id = u.handover_id AND h.published_at IS NOT NULL
                 WHERE u.campaign_id = ? AND u.withdrawn_at IS NULL
                 ORDER BY u.published_at DESC, u.id DESC LIMIT 50'
            );
            $query->execute([$id]);
            $updates = $query->fetchAll(PDO::FETCH_ASSOC);
            $query = $pdo->prepare(
                "SELECT SUM(amount) FROM tmth_ledger WHERE campaign_id = ? AND kind = 'expense'
                  AND posted_at IS NOT NULL AND reversal_at IS NULL"
            );
            $query->execute([$id]);
            $spent = $query->fetchColumn();
        } else {
            http_response_code(404);
        }
    } else {
        $projects = $pdo->query("SELECT id, title FROM campaigns WHERE status IN ('active','completed') ORDER BY title")->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $exception) {
    http_response_code(503);
    error_log('TMTH project progress lookup failed');
    $unavailable = true;
}
include __DIR__ . '/includes/header.php';
?>
<main class="container py-5" lang="bn">
<h1>প্রকল্পের অগ্রগতি</h1>
<?php if ($unavailable): ?>
    <p role="alert">অগ্রগতির তথ্য সাময়িকভাবে পাওয়া যাচ্ছে না।</p>
<?php elseif ($project): ?>
    <p><a href="project-progress.php">সব প্রকল্প</a></p>
    <h2><?= $escape($project['title']) ?></h2>
    <p><?= $project['status'] === 'completed' ? 'সম্পন্ন প্রকল্প' : 'চলমান প্রকল্প' ?></p>
    <?php if ($spent !== null && $spent !== false): ?>
        <p>প্রকল্পের নামে হিসাবভুক্ত ব্যয় <strong>BDT <?= number_format((float) $spent, 2) ?></strong></p>
    <?php endif; ?>
    <?php if (!$updates): ?><p>এখনো কোনো অগ্রগতি প্রকাশ করা হয়নি।</p><?php endif; ?>
    <ol class="list-unstyled">
        <?php foreach ($updates as $update): ?>
            <li class="card my-3"><article class="card-body">
                <p class="small text-muted"><?= $escape(substr($update['published_at'], 0, 10)) ?></p>
                <h3 class="h5"><?= $escape($update['title']) ?></h3>
                <p><?= nl2br($escape($update['summary'])) ?></p>
                <?php if ($update['next_step'] !== ''): ?><p><strong>পরবর্তী কাজ</strong> <?= $escape($update['next_step']) ?></p><?php endif; ?>
                <?php if ($update['handover']): ?>
                    <a href="gallery.php#handover-<?= (int) $update['handover'] ?>">
                        <img class="img-fluid rounded d-block mb-2" style="max-height:20rem" loading="lazy"
                             src="handover_post.php?photo=<?= (int) $update['handover'] ?>" alt="প্রকাশিত হস্তান্তরের ছবি">
                        হস্তান্তরের পোস্ট দেখুন
                    </a>
                <?php endif; ?>
            </article></li>
        <?php endforeach; ?>
    </ol>
<?php elseif ($id): ?>
    <p>এই প্রকল্পটি পাওয়া যায়নি।</p>
<?php else: ?>
    <ul>
        <?php foreach ($projects as $row): ?>
            <li><a href="?id=<?= (int) $row['id'] ?>"><?= $escape($row['title']) ?></a></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>

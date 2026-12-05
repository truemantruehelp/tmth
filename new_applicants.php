<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/program_access.php';

$page_title = 'New Applicants | True Man True Help';
$stories = [];
$storyMedia = [];
try {
    $stories = $pdo->query("SELECT id, display_name, summary, published_at
        FROM tmth_applicant_stories
        WHERE status = 'approved' AND published_at IS NOT NULL
        ORDER BY published_at DESC, id DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
    if ($stories) {
        $ids = array_map(static fn(array $story): int => (int) $story['id'], $stories);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $mediaQuery = $pdo->prepare("SELECT id, story_id, media_type, mime_type, alt_text, sort_order
            FROM tmth_applicant_story_media WHERE story_id IN ($placeholders)
            ORDER BY sort_order, id");
        $mediaQuery->execute($ids);
        foreach ($mediaQuery->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $storyMedia[(int) $item['story_id']][] = $item;
        }
    }
} catch (PDOException $exception) {
    $stories = [];
    $storyMedia = [];
    error_log('TMTH public applicant stories unavailable');
}
include __DIR__ . '/includes/header.php';
?>
<main class="container py-5">
    <header class="mb-4">
        <p class="text-uppercase small fw-bold text-success mb-1">True Man True Help</p>
        <h1>New Applicants <small lang="bn">নতুন আবেদন</small></h1>
        <p class="lead">Stories shared with the applicants’ consent and reviewed by TMTH.<br><span lang="bn">আবেদনকারীর সম্মতিতে এবং TMTH-এর পর্যালোচনার পর প্রকাশিত গল্প।</span></p>
    </header>
    <?php if (!$stories): ?>
        <section class="card border-0 shadow-sm"><div class="card-body py-5 text-center">
            <h2 class="h4">No applicant stories are published yet</h2><p lang="bn" class="text-muted">এখনও কোনো আবেদনকারীর গল্প প্রকাশিত হয়নি।</p>
            <p class="text-muted mb-0">Please check back for updates from TMTH.</p>
        </div></section>
    <?php else: ?>
        <div class="row g-4">
            <?php foreach ($stories as $story): ?>
                <article class="col-12 col-lg-6">
                    <div class="card border-0 shadow-sm h-100 overflow-hidden">
                        <?php foreach ($storyMedia[(int) $story['id']] ?? [] as $item): ?>
                            <?php if ($item['media_type'] === 'photo'): ?>
                                <img class="card-img-top" loading="lazy"
                                     src="new_applicant_media.php?media=<?= (int) $item['id'] ?>"
                                     alt="<?= programEscape($item['alt_text']) ?>">
                            <?php else: ?>
                                <video class="w-100 bg-dark" controls playsinline preload="metadata"
                                       aria-label="Applicant story video for <?= programEscape($story['display_name']) ?>"
                                       aria-describedby="story-summary-<?= (int) $story['id'] ?>">
                                    <source src="new_applicant_media.php?media=<?= (int) $item['id'] ?>"
                                            type="<?= programEscape($item['mime_type']) ?>">
                                </video>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <div class="card-body d-flex flex-column">
                            <p class="small text-muted mb-1"><?= programEscape(date('F j, Y', strtotime($story['published_at']))) ?></p>
                            <h2 class="h4"><?= programEscape($story['display_name'] ?: 'TMTH applicant') ?></h2>
                            <p id="story-summary-<?= (int) $story['id'] ?>"><?= nl2br(programEscape($story['summary'])) ?></p>
                            <a class="btn btn-success align-self-start mt-auto" href="campaigns.php">Support this applicant · এই আবেদনকারীকে সহায়তা করুন</a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>

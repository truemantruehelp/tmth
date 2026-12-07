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
                    <div class="card border-0 shadow-sm h-100 overflow-hidden applicant-story-card">
                        <div class="applicant-story-media">
                            <?php foreach ($storyMedia[(int) $story['id']] ?? [] as $item): ?>
                                <?php if ($item['media_type'] === 'photo'): ?>
                                    <button class="applicant-story-photo-button" type="button"
                                            data-photo-src="new_applicant_media.php?media=<?= (int) $item['id'] ?>"
                                            data-photo-alt="<?= programEscape($item['alt_text']) ?>"
                                            aria-label="View larger photo: <?= programEscape($item['alt_text']) ?>">
                                        <img class="applicant-story-photo" loading="lazy"
                                             src="new_applicant_media.php?media=<?= (int) $item['id'] ?>"
                                             alt="<?= programEscape($item['alt_text']) ?>">
                                        <span class="applicant-story-photo-hint" aria-hidden="true">View photo</span>
                                    </button>
                                <?php else: ?>
                                    <video class="applicant-story-video bg-dark" controls playsinline preload="metadata"
                                           aria-label="Applicant story video for <?= programEscape($story['display_name']) ?>"
                                           aria-describedby="story-summary-<?= (int) $story['id'] ?>">
                                        <source src="new_applicant_media.php?media=<?= (int) $item['id'] ?>"
                                                type="<?= programEscape($item['mime_type']) ?>">
                                    </video>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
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
<dialog class="applicant-photo-dialog" id="applicantPhotoDialog" aria-label="Applicant photo preview">
    <div class="applicant-photo-dialog-inner">
        <button class="applicant-photo-close" type="button" aria-label="Close photo preview">×</button>
        <img id="applicantPhotoPreview" src="" alt="">
    </div>
</dialog>
<style>
.applicant-story-media {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    gap: .7rem;
    padding: .85rem;
    background: #f6f8f7;
}
.applicant-story-photo-button {
    position: relative;
    flex: 0 1 220px;
    width: min(220px, 100%);
    max-width: 100%;
    aspect-ratio: 4 / 3;
    padding: 0;
    border: 0;
    border-radius: .8rem;
    overflow: hidden;
    background: #e9eeeb;
    cursor: zoom-in;
    box-shadow: 0 2px 8px rgba(24, 50, 38, .12);
}
.applicant-story-photo { display: block; width: 100%; height: 100%; object-fit: cover; transition: transform .2s ease; }
.applicant-story-photo-button:hover .applicant-story-photo { transform: scale(1.04); }
.applicant-story-photo-hint {
    position: absolute;
    inset: auto .45rem .45rem auto;
    padding: .2rem .5rem;
    border-radius: 999px;
    color: #fff;
    background: rgba(18, 35, 27, .76);
    font-size: .75rem;
}
.applicant-story-video { width: min(100%, 420px); aspect-ratio: 16 / 9; border-radius: .8rem; }
.applicant-photo-dialog {
    max-width: 96vw;
    max-height: 92vh;
    padding: 0;
    border: 0;
    border-radius: 1rem;
    background: #101512;
    box-shadow: 0 1rem 4rem rgba(0, 0, 0, .45);
}
.applicant-photo-dialog::backdrop { background: rgba(0, 0, 0, .82); }
.applicant-photo-dialog-inner { position: relative; padding: .8rem; }
.applicant-photo-dialog-inner img {
    display: block;
    max-width: min(92vw, 1100px);
    max-height: 82vh;
    width: auto;
    height: auto;
    object-fit: contain;
    margin: auto;
    border-radius: .5rem;
}
.applicant-photo-close {
    position: absolute;
    z-index: 1;
    top: 1rem;
    right: 1rem;
    width: 2.5rem;
    height: 2.5rem;
    border: 0;
    border-radius: 50%;
    color: #17211b;
    background: #fff;
    font-size: 1.6rem;
    line-height: 1;
}
@media (max-width: 575.98px) {
    .applicant-story-photo-button { flex-basis: min(100%, 220px); }
}
</style>
<script>
(() => {
    const dialog = document.getElementById('applicantPhotoDialog');
    const preview = document.getElementById('applicantPhotoPreview');
    if (!dialog || !preview) return;
    document.querySelectorAll('.applicant-story-photo-button').forEach((button) => {
        button.addEventListener('click', () => {
            preview.src = button.dataset.photoSrc || '';
            preview.alt = button.dataset.photoAlt || '';
            dialog.showModal();
        });
    });
    dialog.querySelector('.applicant-photo-close')?.addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close();
    });
    dialog.addEventListener('close', () => { preview.src = ''; });
})();
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>

<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/program_access.php';
require_once __DIR__ . '/includes/program_workflow.php';

header('Cache-Control: no-store, private');
$page_title = 'TMTH Research Publications';
$_SESSION['tmth_research_token'] ??= bin2hex(random_bytes(32));
$submitted = !empty($_SESSION['tmth_research_received']);
unset($_SESSION['tmth_research_received']);
$fields = [
    'title' => ['Research title', 200, true, 'text'],
    'author_name' => ['Author name', 125, true, 'text'],
    'author_email' => ['Contact email (private)', 254, true, 'email'],
    'affiliation' => ['Institution or organisation', 160, false, 'text'],
    'abstract' => ['Abstract', 4000, true, 'textarea'],
    'manuscript_url' => ['HTTPS link to the full manuscript', 500, true, 'url'],
];
$values = [];
$publications = [];
$error = '';
$available = true;
$before = filter_input(INPUT_GET, 'before', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = (string) filter_input(INPUT_POST, 'token');
        if (!hash_equals($_SESSION['tmth_research_token'], $token)) {
            http_response_code(403);
            exit('Refresh this page and try again.');
        }
        foreach ($fields as $key => $field) {
            $values[$key] = trim((string) filter_input(INPUT_POST, $key));
        }
        try {
            $data = workflowFields($fields);
            $url = parse_url($data['manuscript_url']);
            if (!filter_var($data['author_email'], FILTER_VALIDATE_EMAIL) ||
                !filter_var($data['manuscript_url'], FILTER_VALIDATE_URL) ||
                strtolower($url['scheme'] ?? '') !== 'https' || empty($url['host']) ||
                isset($url['user']) || isset($url['pass'])) {
                throw new InvalidArgumentException('Contact email and HTTPS manuscript link');
            }
            if (filter_input(INPUT_POST, 'permission') !== 'yes') {
                throw new InvalidArgumentException('Permission to publish');
            }
            if (time() - (int) ($_SESSION['tmth_research_submitted_at'] ?? 0) < 60) {
                http_response_code(429);
                $error = 'Wait one minute before submitting another manuscript.';
            } else {
                $save = $pdo->prepare(
                    'INSERT INTO tmth_research_submissions
                     (submission_key, title, author_name, author_email, affiliation, abstract, manuscript_url)
                     VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id'
                );
                $save->execute([hash('sha256', $token), ...array_values($data)]);
                $_SESSION['tmth_research_received'] = true;
                $_SESSION['tmth_research_submitted_at'] = time();
                unset($_SESSION['tmth_research_token']);
                header('Location: research_publications.php#submit-research', true, 303);
                exit;
            }
        } catch (InvalidArgumentException $exception) {
            http_response_code(422);
            $error = 'Check ' . $exception->getMessage() . '.';
        }
    }
    $query = $pdo->prepare("SELECT id, title, author_name, affiliation, abstract, manuscript_url, published_at
                            FROM tmth_research_submissions WHERE status = 'published'" .
                            ($before ? ' AND id < ?' : '') . ' ORDER BY id DESC LIMIT 21');
    $query->execute($before ? [$before] : []);
    $publications = $query->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('TMTH research publishing unavailable');
    http_response_code(503);
    $available = false;
}
include __DIR__ . '/includes/header.php';
?>
<main class="container py-5" id="main-content">
    <header class="rounded-4 p-4 p-md-5 mb-4 text-white" style="background:#113d35">
        <h1>TMTH Research Publications</h1>
        <p>Share research on community health, skills development, education, livelihoods or social development.</p>
        <a class="btn btn-outline-light" href="international_research.php">Research directory</a>
        <?php if ($available): ?><a class="btn btn-light" href="#submit-research">Submit your research</a><?php endif; ?>
    </header>
    <?php if (!$available): ?>
        <p class="alert alert-warning" role="alert">Research publications are temporarily unavailable.</p>
    <?php else: ?>
        <section aria-labelledby="published-heading">
            <h2 id="published-heading">Published research</h2>
            <?php if (!$publications): ?><p>No research publications on this page yet.</p><?php endif; ?>
            <?php foreach (array_slice($publications, 0, 20) as $publication): ?>
                <article class="card p-4 mb-3">
                    <h3 class="h5"><?= programEscape($publication['title']) ?></h3>
                    <p><?= programEscape($publication['author_name']) ?>
                        <?php if ($publication['affiliation'] !== null): ?> · <?= programEscape($publication['affiliation']) ?><?php endif; ?>
                        · <?= programEscape(substr($publication['published_at'], 0, 10)) ?></p>
                    <p><?= nl2br(programEscape($publication['abstract'])) ?></p>
                    <p class="mb-0"><a href="<?= programEscape($publication['manuscript_url']) ?>" rel="noopener noreferrer nofollow">Read the manuscript</a></p>
                </article>
            <?php endforeach; ?>
            <?php if (count($publications) > 20): ?>
                <a href="?before=<?= (int) $publications[19]['id'] ?>#published-heading">Older publications</a>
            <?php endif; ?>
        </section>
        <section class="card p-4 mt-4" id="submit-research" style="max-width: 46rem; scroll-margin-top:6rem">
            <h2>Submit your research</h2>
            <p>TMTH reviews submissions before publishing the title, author, affiliation, abstract and manuscript link. Your contact email stays private.</p>
            <?php if ($submitted): ?><p class="alert alert-success" role="status">Submission received for review.</p><?php endif; ?>
            <?php if ($error !== ''): ?><p class="alert alert-danger" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
            <form method="post" action="#submit-research" class="vstack gap-3">
                <input type="hidden" name="token" value="<?= programEscape($_SESSION['tmth_research_token']) ?>">
                <?php workflowFieldInputs($fields, $values, true); ?>
                <label class="form-check">
                    <input class="form-check-input" type="checkbox" name="permission" value="yes" required>
                    <span class="form-check-label">I have permission to share this research and agree to the publication details above.</span>
                </label>
                <div><button class="btn btn-success" type="submit">Submit for review</button></div>
            </form>
        </section>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>

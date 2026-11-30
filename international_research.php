<?php
require_once __DIR__ . '/includes/config.php';
$page_title = 'International Research';
$directory = [];
foreach (file(__DIR__ . '/includes/research_directory.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $row) {
    if ($row[0] === '[') {
        $region = trim($row, '[]');
        $directory[$region] = [];
    } else {
        $directory[$region][] = explode('|', $row);
    }
}
$bangladesh = $directory['Bangladesh'];
unset($directory['Bangladesh']);
$count = array_sum(array_map('count', $directory));
include __DIR__ . '/includes/header.php';
?>
<main class="container py-5" id="main-content">
    <header class="rounded-4 p-4 p-md-5 mb-4 text-white" style="background:#113d35">
        <h1>International Research</h1>
        <p>Explore <?= $count ?> international organisations and a Bangladesh directory for potential research collaboration in health, education, livelihoods and development.</p>
        <a class="btn btn-light" href="research_publications.php">TMTH Publications</a>
        <a class="btn btn-outline-light" href="#bangladesh-research">Bangladesh research</a>
    </header>
    <p>These are independent organisations and potential contacts. Visit their official websites to check research interests, collaboration opportunities and eligibility.</p>
    <nav aria-label="Jump to region" class="d-flex flex-wrap gap-2 mb-4">
        <?php foreach (array_keys($directory) as $region): ?>
            <a class="btn btn-sm btn-outline-success" href="#<?= htmlspecialchars(strtolower(str_replace(' ', '-', $region))) ?>"><?= htmlspecialchars($region) ?></a>
        <?php endforeach; ?>
    </nav>
    <div class="row g-3">
        <?php foreach ($directory as $region => $organisations): ?>
            <section class="col-md-6 col-xl-4" id="<?= htmlspecialchars(strtolower(str_replace(' ', '-', $region))) ?>" style="scroll-margin-top:6rem">
                <div class="card h-100 p-4">
                    <h2 class="h4"><?= htmlspecialchars($region) ?></h2>
                    <ul class="mb-0">
                        <?php foreach ($organisations as [$name, $domain]): ?>
                            <li class="mb-1"><a href="https://<?= htmlspecialchars($domain, ENT_QUOTES) ?>"><?= htmlspecialchars($name) ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
    <section class="mt-5" id="bangladesh-research" style="scroll-margin-top:6rem">
        <h2>Bangladesh research</h2>
        <p>Local organisations, their research areas and links to explore their work.</p>
        <div class="row g-3">
            <?php foreach ($bangladesh as [$name, $domain, $focus, $link]): ?>
                <div class="col-md-6 col-xl-4">
                    <article class="card p-4 h-100">
                        <h3 class="h5"><a href="https://<?= htmlspecialchars($domain, ENT_QUOTES) ?>"><?= htmlspecialchars($name) ?></a></h3>
                        <p><?= htmlspecialchars($focus) ?></p>
                        <a href="<?= htmlspecialchars($link, ENT_QUOTES) ?>">Explore research</a>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>

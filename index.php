<?php
require_once 'includes/config.php';
require_once 'includes/accounting.php';

$page_title = 'Home';
$impactDate = accountingToday();
$impact = [];
try {
    $events = accountingEvents();
    $statement = $pdo->prepare(
        "SELECT COALESCE(SUM(CASE WHEN kind = 'donation' AND event = 'Posting' THEN movement END), 0) AS received,
                COALESCE(SUM(CASE WHEN kind = 'expense' THEN movement END), 0) AS expenses
         FROM ($events) AS ledger_events
         WHERE event_date = ? AND kind IN ('donation', 'expense')"
    );
    $statement->execute([$impactDate]);
    $impact = $statement->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('TMTH daily impact totals unavailable');
}

$runningProjects = null;
try {
    $runningProjects = (int) $pdo->query("SELECT COUNT(*) FROM campaigns WHERE status = 'active'")->fetchColumn();
} catch (PDOException $exception) {
    error_log('TMTH running project count unavailable');
}

$metrics = [
    'Donations received today' => isset($impact['received']) ? 'BDT ' . number_format((float) $impact['received'], 2) : 'Unavailable',
    'Expenses recorded today' => isset($impact['expenses']) ? 'BDT ' . number_format((float) $impact['expenses'], 2) : 'Unavailable',
    'Projects currently running' => $runningProjects !== null ? number_format($runningProjects) : 'Unavailable',
];

try {
    $campaigns = $pdo->query(
        "SELECT c.id, c.title, c.short_description, c.image, c.goal_amount, c.raised_amount,
                cat.name AS category_name
         FROM campaigns c LEFT JOIN categories cat ON cat.id = c.category_id
         WHERE c.status = 'active' ORDER BY c.featured DESC, c.created_at DESC LIMIT 6"
    )->fetchAll(PDO::FETCH_ASSOC);
    $stories = $pdo->query(
        "SELECT id, title, short_description, image FROM campaigns
         WHERE status = 'completed' ORDER BY updated_at DESC LIMIT 3"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    $campaigns = $campaigns ?? [];
    $stories = [];
    error_log('TMTH homepage campaigns unavailable');
}

include 'includes/header.php';
?>
<link rel="stylesheet" href="assets/css/home.css?v=20261130">
<main id="main-content" class="tmth-home">
    <section class="home-hero" aria-labelledby="home-title">
        <div class="container home-hero-grid">
            <div>
                <p class="home-kicker">Community-led charity in Bangladesh</p>
                <h1 id="home-title">Help families build a more secure future.</h1>
                <p class="home-intro">Support practical projects in health, education, emergency relief and livelihoods through True Man True Help.</p>
                <div class="home-actions">
                    <a class="home-button home-button-light" href="campaigns.php">Find a cause to support</a>
                    <a class="home-button home-button-outline" href="#at-a-glance">See our impact <span aria-hidden="true">↓</span></a>
                </div>
            </div>
            <img src="assets/images/slider/home-slider-1.jpg" alt="" fetchpriority="high" class="home-hero-photo">
        </div>
    </section>

    <section class="home-programme" aria-labelledby="programme-heading">
        <div class="container">
            <div class="home-programme-panel">
                <div class="home-programme-copy" lang="bn">
                    <h2 id="programme-heading">স্বল্প খরচে জিপি স্বাস্থ্যসেবা ও দক্ষতা উন্নয়ন প্রশিক্ষণ</h2>
                    <p>ট্রু ম্যান ট্রু হেল্প (TMTH) স্বল্প খরচে জিপি চিকিৎসকের পরামর্শ ও দক্ষতা উন্নয়ন প্রশিক্ষণ চালু করছে।</p>
                    <p>এই ওয়েবসাইট থেকেই আবেদন করুন। অনলাইনে আবেদন করতে অসুবিধা হলে বাড়ির কাছের কোনো কম্পিউটার বা অনলাইন সেবার দোকানে গিয়ে আবেদন ফরম পূরণে সহায়তা নিন।</p>
                    <div class="home-actions">
                        <a class="home-button home-button-light" href="programs.php?program=gp#request">জিপি সেবার আবেদন</a>
                        <a class="home-button home-button-outline" href="programs.php?program=training#request">প্রশিক্ষণের আবেদন</a>
                    </div>
                </div>
                <div class="home-programme-copy" lang="en">
                    <h2>Low-cost GP consultations and skills training</h2>
                    <p>True Man True Help (TMTH) is launching affordable GP consultations and skills development training.</p>
                    <p>Apply on this website. If you need help applying online, ask a nearby computer or online services shop to help you fill in the form.</p>
                    <div class="home-actions">
                        <a class="home-button home-button-light" href="programs.php?program=gp#request">Request a GP consultation</a>
                        <a class="home-button home-button-outline" href="programs.php?program=training#request">Apply for training</a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="at-a-glance" class="home-section home-impact" aria-labelledby="impact-heading">
        <div class="container">
            <div class="home-section-heading home-section-heading-row">
                <div>
                    <h2 id="impact-heading">At a Glance</h2>
                    <p><time datetime="<?= programEscape($impactDate) ?>"><?= programEscape(date('j F Y', strtotime($impactDate))) ?></time> · Bangladesh time</p>
                </div>
                <a class="home-text-link" href="#campaigns">View running projects</a>
            </div>
            <dl class="home-metrics">
                <?php foreach ($metrics as $label => $value): ?>
                    <div>
                        <dt><?= programEscape($label) ?></dt>
                        <dd><?= programEscape($value) ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
            <p class="home-impact-note">Donations show the amount received today. Expenses reflect posted entries and any expense reversals recorded today.</p>
        </div>
    </section>

    <section id="campaigns" class="home-section" aria-labelledby="campaign-heading">
        <div class="container">
            <div class="home-section-heading home-section-heading-row">
                <div><h2 id="campaign-heading">Causes you can support</h2><p>Choose where you’d like your donation to help.</p></div>
                <a class="home-arrow" href="campaigns.php">All campaigns <span aria-hidden="true">→</span></a>
            </div>
            <div class="home-card-grid">
                <?php foreach ($campaigns as $campaign): ?>
                    <?php
                    $raised = (float) $campaign['raised_amount'];
                    $goal = (float) $campaign['goal_amount'];
                    $percent = $goal > 0 ? max(0, min(100, (int) round(100 * $raised / $goal))) : 0;
                    ?>
                    <article class="home-card">
                        <?php if (!empty($campaign['image'])): ?>
                            <img src="<?= programEscape($campaign['image']) ?>" alt="" loading="lazy">
                        <?php endif; ?>
                        <div class="home-card-body">
                            <?php if (!empty($campaign['category_name'])): ?><p class="home-kicker"><?= programEscape($campaign['category_name']) ?></p><?php endif; ?>
                            <h3><a href="campaign.php?id=<?= (int) $campaign['id'] ?>"><?= programEscape($campaign['title']) ?></a></h3>
                            <?php if (!empty($campaign['short_description'])): ?><p><?= programEscape($campaign['short_description']) ?></p><?php endif; ?>
                            <?php if ($goal > 0): ?>
                                <progress value="<?= $percent ?>" max="100" aria-label="Campaign fundraising progress"></progress>
                                <p class="home-funding">BDT <?= number_format($raised) ?> raised of BDT <?= number_format($goal) ?></p>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php if (!$campaigns): ?><p>Browse the campaign directory for available causes.</p><?php endif; ?>
        </div>
    </section>

    <section id="our-story" class="home-section home-community" aria-labelledby="community-heading">
        <div class="container home-community-grid">
            <img src="assets/images/our-story.jpg" alt="" loading="lazy">
            <div>
                <h2 id="community-heading">Support for everyday needs</h2>
                <p>TMTH connects people in Bangladesh with community support. Explore GP appointment requests and skill development training, or contact us to learn how you can help.</p>
                <a class="home-arrow" href="programs.php">Explore GP and training <span aria-hidden="true">→</span></a>
            </div>
        </div>
    </section>

    <section class="home-section" lang="bn" aria-labelledby="tmth-story-heading">
        <div class="container">
            <div class="home-section-heading">
                <h2 id="tmth-story-heading">আমাদের শুরুর গল্প</h2>
                <p>২০০৯ সালের ১ জানুয়ারি এতিম শিশুদের জন্য একটি শীতকালীন সহায়তা উদ্যোগ দিয়ে যাত্রা শুরু করে True Man True Help (TMTH)। সেই উদ্যোগ থেকে আমাদের কাজ বিস্তৃত হয়েছে স্বাস্থ্যসেবা, শিক্ষা, জরুরি সহায়তা ও জীবিকার সুযোগ তৈরিতে।</p>
                <p>আমাদের লক্ষ্য, প্রয়োজনের সময়ে পরিবারের পাশে দাঁড়ানো এবং দাতাদের জানানো তাঁদের অনুদান কীভাবে কাজে লাগছে।</p>
            </div>
            <h3>সক্রিয় স্থায়ী সদস্যবৃন্দ</h3>
            <ul class="row row-cols-1 row-cols-md-3 g-2 list-unstyled mb-4">
                <li class="col">ইঞ্জি. আব্দুল আল মামুন</li>
                <li class="col">ডা. ফরহাদ</li>
                <li class="col">ইঞ্জি. সাদ্দাম হোসাইন বাঁধন</li>
                <li class="col">ইঞ্জি. আশিকুর রহমান</li>
                <li class="col">ডা. জাকিয়ামিন আবির — যুক্তরাজ্য</li>
                <li class="col">ইঞ্জি. মাসুদ — কানাডা</li>
                <li class="col">ডা. সোহান — যুক্তরাষ্ট্র</li>
                <li class="col">অধ্যাপক শফিকুর রহমান</li>
                <li class="col">জান্নাত জালাল — কৃষি বিশেষজ্ঞ</li>
            </ul>
            <h3>বর্তমান কার্যালয়</h3>
            <address>৩৪৭/৩, ওয়েস্ট বাউন্ডারি রোড, নারায়ণগঞ্জ।</address>
        </div>
    </section>

    <?php if ($stories): ?>
        <section id="real-impact-stories" class="home-section" aria-labelledby="stories-heading">
            <div class="container">
                <div class="home-section-heading"><h2 id="stories-heading">Stories from completed projects</h2></div>
                <div class="home-card-grid">
                    <?php foreach ($stories as $story): ?>
                        <article class="home-card">
                            <?php if (!empty($story['image'])): ?><img src="<?= programEscape($story['image']) ?>" alt="" loading="lazy"><?php endif; ?>
                            <div class="home-card-body">
                                <h3><a href="campaign.php?id=<?= (int) $story['id'] ?>"><?= programEscape($story['title']) ?></a></h3>
                                <?php if (!empty($story['short_description'])): ?><p><?= programEscape($story['short_description']) ?></p><?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    <?php endif; ?>
</main>
<?php include 'includes/footer.php'; ?>

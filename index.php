<?php
require_once 'includes/config.php';
require_once 'includes/accounting.php';
require_once __DIR__ . '/includes/campaign_cover.php';

$page_title = 'Home';
try {
    $impact = accountingImpact($pdo);
} catch (PDOException $exception) {
    $impact = [];
    error_log('TMTH impact figures unavailable');
}

$hasDonations = isset($impact['received']);
$metrics = [
    'Donations received' => $hasDonations ? 'BDT ' . number_format((float) $impact['received'], 2) : 'Coming soon',
    'Unique donors' => $hasDonations ? number_format((int) $impact['donors']) : 'Coming soon',
    'Completed activities' => !empty($impact['activities']) ? number_format((int) $impact['activities']) : 'Coming soon',
];

try {
    $campaigns = $pdo->query(
        "SELECT c.id, c.title, c.short_description, c.image, c.goal_amount, c.raised_amount,
                cat.name AS category_name
         FROM campaigns c LEFT JOIN categories cat ON cat.id = c.category_id
         WHERE c.status = 'active' ORDER BY c.featured DESC, c.created_at DESC LIMIT 6"
    )->fetchAll(PDO::FETCH_ASSOC);
    $stories = $pdo->query(
        "SELECT c.id, c.title, c.short_description, c.image, cat.name AS category_name
         FROM campaigns c LEFT JOIN categories cat ON cat.id = c.category_id
         WHERE c.status = 'completed' ORDER BY c.updated_at DESC LIMIT 3"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    $campaigns = $campaigns ?? [];
    $stories = [];
    error_log('TMTH homepage campaigns unavailable');
}

$newApplicantStories = [];
try {
    $newApplicantStories = $pdo->query("SELECT id, display_name, summary, published_at
        FROM tmth_applicant_stories
        WHERE status = 'approved' AND published_at IS NOT NULL
        ORDER BY published_at DESC, id DESC LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    error_log('TMTH homepage applicant stories unavailable');
}

include 'includes/header.php';
?>
<link rel="stylesheet" href="assets/css/home.css?v=20261205">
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
                    <a class="home-button home-button-outline" href="#tmth-film"><span aria-hidden="true">▶</span> Watch video · <span lang="bn">ভিডিও দেখুন</span></a>
                </div>
            </div>
            <figure class="m-0">
                <img src="assets/images/tmth-community-support.webp" width="900" height="600" alt="Hands packing a food bag beside school supplies" fetchpriority="high" decoding="async" class="home-hero-photo">
                <figcaption class="small text-white-50 mt-2">Illustrative image</figcaption>
            </figure>
        </div>
    </section>

    <section id="tmth-film" class="home-section" aria-labelledby="film-heading">
        <div class="container">
            <div class="row align-items-center justify-content-center g-4">
                <div class="col-md-6">
                    <p class="fw-bold mb-2">1 min 24 sec · বাংলা · English subtitles</p>
                    <h2 id="film-heading">How to use TMTH</h2>
                    <p lang="bn">আর্থিক সহায়তা, চিকিৎসকের পরামর্শ বা প্রশিক্ষণের জন্য কীভাবে আবেদন করবেন এবং পছন্দের প্রকল্পে অনুদান দেবেন, ভিডিওতে দেখুন।</p>
                    <p>Learn how to request financial help or a GP consultation, apply for skills training or support a project.</p>
                    <a class="home-button home-button-light" href="assets/video/TMTH-Film.mp4" download="TMTH-Film.mp4">
                        Download video · <span lang="bn">ডাউনলোড</span>
                    </a>
                    <p class="small mt-2 mb-0">MP4 · 11.7 MB</p>
                </div>
                <div class="col-md-5 text-center">
                    <video controls playsinline preload="none" poster="assets/video/tmth.jpg"
                           width="720" height="1280" aria-labelledby="film-heading"
                           class="rounded-4 shadow-sm" style="width:min(100%, 320px, 40vh);height:auto">
                        <source src="assets/video/TMTH-Film.mp4" type="video/mp4">
                        <a href="assets/video/TMTH-Film.mp4">Open the TMTH video</a>
                    </video>
                </div>
            </div>
        </div>
    </section>

    <?php if ($newApplicantStories): ?>
        <section class="home-section" aria-labelledby="new-applicant-heading">
            <div class="container">
                <div class="home-section-heading home-section-heading-row">
                    <div><h2 id="new-applicant-heading">New Applicants</h2><p>Applicant stories shared with permission and reviewed by TMTH.</p></div>
                    <a class="home-arrow" href="new_applicants.php">View all stories <span aria-hidden="true">→</span></a>
                </div>
                <div class="home-card-grid">
                    <?php foreach ($newApplicantStories as $applicantStory): ?>
                        <article class="home-card">
                            <div class="home-card-body">
                                <p class="home-kicker"><?= programEscape(date('F j, Y', strtotime($applicantStory['published_at']))) ?></p>
                                <h3><?= programEscape($applicantStory['display_name'] ?: 'TMTH applicant') ?></h3>
                                <p><?= programEscape((function_exists('mb_strimwidth') ? mb_strimwidth((string) $applicantStory['summary'], 0, 220, '…', 'UTF-8') : substr((string) $applicantStory['summary'], 0, 217) . '…')) ?></p>
                                <a class="home-arrow" href="new_applicants.php">Read story <span aria-hidden="true">→</span></a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    <?php endif; ?>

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
            <div class="home-section-heading">
                <h2 id="impact-heading">At a Glance</h2>
                <p>Thank you for making this work possible.</p>
            </div>
            <div class="home-impact-grid">
                <div class="home-goal">
                    <p class="home-kicker">Our project goal</p>
                    <strong>1,000</strong>
                    <p>We aim to deliver 1,000 projects. We’ll share progress updates soon.</p>
                </div>
                <dl class="home-metrics">
                    <?php foreach ($metrics as $label => $value): ?>
                        <div>
                            <dt><?= programEscape($label) ?></dt>
                            <dd><?= programEscape($value) ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            </div>
            <p class="home-impact-note">
                <?php if ($hasDonations): ?>
                    Verified donations recorded since <?= programEscape($impact['donation_start']) ?>.
                <?php else: ?>
                    Donation and donor totals will appear as verified records are added.
                <?php endif; ?>
                <?php if (!empty($impact['activity_start'])): ?>
                    Activity records begin <?= programEscape($impact['activity_start']) ?>.
                <?php endif; ?>
            </p>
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
                        <?php
                        [$cover, $illustration] = tmthCampaignCover($campaign);
                        $campaignId = (int) $campaign['id'];
                        $featuredCover = match ($campaignId) {
                            9 => 'assets/images/home-causes/medicine.webp',
                            5 => 'assets/images/home-causes/books.webp',
                            13 => 'assets/images/campaign-fallbacks/water.webp',
                            14 => 'assets/images/campaign-fallbacks/sewing.webp',
                            15 => 'assets/images/campaign-fallbacks/livelihood.webp',
                            default => preg_match('/environment|পরিবেশ/iu', (string) ($campaign['category_name'] ?? ''))
                                ? 'assets/images/home-causes/environment.webp' : null,
                        };
                        $forceFeaturedImage = in_array($campaignId, [5, 9], true);
                        if ($featuredCover !== null
                            && ($illustration || $forceFeaturedImage)
                            && is_file(__DIR__ . '/' . $featuredCover)) {
                            $cover = $featuredCover;
                            $illustration = true;
                        }
                        ?>
                        <img src="<?= programEscape($cover) ?>" alt="" loading="lazy" decoding="async">
                        <?php if ($illustration): ?><p class="small px-3 pt-2 mb-0">Illustrative image</p><?php endif; ?>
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
                            <?php [$cover, $illustration] = tmthCampaignCover($story); ?>
                            <img src="<?= programEscape($cover) ?>" alt="" loading="lazy" decoding="async">
                            <?php if ($illustration): ?><p class="small px-3 pt-2 mb-0">Illustrative image</p><?php endif; ?>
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

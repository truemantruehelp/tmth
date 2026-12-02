<?php
require_once __DIR__ . '/includes/config.php';

$page_title = 'চার দেশে জিপি ও প্রাথমিক স্বাস্থ্যসেবা';
$guides = [
    [
        'id' => 'uk', 'country' => 'যুক্তরাজ্য', 'system' => 'জিপি প্র্যাকটিস ও NHS',
        'intro' => 'ইংল্যান্ডের NHS ব্যবস্থাকে মূল উদাহরণ হিসেবে দেখানো হয়েছে। স্কটল্যান্ড, ওয়েলস ও উত্তর আয়ারল্যান্ডে নিবন্ধন ও অনলাইন সেবার জন্য নিজস্ব নির্দেশিকা রয়েছে।',
        'steps' => [
            ['নিবন্ধন', 'পোস্টকোড দিয়ে কাছের জিপি প্র্যাকটিস খুঁজুন। ইংল্যান্ডে নিবন্ধন বিনা মূল্যে করা যায়। প্র্যাকটিস অনলাইন বা কাগজের ফর্ম দিতে পারে।'],
            ['অ্যাপয়েন্টমেন্টের অনুরোধ', 'ফোন, প্র্যাকটিসের ওয়েবসাইট বা সুবিধা থাকলে NHS App ব্যবহার করুন। কী সমস্যা ও কতদিন ধরে হচ্ছে জানালে দলটি উপযুক্ত সময় ও স্বাস্থ্যকর্মী ঠিক করতে পারে।'],
            ['পরামর্শ', 'প্রয়োজন অনুযায়ী জিপি, নার্স বা অন্য স্বাস্থ্যকর্মী ফোনে, অনলাইনে বা সরাসরি পরামর্শ দেন। চিকিৎসক ইতিহাস ও বর্তমান ওষুধ দেখে প্রয়োজন হলে পরীক্ষা করেন।'],
            ['পরীক্ষা ও রেফারেল', 'পরামর্শে ওষুধ, পরীক্ষা বা পরবর্তী পর্যবেক্ষণের পরিকল্পনা হতে পারে। হাসপাতালের বিশেষজ্ঞ প্রয়োজন হলে NHS-এ সাধারণত প্রাথমিক সেবার মাধ্যমে রেফারেল করা হয়।'],
            ['ফলাফল ও ফলোআপ', 'ফল কখন এবং কীভাবে পাবেন, পরবর্তী যোগাযোগ কার সঙ্গে হবে, ওষুধের পুনরায় প্রেসক্রিপশন লাগলে কীভাবে চাইবেন, তা প্র্যাকটিসের কাছে জেনে নিন।'],
        ],
        'links' => [
            'ইংল্যান্ড · জিপি খুঁজুন ও নিবন্ধন করুন' => 'https://www.nhs.uk/nhs-services/gps/how-to-register-with-a-gp-surgery/',
            'NHS · অ্যাপয়েন্টমেন্টের নিয়ম' => 'https://www.nhs.uk/nhs-services/gps/gp-appointments-and-bookings/',
            'NHS · বিশেষজ্ঞের কাছে রেফারেল' => 'https://www.nhs.uk/nhs-services/hospitals/referrals-for-specialist-care/',
            'স্কটল্যান্ড · NHS inform' => 'https://www.nhsinform.scot/care-support-and-rights/nhs-services/doctors/registering-with-a-gp-practice',
            'ওয়েলস · কাছের NHS জিপি প্র্যাকটিস' => 'https://nwssp.nhs.wales/contact-us/services-we-provide-a-z/registering-with-a-gp-and-other-patient-queries-within-nhs-wales/practices-that-operate-in-your-area/',
            'উত্তর আয়ারল্যান্ড · nidirect জিপি নির্দেশিকা' => 'https://www.nidirect.gov.uk/articles/your-local-doctor-gp',
        ],
    ],
    [
        'id' => 'usa', 'country' => 'যুক্তরাষ্ট্র', 'system' => 'প্রাইমারি কেয়ার প্রোভাইডার (PCP)',
        'intro' => 'প্রাথমিক সেবাদাতা একজন ফ্যামিলি ডাক্তার বা অন্য যোগ্য স্বাস্থ্যকর্মী হতে পারেন। কোন ক্লিনিক বীমার আওতায় আছে, রোগীর কত খরচ হবে এবং রেফারেল লাগবে কি না, তা পরিকল্পনা অনুযায়ী বদলায়।',
        'steps' => [
            ['সেবাদাতা বাছাই', 'বীমা থাকলে তার নেটওয়ার্ক তালিকা দেখুন। নতুন রোগী নিচ্ছে এবং আপনার পরিকল্পনা গ্রহণ করে কি না ক্লিনিকে নিশ্চিত করুন।'],
            ['অ্যাপয়েন্টমেন্ট ও খরচ', 'ক্লিনিকে ফোন করুন বা পোর্টাল ব্যবহার করুন। সম্ভাব্য কো-পে, অর্থাৎ প্রতি ভিজিটে রোগীর নির্ধারিত অংশ, বা নিজ খরচের মূল্য জেনে নিন।'],
            ['প্রাথমিক পরামর্শ', 'সেবাদাতা সাধারণ অসুস্থতা, প্রতিরোধমূলক সেবা, টিকা বা দীর্ঘমেয়াদি রোগের ফলোআপ নিয়ে পরিকল্পনা করেন। ওষুধ ও অ্যালার্জির তালিকা সঙ্গে রাখুন।'],
            ['বিশেষজ্ঞের ব্যবস্থা', 'অনেক HMO পরিকল্পনায় বিশেষজ্ঞের জন্য PCP রেফারেল প্রয়োজন। বিশেষজ্ঞ এবং পরীক্ষা কেন্দ্র নেটওয়ার্কভুক্ত কি না বীমা প্রতিষ্ঠানের কাছে দেখুন।'],
            ['ফলোআপ', 'ফলাফল, প্রেসক্রিপশন ও পরের ভিজিটের জন্য ক্লিনিকের নির্দেশিকা অনুসরণ করুন। বীমা না থাকলে কাছের HRSA-সমর্থিত স্বাস্থ্যকেন্দ্র খুঁজুন, যেখানে আয়ের ভিত্তিতে ফি কমতে পারে।'],
        ],
        'links' => [
            'HealthCare.gov · প্রাথমিক চিকিৎসা নেওয়া' => 'https://www.healthcare.gov/using-marketplace-coverage/getting-medical-care/',
            'HealthCare.gov · রেফারেলের নিয়ম' => 'https://www.healthcare.gov/glossary/referral/',
            'HRSA · কাছের স্বাস্থ্যকেন্দ্র খুঁজুন' => 'https://findahealthcenter.hrsa.gov/',
            'HRSA · সাশ্রয়ী স্বাস্থ্যসেবা' => 'https://www.hrsa.gov/get-health-care',
        ],
    ],
    [
        'id' => 'canada', 'country' => 'কানাডা', 'system' => 'ফ্যামিলি ডাক্তার, নার্স প্র্যাকটিশনার বা প্রাথমিক সেবা দল',
        'intro' => 'যোগ্য বাসিন্দাদের জনস্বাস্থ্যবীমা প্রদেশ বা টেরিটরি পরিচালনা করে। স্বাস্থ্যকার্ড, কভারেজ এবং নিয়মিত সেবাদাতা খোঁজার প্রক্রিয়া এলাকা অনুযায়ী ভিন্ন।',
        'steps' => [
            ['স্থানীয় স্বাস্থ্যবীমা', 'নিজ প্রদেশ বা টেরিটরিতে কভারেজের যোগ্যতা ও স্বাস্থ্যকার্ডের নিয়ম দেখুন। ক্লিনিকে বুকিংয়ের সময় কার্ড লাগবে কি না জেনে নিন।'],
            ['নিয়মিত সেবাদাতা খোঁজা', 'নতুন রোগী নিচ্ছে এমন ফ্যামিলি ডাক্তার, নার্স প্র্যাকটিশনার বা দল খুঁজুন। যেখানে আছে, প্রাদেশিক মিলিয়ে দেওয়ার সেবা বা অপেক্ষমাণ তালিকায় নিবন্ধন করুন।'],
            ['অপেক্ষার সময় সেবা', 'নিয়মিত সেবাদাতা না পাওয়া পর্যন্ত স্থানীয় ওয়াক-ইন ক্লিনিক বা প্রাথমিক সেবাকেন্দ্রের সুযোগ দেখুন। বিসি ও কেবেকের মতো অঞ্চলে আলাদা পথ রয়েছে।'],
            ['পরামর্শ ও রেফারেল', 'সেবাদাতা উপসর্গ ও চিকিৎসার ইতিহাস পর্যালোচনা করেন। প্রয়োজনে পরীক্ষা, প্রেসক্রিপশন বা বিশেষজ্ঞের কাছে রেফারেলের ব্যবস্থা করেন।'],
            ['ফলাফল ও পরের যোগাযোগ', 'ফলাফল কার কাছে যাবে ও কে জানাবেন তা নিশ্চিত করুন, বিশেষ করে অস্থায়ী ক্লিনিকে দেখা হলে। প্রয়োজনে পরের অ্যাপয়েন্টমেন্ট ঠিক করুন।'],
        ],
        'links' => [
            'Canada.ca · প্রাথমিক সেবা' => 'https://www.canada.ca/en/health-canada/services/health-care-system/primary-care.html',
            'Canada.ca · প্রাদেশিক ও টেরিটরির কভারেজ' => 'https://www.canada.ca/en/health-canada/services/canada-health-care-system.html',
            'অন্টারিও · Health Care Connect' => 'https://www.ontario.ca/page/health-care-connect-find-family-doctor-or-nurse-practitioner',
            'ব্রিটিশ কলাম্বিয়া · Health Connect Registry' => 'https://www.healthlinkbc.ca/find-care/health-connect-registry',
            'কেবেক · ফ্যামিলি ডাক্তার নিবন্ধন' => 'https://www.quebec.ca/en/health/finding-a-resource/registering-with-a-family-doctor',
        ],
    ],
    [
        'id' => 'australia', 'country' => 'অস্ট্রেলিয়া', 'system' => 'জিপি ক্লিনিক ও Medicare',
        'intro' => 'জিপি দেখাতে রেফারেল লাগে না। Medicare-এর যোগ্যতা ও ক্লিনিকের বিলিংয়ের ওপর রোগীর খরচ নির্ভর করে।',
        'steps' => [
            ['ক্লিনিক বাছাই', 'healthdirect দিয়ে কাছের জিপি খুঁজুন। নতুন রোগী নেয় কি না এবং সামনাসামনি বা টেলিহেলথ অ্যাপয়েন্টমেন্ট পাওয়া যায় কি না জেনে নিন।'],
            ['বুকিং ও ফি', 'Medicare কার্ড থাকলে সঙ্গে নিন। ক্লিনিক আপনার ভিজিটটি bulk bill করলে ওই সেবার জন্য আলাদা ফি লাগে না। অন্যথায় রিবেটের পর নিজের অংশ বা পুরো ফি দিতে হতে পারে।'],
            ['জিপি পরামর্শ', 'জিপি সাধারণ স্বাস্থ্যসমস্যা, প্রতিরোধমূলক সেবা ও দীর্ঘমেয়াদি রোগ নিয়ে পরামর্শ দেন। প্রয়োজন হলে পরীক্ষা বা প্রেসক্রিপশন দেন।'],
            ['বিশেষজ্ঞের কাছে যাওয়া', 'বিশেষজ্ঞের চিকিৎসার জন্য Medicare সুবিধা পেতে সাধারণত বৈধ রেফারেল লাগে। জিপির সঙ্গে রেফারেলের উদ্দেশ্য এবং বিশেষজ্ঞের ক্লিনিকের সঙ্গে ফি নিয়ে কথা বলুন।'],
            ['ফলাফল এবং ফলোআপ', 'পরীক্ষার ফল কে জানাবেন ও পরের ভিজিট কবে তা নিশ্চিত করুন। ক্লিনিক বন্ধ থাকলে তাদের পরবর্তী সময়ের সেবা বা healthdirect-এর স্থানীয় বিকল্প দেখুন।'],
        ],
        'links' => [
            'healthdirect · জিপির ভূমিকা' => 'https://www.healthdirect.gov.au/healthcare-and-services/roles-and-specialties/the-role-of-a-gp',
            'healthdirect · সেবাকেন্দ্র খুঁজুন' => 'https://www.healthdirect.gov.au/australian-health-services',
            'Services Australia · bulk billing' => 'https://www.servicesaustralia.gov.au/bulk-billing?context=60092',
            'Services Australia · বিশেষজ্ঞের রেফারেল' => 'https://www.servicesaustralia.gov.au/referrals-for-specialist-treatment?context=20',
        ],
    ],
];
$icons = ['fa-search', 'fa-calendar-check', 'fa-stethoscope', 'fa-file-medical', 'fa-clipboard-check'];
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
include __DIR__ . '/includes/header.php';
?>
<style>
    .gp-world .gp-hero { background: #ecf6f1; color: #153c31; border-radius: 1.25rem; }
    .gp-world h1, .gp-world h2, .gp-world h3 { color: #153c31; }
    .gp-world .gp-guide { scroll-margin-top: 7rem; }
    .gp-world .gp-flow { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: .75rem; padding-left: 0; list-style: none; }
    .gp-world .gp-flow li { background: #f4faf7; border: 1px solid #cfe1d8; border-radius: .8rem; padding: 1rem; }
    .gp-world .gp-flow i { display: block; color: #18694f; font-size: 1.25rem; margin-bottom: .6rem; }
    @media (max-width: 991px) { .gp-world .gp-flow { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 575px) { .gp-world .gp-flow { grid-template-columns: 1fr; } }
</style>
<main class="gp-world container py-5" lang="bn">
    <header class="gp-hero p-4 p-lg-5 mb-4">
        <div class="row align-items-center g-4">
            <div class="col-lg-7">
                <h1>চার দেশে জিপি ও প্রাথমিক স্বাস্থ্যসেবা</h1>
                <p class="mb-2">যুক্তরাজ্য, যুক্তরাষ্ট্র, কানাডা এবং অস্ট্রেলিয়ায় প্রথম অ্যাপয়েন্টমেন্ট থেকে পরীক্ষা, বিশেষজ্ঞের রেফারেল এবং ফলোআপ পর্যন্ত কীভাবে এগোবেন।</p>
                <p class="mb-0">জিপি বা ফ্যামিলি ডাক্তার সাধারণ স্বাস্থ্যসমস্যা ও দীর্ঘমেয়াদি চিকিৎসার প্রথম যোগাযোগ হতে পারেন। জীবন-সংশয়ী জরুরি অবস্থায় স্থানীয় জরুরি সেবায় যোগাযোগ করুন।</p>
            </div>
            <figure class="col-lg-5 mb-0">
                <img class="img-fluid rounded" referrerpolicy="no-referrer" width="2011" height="1219"
                     src="https://upload.wikimedia.org/wikipedia/commons/d/db/Doctor_Patient_%28NIH_BioArt_130%29.png"
                     alt="চিকিৎসক ও রোগী বসে স্বাস্থ্যসংক্রান্ত তথ্য নিয়ে আলোচনা করছেন">
                <figcaption class="small mt-2">পরামর্শের চিত্র · <a href="https://commons.wikimedia.org/wiki/File:Doctor_Patient_(NIH_BioArt_130).png">Ryan Kissinger, NIAID</a></figcaption>
            </figure>
        </div>
    </header>
    <nav class="d-flex flex-wrap gap-2 mb-4" aria-label="দেশ অনুযায়ী স্বাস্থ্যসেবা">
        <?php foreach ($guides as $guide): ?>
            <a class="btn btn-outline-success" href="#<?= $escape($guide['id']) ?>"><?= $escape($guide['country']) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php foreach ($guides as $guide): ?>
        <section class="gp-guide border rounded-4 p-3 p-lg-4 mb-4" id="<?= $escape($guide['id']) ?>"
                 aria-labelledby="<?= $escape($guide['id']) ?>-heading">
            <h2 id="<?= $escape($guide['id']) ?>-heading"><?= $escape($guide['country']) ?></h2>
            <p class="fw-semibold"><?= $escape($guide['system']) ?></p>
            <p><?= $escape($guide['intro']) ?></p>
            <ol class="gp-flow" role="list">
                <?php foreach ($guide['steps'] as $index => [$heading, $detail]): ?>
                    <li>
                        <i class="fas <?= $escape($icons[$index]) ?>" aria-hidden="true"></i>
                        <h3 class="h6"><?= $escape($heading) ?></h3>
                        <p class="small mb-0"><?= $escape($detail) ?></p>
                    </li>
                <?php endforeach; ?>
            </ol>
            <h3 class="h6">সরকারি ও স্বাস্থ্যসেবার ওয়েবসাইট</h3>
            <ul class="mb-0">
                <?php foreach ($guide['links'] as $label => $url): ?>
                    <li><a href="<?= $escape($url) ?>"><?= $escape($label) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endforeach; ?>
    <aside class="bg-light rounded-4 p-4" aria-labelledby="gp-prepare">
        <h2 id="gp-prepare" class="h5">জিপির সঙ্গে কথা বলার আগে</h2>
        <p>উপসর্গ কবে শুরু হয়েছে, চলতি ওষুধ ও অ্যালার্জি, পুরোনো পরীক্ষার রিপোর্ট, এবং আপনার প্রশ্নগুলো লিখে নিন। দোভাষী প্রয়োজন হলে বুকিংয়ের সময় জানান। পরামর্শ শেষে পরীক্ষার ফল ও ফলোআপের দায়িত্ব কার, তা নিশ্চিত করুন।</p>
        <p class="mb-0"><a href="programs.php?program=gp#request">বাংলাদেশে TMTH জিপি সেবার আবেদন</a></p>
    </aside>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>

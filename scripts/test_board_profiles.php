<?php
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../includes/board_profiles.php';
$today = '2026-05-15';
$member = ['appointed_on' => '2024-01-01', 'ended_on' => null];
$sample = ['phone' => '+880 1712345678', 'email' => 'member@example.org',
    'local_name' => 'সদস্য', 'review' => '2027-01-01', 'declaration_date' => '2026-01-01'];
$standard = [];
foreach (boardSections() as $fields) {
    foreach ($fields as $key => [$label, $type, $baseline, $print]) {
        if ($baseline) $sample[$key] ??= 'Example';
        if ($print) $standard[] = $key;
    }
}
if ($standard !== ['local_name','occupation','education','experience','duties','term']) throw new Exception('Print defaults');
$data = boardProfileData($sample, $today);
if (boardIssues($member, $data, $today) || $data['local_name'] !== 'সদস্য') throw new Exception('Complete record');
$data['review'] = $today;
$data['pending'] = 'Letter';
$data['email'] = null;
$member['ended_on'] = $today;
if (count(boardIssues($member, $data, $today)) !== 4) throw new Exception('Review flags');
foreach ([['birth_date'=>'2024-02-31'],['email'=>'bad'],['phone'=>'123'],['cv'=>[]],
    ['declaration_date'=>'2029-01-01'],['duties'=>str_repeat('a',1001)]] as $bad) {
    try { boardProfileData($bad, $today); }
    catch (InvalidArgumentException $expected) { continue; }
    throw new Exception('Invalid data accepted');
}
echo "Board profile checks passed\n";

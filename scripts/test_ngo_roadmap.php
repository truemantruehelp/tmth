<?php
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../includes/ngo_roadmap.php';
$keys = [];
foreach (ngoStages() as [, , $tasks]) {
    foreach ($tasks as $key => $name) {
        if (isset($keys[$key])) throw new Exception('Duplicate task');
        $keys[$key] = true;
    }
}
if (ngoStatus(['state'=>'done','review_on'=>'2026-01-05'],'2026-01-05') !== 'Review due') throw new Exception('Due date');
if (ngoStatus(['state'=>'done'],'2026-01-05') !== 'Reviewed') throw new Exception('Review state');
foreach (['', 'hello', str_repeat('x',2097153), '%PDF-1.4'] as $invalid) {
    try { ngoFileType($invalid); }
    catch (InvalidArgumentException $e) { continue; }
    throw new Exception('Invalid file accepted');
}
echo "Roadmap checks passed\n";

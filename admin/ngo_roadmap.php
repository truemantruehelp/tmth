<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/ngo_roadmap.php';
require_once __DIR__ . '/../includes/program_access.php';
header('Cache-Control: private, no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
if (!isAdmin()) {
    http_response_code(403);
    exit('Administrator access required.');
}
$actor = (int) $_SESSION['user_id'];
$token = $_SESSION['ngo_token'][$actor] ??= bin2hex(random_bytes(32));
$stages = ngoStages();
$today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
$error = '';
try {
    if (isset($_GET['file'])) {
        $q = $pdo->prepare('SELECT extension,contents FROM tmth_ngo_files WHERE id=?');
        $q->execute([filter_input(INPUT_GET, 'file', FILTER_VALIDATE_INT) ?: 0]);
        $doc = $q->fetch(PDO::FETCH_ASSOC);
        if (!$doc || !in_array($doc['extension'], ['pdf','jpg','png'], true)) {
            http_response_code(404);
            exit('Document unavailable.');
        }
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="tmth-' . (int) $_GET['file'] . '.' . $doc['extension'] . '"');
        echo $doc['contents'];
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!is_string($_POST['token'] ?? null) || !hash_equals($token, $_POST['token'])) {
            http_response_code(403);
            exit('Reload the form and check that the upload fits the server limit.');
        }
        $step = filter_input(INPUT_POST, 'step', FILTER_VALIDATE_INT);
        $task = $_POST['task'] ?? null;
        if (!is_string($task) || !isset($stages[$step][2][$task])) {
            http_response_code(400);
            exit('Unknown item.');
        }
        try {
            $upload = $_FILES['document'] ?? [];
            $bytes = null;
            if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                if ($upload['error'] !== UPLOAD_ERR_OK || $upload['size'] > 2097152 || !is_uploaded_file($upload['tmp_name'])) {
                    throw new InvalidArgumentException('Upload failed. Choose a file up to 2 MiB.');
                }
                $bytes = file_get_contents($upload['tmp_name']);
                if ($bytes === false) throw new InvalidArgumentException('Could not read this upload.');
            }
            ngoSave($pdo, $task, $actor, $_POST, $bytes);
            $_SESSION['ngo_saved'] = $task;
            redirect("ngo_roadmap.php?step=$step#$task");
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
            $failed = $task;
        }
    }
    $records = $pdo->query('SELECT * FROM tmth_ngo_steps')->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    $files = $pdo->query('SELECT task,id,label,uploaded_at,uploaded_by FROM tmth_ngo_files ORDER BY id DESC')->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    http_response_code(503);
    exit('Roadmap unavailable. Reload and check the database migration and upload limits.');
}
$counts = [];
$next = null;
$due = 0;
foreach ($stages as $n => [, , $tasks]) {
    $counts[$n] = 0;
    foreach ($tasks as $key => $label) {
        $status = ngoStatus($records[$key] ?? [], $today);
        if (in_array($status, ['Reviewed','Not applicable'], true)) $counts[$n]++;
        else $next ??= [$n,$key,$label];
        if ($status === 'Review due') $due++;
    }
}
$step = $step ?? filter_input(INPUT_GET, 'step', FILTER_VALIDATE_INT);
if (!isset($stages[$step])) $step = $next[0] ?? 1;
$savedTask = $_SESSION['ngo_saved'] ?? '';
unset($_SESSION['ngo_saved']);
$page_title = 'NGO Roadmap';
include __DIR__ . '/header.php';
?>
<style>
.ngo{max-width:1120px;margin:auto;padding:1rem}
.ngo .route{display:grid;grid-template-columns:repeat(auto-fit,minmax(155px,1fr));gap:.6rem;margin:1rem 0}
.ngo .route a{background:white;border:1px solid #b7cccf;padding:.85rem;border-radius:.7rem;color:#164259;text-decoration:none}
.ngo .route a[aria-current]{border:2px solid #087367;background:#e5f7f2}
.ngo progress{display:block;width:100%;height:.65rem;accent-color:#087367;margin-top:.5rem}
.ngo details{background:white;border:1px solid #cbd9df;border-radius:.75rem;margin:.7rem 0;padding:1rem;scroll-margin-top:90px}
.ngo summary{font-weight:600;overflow-wrap:anywhere}
.ngo .badge{float:right;margin:.2rem}
.ngo a{overflow-wrap:anywhere}
</style>
<div class="ngo">
<p class="text-uppercase small fw-bold text-success">TMTH · Administration</p>
<h1 class="h2">NGO Roadmap</h1>
<p>Track preparation from Narayanganj to international work. Confirm requirements with each authority. Reviewed and inapplicable items count toward progress. Only the authorities can grant approval.</p>
<div class="d-flex flex-wrap gap-3 mb-3">
<a href="board_committee.php">Board Committee</a><a href="accounting.php">Accounting</a><a href="funding.php">Funding opportunities</a>
</div>
<div class="alert alert-info">
<strong><?= $due ?> due for review</strong> ·
<?php if ($next): ?><a href="?step=<?= $next[0] ?>#<?= $next[1] ?>">Next open item — <?= programEscape($next[2]) ?></a>
<?php else: ?>All items addressed.<?php endif; ?>
</div>
<nav class="route" aria-label="Roadmap stages">
<?php foreach ($stages as $n => [$name, , $tasks]): ?>
<a href="?step=<?= $n ?>" <?= $n === $step ? 'aria-current="step"' : '' ?>>
<small>Step <?= $n ?> · <?= $counts[$n] ?>/<?= count($tasks) ?></small><br>
<strong><?= programEscape($name) ?></strong>
<progress value="<?= $counts[$n] ?>" max="<?= count($tasks) ?>"></progress></a>
<?php endforeach; ?>
</nav>
<h2 class="h4"><?= $step ?>. <?= programEscape($stages[$step][0]) ?></h2>
<p><?= programEscape($stages[$step][1]) ?></p>
<p class="small">All administrators can download these files. Upload redacted copies only. Exclude identity scans, signatures, account numbers and patient information.</p>
<?php if ($error): ?><div role="alert" class="alert alert-danger"><?= programEscape($error) ?> Select your file again before saving.</div><?php endif; ?>
<?php foreach ($stages[$step][2] as $key => $label):
    $row = $records[$key] ?? [];
    $status = ngoStatus($row, $today);
    $editing = ($failed ?? '') === $key;
    $values = $editing ? array_filter($_POST, 'is_string') : $row;
    $open = $editing || $savedTask === $key || ($next[1] ?? '') === $key;
?>
<details id="<?= $key ?>" <?= $open ? 'open' : '' ?>>
<summary><span class="badge bg-<?= $status === 'Review due' ? 'danger' : ($status === 'Reviewed' ? 'success' : 'secondary') ?>"><?= $status ?></span>
<?= programEscape($label) ?> · <?= count($files[$key] ?? []) ?> files</summary>
<?php if ($savedTask === $key): ?><p role="status" class="text-success mt-2">Saved successfully.</p><?php endif; ?>
<?php if ($row): ?><p class="small mt-2">Updated <?= programEscape($row['updated_at']) ?> by admin #<?= (int) $row['updated_by'] ?></p><?php endif; ?>
<?php foreach ($files[$key] ?? [] as $file): ?>
<p><a href="?file=<?= (int) $file['id'] ?>">Download <?= programEscape($file['label']) ?></a>
<small> · <?= programEscape($file['uploaded_at']) ?> · admin #<?= (int) $file['uploaded_by'] ?></small></p>
<?php endforeach; ?>
<form class="row g-3 mt-1" method="post" enctype="multipart/form-data">
<input type="hidden" name="token" value="<?= $token ?>">
<input type="hidden" name="task" value="<?= $key ?>">
<input type="hidden" name="step" value="<?= $step ?>">
<input type="hidden" name="revision" value="<?= (int) ($row['revision'] ?? 0) ?>">
<label class="col-md-6">Add document (PDF, JPG or PNG up to 2 MiB)
<input type="file" class="form-control" name="document" accept=".pdf,.jpeg,.jpg,.png"></label>
<label class="col-md-6">Document title (required for uploads)
<input class="form-control" maxlength="120" name="label" value="<?= $editing ? programEscape($values['label'] ?? '') : '' ?>"></label>
<label class="col-md-6">Status<select class="form-select" name="state">
<?php foreach (['open'=>'In progress','done'=>'Reviewed with evidence','skip'=>'Not applicable — explain below'] as $code => $text): ?>
<option value="<?= $code ?>" <?= ($values['state'] ?? 'open') === $code ? 'selected' : '' ?>><?= $text ?></option>
<?php endforeach; ?></select></label>
<label class="col-md-6">Next review or renewal<input type="date" name="review_on" class="form-control" value="<?= programEscape($values['review_on'] ?? '') ?>"></label>
<label>Notes and next action<textarea name="note" maxlength="800" class="form-control"><?= programEscape($values['note'] ?? '') ?></textarea></label>
<div><button class="btn btn-success">Save item</button></div>
</form></details>
<?php endforeach; ?>
<?php if ($step < count($stages)): ?><a class="btn btn-outline-primary mt-2" href="?step=<?= $step + 1 ?>">Next stage →</a><?php endif; ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>

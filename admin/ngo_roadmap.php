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
<?php
$total = array_sum(array_map(static function ($stage) { return count($stage[2]); }, $stages));
$addressed = array_sum($counts);
$percent = (int) round(100 * $addressed / $total);
$icons = [1=>'landmark','users','chart-line','map-location-dot','handshake','globe'];
?>
<style>
.ngo{max-width:1140px;margin:auto;padding:10px;color:#142b43;--teal:#066a60}
.ngo .overview{background:linear-gradient(115deg,#142c48 15%,#115456 100%);color:white;padding:clamp(18px,3vw,34px);border-radius:20px;display:flex;gap:16px;align-items:center;justify-content:space-between}
.ngo .eyebrow{font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.12em;color:#90f2da}
.ngo h1{font-weight:700;letter-spacing:-.03em;margin:6px 0 12px;font-size:clamp(1.6rem,3vw,2.2rem)}
.ngo .overview a{color:white;text-underline-offset:4px}
.ngo .meter{display:grid;justify-items:center;gap:8px;font-size:.82rem;white-space:nowrap}
.ngo .ring{display:grid;place-items:center;width:88px;aspect-ratio:1;border-radius:50%;font-weight:700;font-size:1.35rem;background:radial-gradient(closest-side,#154b53 83%,transparent 85%),conic-gradient(#73ebcf var(--progress),#ffffff40 0)}
.ngo .links{display:flex;gap:10px 20px;flex-wrap:wrap;margin:16px 0;font-size:.9rem}
.ngo .links a,.ngo details a{color:#055f5a;font-weight:600;text-underline-offset:3px;overflow-wrap:anywhere}
.ngo .route{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:16px 0 26px}
.ngo .route a,.ngo details{background:white;border:1px solid #d1dce6;border-radius:14px;box-shadow:0 3px 8px #12314b06}
.ngo .route a{display:flex;flex-direction:column;padding:16px;text-decoration:none;color:#173550;gap:9px}
.ngo .route a:hover,.ngo details[open]{border-color:#479489}
.ngo .route a[aria-current]{background:#e3f7f1;border-color:var(--teal);box-shadow:inset 0 0 0 1px var(--teal);color:#064f48}
.ngo .route small{display:flex;align-items:center;gap:8px;font-weight:600;color:#465d72}
.ngo .route i{color:var(--teal);font-size:1rem}
.ngo progress{width:100%;height:6px;margin-top:auto;border:none;border-radius:8px;overflow:hidden;accent-color:var(--teal);background:#d5e1e9}
.ngo progress::-webkit-progress-bar{background:#d5e1e9}
.ngo progress::-webkit-progress-value{background:var(--teal)}
.ngo h2{font-weight:700;font-size:1.4rem}
.ngo details{margin:12px 0;padding:17px;scroll-margin-top:90px}
.ngo summary{font-weight:600;overflow-wrap:anywhere}
.ngo summary::marker{color:var(--teal)}
.ngo details[open] summary{padding-bottom:13px;border-bottom:1px solid #dee7ef}
.ngo .tag{display:inline-block;border-radius:20px;font-size:.78rem;font-weight:650;padding:4px 10px;background:#edf1f7;color:#42546e}
.ngo .due{background:#fff0d5;color:#80420a}
.ngo .done{background:#dcf7e9;color:#075846}
.ngo .open{background:#e1eeff;color:#174d83}
.ngo form.row{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin:12px 0 0}
.ngo form.row>*{min-width:0;width:100%;padding:0;margin:0}
.ngo form.row>label:not(.col-md-6){grid-column:1/-1}
.ngo :is(input:not([type=hidden]),textarea,select){display:block;box-sizing:border-box;width:100%;background-color:white;color:#142b43;border:1px solid #a6b8c8;border-radius:8px;padding:9px;font-size:.95rem}
.ngo .btn-success{border-radius:8px;color:white;cursor:pointer}
.ngo .route small span{margin-left:auto}
.ngo label{font-size:.91rem;font-weight:600}
.ngo :is(input,textarea,select){margin-top:6px;border-color:#a6b8c8}
.ngo .btn-success{background:var(--teal);border-color:var(--teal);padding:9px 22px}
.ngo .btn-success:hover{background:#064e48}
.ngo :focus-visible{outline:3px solid #2275bd;outline-offset:3px}
.ngo .overview a:focus-visible{outline-color:#ffdc76}
@media(max-width:720px){
.ngo{padding:0}
.ngo .route{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
.ngo .route a{padding:10px;font-size:.89rem;overflow-wrap:anywhere}
.ngo .route small{gap:5px;font-size:.76rem}
.ngo .overview{flex-wrap:wrap}
.ngo .meter{display:flex;gap:12px}
.ngo .ring{width:54px;font-size:.94rem}
.ngo details{padding:12px}
.ngo form.row{grid-template-columns:minmax(0,1fr)}
}
</style>
<div class="ngo">
<div class="overview">
<div><div class="eyebrow">TMTH · Narayanganj</div>
<h1>NGO Roadmap</h1>
<?php if ($next): ?><a href="?step=<?= $next[0] ?>#<?= $next[1] ?>">Next open item — <?= programEscape($next[2]) ?> →</a>
<?php else: ?>All items addressed.<?php endif; ?></div>
<div class="meter"><div class="ring" style="--progress:<?= $percent ?>%"><?= $percent ?>%</div>
<?= $addressed ?> of <?= $total ?> addressed</div>
</div>
<div class="links">
<span class="tag <?= $due ? 'due' : '' ?>"><?= $due ?> due for review</span>
<a href="board_committee.php">Board Committee</a><a href="accounting.php">Accounting</a><a href="funding.php">Funding opportunities</a>
</div>
<nav class="route" aria-label="Roadmap stages">
<?php foreach ($stages as $n => [$name, , $tasks]): ?>
<a href="?step=<?= $n ?>" <?= $n === $step ? 'aria-current="step"' : '' ?>>
<small><i class="fas fa-<?= $icons[$n] ?>" aria-hidden="true"></i>Step <?= $n ?><span class="ms-auto"><?= $counts[$n] ?>/<?= count($tasks) ?></span></small>
<strong><?= programEscape($name) ?></strong>
<progress aria-label="<?= programEscape($name) ?>" value="<?= $counts[$n] ?>" max="<?= count($tasks) ?>"></progress></a>
<?php endforeach; ?>
</nav>
<h2 class="h4"><?= $step ?>. <?= programEscape($stages[$step][0]) ?></h2>
<p><?= programEscape($stages[$step][1]) ?></p>
<p class="small text-secondary">Progress includes reviewed and inapplicable items. Confirm official requirements separately. All administrators can download these files. Upload redacted copies only. Exclude identity scans, signatures, account numbers and patient information.</p>
<?php if ($error): ?><div role="alert" class="alert alert-danger"><?= programEscape($error) ?> Select your file again before saving.</div><?php endif; ?>
<?php foreach ($stages[$step][2] as $key => $label):
    $row = $records[$key] ?? [];
    $status = ngoStatus($row, $today);
    $editing = ($failed ?? '') === $key;
    $values = $editing ? array_filter($_POST, 'is_string') : $row;
    $open = $editing || $savedTask === $key || ($next[1] ?? '') === $key;
?>
<details id="<?= $key ?>" <?= $open ? 'open' : '' ?>>
<summary><?= programEscape($label) ?>
<span class="tag <?= $status === 'Review due' ? 'due' : programEscape($row['state'] ?? '') ?>"><?= $status ?></span>
<small class="text-secondary fw-normal"><?= count($files[$key] ?? []) ?> <?= count($files[$key] ?? []) === 1 ? 'file' : 'files' ?></small></summary>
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

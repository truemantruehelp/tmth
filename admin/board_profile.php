<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/board_profiles.php';
requireProgramAccess($pdo, true);
header('X-Frame-Options: DENY');
header('Content-Type: text/html; charset=UTF-8');
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
$actor = (int) $_SESSION['user_id'];
$token = $_SESSION['board_profile'][$actor][$id ?: 0] ??= bin2hex(random_bytes(32));
$error = '';
$print = false;
try {
    $query = $pdo->prepare('SELECT m.id,m.full_name,m.position,m.appointed_on,m.ended_on,
        p.profile_data,p.revision,p.updated_at,p.updated_by FROM tmth_board_members m
        LEFT JOIN tmth_board_profiles p ON p.member_id=m.id WHERE m.id=?');
    $query->execute([$id ?: 0]);
    $member = $query->fetch(PDO::FETCH_ASSOC);
    if (!$member) {
        http_response_code(404);
        exit('Board member not found.');
    }
    $revision = (int) $member['revision'];
    $data = json_decode($member['profile_data'] ?? '{}', true, 8, JSON_THROW_ON_ERROR);
    $values = $data;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!is_string($_POST['token'] ?? null) || !hash_equals($token, $_POST['token'])) {
            http_response_code(403);
            exit('Refresh the profile and try again.');
        }
        if (($_POST['revision'] ?? null) !== (string) $revision) {
            http_response_code(409);
            exit('This profile changed. Reload before continuing.');
        }
        $print = ($_POST['action'] ?? '') === 'print';
        if (!$print) {
            if (($_POST['action'] ?? '') !== 'save' || !isset($_POST['complete_form'])) {
                http_response_code(400);
                exit('Incomplete form. Reload the profile.');
            }
            try {
                $payload = json_encode(boardProfileData($_POST, $today), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                if ($revision) {
                    $save = $pdo->prepare('UPDATE tmth_board_profiles SET profile_data=?,updated_by=?,
                        revision=revision+1 WHERE member_id=? AND revision=?');
                    $save->execute([$payload, $actor, $id, $revision]);
                } else {
                    $save = $pdo->prepare('INSERT INTO tmth_board_profiles(profile_data,updated_by,member_id) VALUES (?,?,?)');
                    $save->execute([$payload, $actor, $id]);
                }
                if (!$save->rowCount()) {
                    http_response_code(409);
                    exit('Concurrent update. Reload before continuing.');
                }
                unset($_SESSION['board_profile'][$actor][$id]);
                $_SESSION['profile_saved'] = $id;
                redirect('board_profile.php?id=' . $id);
            } catch (InvalidArgumentException $e) {
                $values = array_filter($_POST, 'is_string');
                $error = 'Check this field — ' . $e->getMessage();
            }
        }
    }
} catch (PDOException | JsonException $e) {
    http_response_code(503);
    exit('Profile unavailable. Check the board profiles migration and stored record.');
}
$issues = boardIssues($member, $data, $today);
$saved = ($_SESSION['profile_saved'] ?? null) === $id;
unset($_SESSION['profile_saved']);
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Board profile · TMTH</title>
<style>
*{box-sizing:border-box}body{background:#f0f5f4;color:#173344;font:16px/1.55 system-ui;margin:0}
main{max-width:970px;margin:auto;padding:2rem 4%}a{color:#06645b}
section,header{padding:1.5rem;background:white;border-radius:12px;margin:1rem 0}
header{background:#133c46;color:white}header a{color:#bcf5e6}
h1,h2,p{margin:0 0 .6rem}h2{font-size:1.2rem}small{letter-spacing:.1em}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:1rem}
label{font-weight:600}input:not([type=checkbox]),textarea{display:block;border:1px solid #91a7ab;border-radius:6px;width:100%;padding:.6rem;font:inherit;font-weight:400}
textarea{min-height:7rem}button{font:inherit;font-weight:650;background:#086658;color:white;border:0;border-radius:6px;padding:.7rem 1rem;cursor:pointer}
aside{padding:1rem;background:#fff2d2;border-left:4px solid #ba7515}article{white-space:pre-wrap;overflow-wrap:anywhere;break-inside:avoid;margin-bottom:1rem}
@media print{nav,button,form,aside,.internal{display:none}body,header,section{background:white;color:black}main,section,header{padding:0}h2{break-after:avoid}}
</style></head><body><main>
<nav><a href="board_committee.php">← Board Committee</a></nav>
<header>
<small>TRUEMANTRUEHELP / BOARD PROFILE · <?= $today ?></small>
<h1><?= programEscape($member['full_name']) ?></h1>
<p><?= programEscape($member['position']) ?> · Appointed <?= programEscape($member['appointed_on'] ?: 'date missing') ?>
<?= $member['ended_on'] ? ' · End date ' . programEscape($member['ended_on']) : '' ?></p>
<?php if (!$print): ?><a href="board_committee.php?edit=<?= $id ?>#member-form">Edit name, role or dates</a><?php endif; ?>
</header>
<?php if ($print): ?>
<?php foreach (boardSections() as $heading => $fields):
    $selected = [];
    foreach ($fields as $key => [$label]) {
        if (isset($_POST['include'][$key]) && isset($data[$key])) $selected[$label] = $data[$key];
    }
    if (!$selected) continue; ?>
<section><h2><?= programEscape($heading) ?></h2>
<?php foreach ($selected as $label => $value): ?>
<article><strong><?= programEscape($label) ?></strong><br><?= programEscape($value) ?></article>
<?php endforeach; ?></section>
<?php endforeach; ?>
<button onclick="window.print()">Print or save as PDF</button>
<?php else: ?>
<?php if ($saved): ?><p role="status">Profile saved.</p><?php endif; ?>
<?php if ($error): ?><aside role="alert"><?= programEscape($error) ?></aside><?php endif; ?>
<section class="internal"><h2>Application review · <?= count($issues) ?> items to check</h2>
<p>Stars mark TMTH’s baseline. Check the issuing authority’s current form before submission. This review checks saved entries only.</p>
<?php if ($issues): ?><details><summary>Show outstanding items</summary><ul>
<?php foreach ($issues as $issue): ?><li><?= programEscape($issue) ?></li><?php endforeach; ?>
</ul></details><?php endif; ?>
<?php if ($revision): ?><p>Last saved <?= programEscape($member['updated_at']) ?> by administrator #<?= (int) $member['updated_by'] ?></p>
<details><summary>Prepare a printable profile</summary>
<form method="post" target="_blank" rel="noopener">
<p>Name, position and appointment dates are always included. Select only authorized details from the saved record.</p>
<input type="hidden" name="token" value="<?= $token ?>"><input type="hidden" name="revision" value="<?= $revision ?>">
<div class="grid">
<?php foreach (boardSections() as $fields) foreach ($fields as $key => [$label, , , $standard]):
    if (!isset($data[$key])) continue; ?>
<label><input type="checkbox" name="include[<?= $key ?>]" <?= $standard ? 'checked' : '' ?>> <?= programEscape($label) ?></label>
<?php endforeach; ?></div>
<button name="action" value="print">Preview selected fields</button>
</form></details><?php endif; ?></section>
<aside>Administrators only. Collect sensitive details only when required. Use secure file references for evidence. Keep ID numbers, scans, signatures and access links out of these fields.</aside>
<form method="post" autocomplete="off">
<input type="hidden" name="token" value="<?= $token ?>"><input type="hidden" name="revision" value="<?= $revision ?>">
<?php foreach (boardSections() as $heading => $fields): ?>
<section><h2><?= programEscape($heading) ?></h2><div class="grid">
<?php foreach ($fields as $key => [$label, $type, $baseline]):
    $v = programEscape($values[$key] ?? ''); ?>
<label><?= programEscape($label) ?><?= $baseline ? ' *' : '' ?>
<?php if ($type === 'textarea'): ?><textarea name="<?= $key ?>" maxlength="1000"><?= $v ?></textarea>
<?php else: ?><input type="<?= $type ?>" name="<?= $key ?>" maxlength="250" value="<?= $v ?>"><?php endif; ?>
</label>
<?php endforeach; ?></div></section>
<?php endforeach; ?>
<input type="hidden" name="complete_form" value="1">
<button name="action" value="save">Save profile</button>
</form>
<?php endif; ?></main></body></html>

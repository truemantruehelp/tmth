<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/accountability.php';
hubHeaders();
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
if (!isAdmin()) { http_response_code(403); exit('Administrator sign-in required.'); }
$actor = (int) $_SESSION['user_id'];
$today = accountingToday();
$view = filter_input(INPUT_GET,'view') ?: 'library';
$pages = ['library'=>'Publications and policies','partners'=>'Partnership proposals'];
$error = '';
$page = max(1,min(100000,(int)filter_input(INPUT_GET,'page',FILTER_VALIDATE_INT)));
$offset = ($page-1)*15;
$flash = $_SESSION['hub_saved'][$actor] ?? false;
unset($_SESSION['hub_saved'][$actor]);
try {
    if (hubReviewer($pdo,$actor)) $pages['concerns'] = 'Private concerns';
    if (!isset($pages[$view])) { http_response_code(403); exit('Access restricted.'); }
    $token = hubToken('admin-'.$actor.'-'.$view);
    $library = $view === 'library';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            if ($library) hubPublish($pdo,$actor,$_POST,$today);
            else hubAction($pdo,$view,$actor,$_POST);
            $_SESSION['hub_saved'][$actor] = true;
            $return = ($_POST['action'] ?? '') === 'draft' ? 1 : $page;
            redirect("accountability.php?view=$view&page=$return");
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
        }
    }
    if ($library) {
        $items = hubQuery($pdo,"SELECT * FROM tmth_publications ORDER BY id DESC LIMIT 16 OFFSET $offset")->fetchAll(PDO::FETCH_ASSOC);
        $due = hubQuery($pdo,"SELECT COUNT(*) FROM tmth_publications WHERE state='published' AND review_on<=?",[$today])->fetchColumn();
    } else {
        $items = hubQuery($pdo,"SELECT * FROM tmth_inquiries WHERE channel=?
            ORDER BY CASE WHEN state='New' THEN 0 WHEN state IN ('Closed','Resolved','Declined','Accepted') THEN 2 ELSE 1 END,
            id DESC LIMIT 16 OFFSET $offset",[$view])->fetchAll(PDO::FETCH_ASSOC);
        $history = [];
        foreach ($items as $record) {
            $history[$record['id']] = hubQuery($pdo,'SELECT actor_id,state,note,created_at FROM tmth_inquiry_actions WHERE inquiry_id=? ORDER BY id DESC',[$record['id']])->fetchAll(PDO::FETCH_ASSOC);
        }
    }
    $counts = [];
    foreach (array_keys($pages) as $channel) {
        if ($channel !== 'library') $counts[$channel] = hubQuery($pdo,"SELECT COUNT(*) FROM tmth_inquiries WHERE channel=? AND state='New'",[$channel])->fetchColumn();
    }
    $enabled = hubReviewer($pdo);
} catch (PDOException $e) {
    http_response_code(503);
    exit('Accountability is temporarily unavailable. Check the database migration.');
}
$more = count($items)>15;
$items = array_slice($items,0,15);
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Accountability · TMTH Admin</title><link rel="stylesheet" href="../assets/css/accountability.css"></head>
<body><main>
<div class="brand"><a href="index.php">← Admin dashboard</a><a href="../accountability.php">View public centre</a></div>
<header><small>TMTH · Administration</small><h1><?= $pages[$view] ?></h1>
<p><?= $library ? 'Prepare redacted public content. A second administrator must review each release.' : 'Keep personal information in this inbox. Record only the minimum follow-up details.' ?></p></header>
<nav><?php foreach ($pages as $key=>$label): ?>
<a href="?view=<?= $key ?>" <?= $key === $view ? 'aria-current="page"' : '' ?>><?= $label ?><?= empty($counts[$key]) ? '' : ' · '.(int)$counts[$key].' new' ?></a>
<?php endforeach; ?></nav>
<?php if (!$enabled): ?><p class="notice warn">Concern intake is paused. Assign a designated reviewer using the setup guide.</p><?php endif; ?>
<?php if ($flash): ?><p class="notice" role="status">Changes saved.</p><?php endif; ?>
<?php if ($error): ?><p class="notice" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
<?php if ($library):
    $draft = $error && ($_POST['action'] ?? '') === 'draft' ? array_filter($_POST,'is_string') : []; ?>
<details <?= $draft || !$items ? 'open' : '' ?>><summary>Create a report or policy version</summary>
<p>Enter public text only. Remove personal data, private file links and account numbers. Publish a new version and archive the superseded one.</p>
<form method="post">
<input type="hidden" name="token" value="<?= $token ?>">
<div class="grid"><label>Category<select name="topic">
<?php foreach (HUB_TOPICS as $key=>$label): ?><option value="<?= $key ?>" <?= ($draft['topic'] ?? '') === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
</select></label>
<label>Version or reporting year<input name="version_label" required maxlength="40" value="<?= programEscape($draft['version_label'] ?? '') ?>"></label>
<label>Review date<input type="date" name="review_on" required value="<?= programEscape($draft['review_on'] ?? '') ?>"></label></div>
<label>Title<input name="title" maxlength="180" required value="<?= programEscape($draft['title'] ?? '') ?>"></label>
<label>Public text<textarea name="body" required rows="8" maxlength="12000"><?= programEscape($draft['body'] ?? '') ?></textarea></label>
<button name="action" value="draft">Save private draft</button></form></details>
<p><?= (int)$due ?> published items due for review. Overdue items stay visible until archived.</p>
<?php foreach ($items as $item): ?>
<details><summary><span class="tag"><?= programEscape($item['state']) ?></span> <?= programEscape($item['title']) ?> · <?= programEscape($item['version_label']) ?></summary>
<p><?= programEscape(HUB_TOPICS[$item['topic']]) ?> · Author #<?= (int)$item['author_id'] ?> · Review <?= programEscape($item['review_on']) ?>
<?= $item['review_on'] <= $today ? ' (due)' : '' ?></p>
<?php if ($item['approved_by']): ?><p>Published by #<?= (int)$item['approved_by'] ?> on <?= programEscape($item['published_at']) ?></p><?php endif; ?>
<?php if ($item['archived_by']): ?><p>Archived by #<?= (int)$item['archived_by'] ?> on <?= programEscape($item['archived_at']) ?></p><?php endif; ?>
<p class="copy"><?= programEscape($item['body']) ?></p>
<?php if ($item['state'] !== 'archived'): ?>
<form method="post"><input type="hidden" name="token" value="<?= $token ?>"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
<?php if ($item['state']==='draft' && (int)$item['author_id'] !== $actor && $item['review_on'] > $today): ?>
<label><input type="checkbox" name="checked" value="yes" required> I reviewed this text for accuracy, privacy and permission to publish.</label>
<button name="action" value="publish">Approve and publish</button>
<?php endif; ?>
<button class="secondary" name="action" value="archive" formnovalidate>Archive</button></form>
<?php endif; ?></details>
<?php endforeach; ?>
<?php else: ?>
<?php if ($view === 'concerns'): ?><p class="notice warn">Review urgent safety concerns first. Follow your safeguarding procedure outside this dashboard. Changing status does not contact anyone.</p><?php endif; ?>
<?php if (!$items): ?><section>No submissions on this page.</section><?php endif; ?>
<?php foreach ($items as $item): ?>
<details><summary><span class="tag"><?= programEscape($item['state']) ?></span> <?= programEscape($item['topic']) ?> · <?= programEscape($item['created_at']) ?></summary>
<p>Reference <?= programEscape($item['reference_code']) ?></p>
<?php if ($item['organization']): ?><h2><?= programEscape($item['organization']) ?></h2><?php endif; ?>
<p><?= programEscape($item['contact'] ?? 'No contact provided') ?></p>
<p class="copy"><?= programEscape($item['message']) ?></p>
<?php foreach ($history[$item['id']] as $event): ?>
<hr><small><?= programEscape($event['created_at']) ?> · #<?= (int)$event['actor_id'] ?> · <?= programEscape($event['state']) ?></small>
<p class="copy"><?= programEscape($event['note']) ?></p>
<?php endforeach; ?>
<form method="post"><input type="hidden" name="token" value="<?= $token ?>"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
<input type="hidden" name="revision" value="<?= (int)$item['revision'] ?>">
<label>Status<select name="state"><?php foreach (HUB_STATES[$view] as $state): ?>
<option <?= $state === $item['state'] ? 'selected' : '' ?>><?= $state ?></option><?php endforeach; ?></select></label>
<label>Internal action note<textarea rows="3" name="note" required maxlength="800"></textarea></label>
<button>Record action</button></form></details>
<?php endforeach; endif; ?>
<div class="line">
<?php if ($page>1): ?><a href="?view=<?= $view ?>&amp;page=<?= $page-1 ?>">Previous</a><?php endif; ?>
<?php if ($more): ?><a href="?view=<?= $view ?>&amp;page=<?= $page+1 ?>">Next</a><?php endif; ?>
</div></main></body></html>

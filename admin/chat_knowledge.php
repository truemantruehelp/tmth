<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/program_workflow.php';

requireProgramAccess($pdo, true);
$isProgrammeAdmin = true;
$pageTitle = 'Chatbot Knowledge Base';
$_SESSION['tmth_knowledge_token'] ??= bin2hex(random_bytes(32));
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (isset($_GET['id']) && !$id) {
    http_response_code(404);
    exit('Knowledge entry not found.');
}
$before = filter_input(INPUT_GET, 'before', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$fields = [
    'title' => ['Title', 150, true, 'text'],
    'keywords' => ['Search phrases and alternate names (Bangla or English)', 400, false, 'text'],
    'source_url' => ['Public HTTPS source URL', 500, true, 'url'],
    'answer' => ['Answer or facts in English', 4000, true, 'textarea'],
    'answer_bn' => ['Answer or facts in Bangla (optional)', 4000, false, 'textarea'],
];
$values = [];
$active = false;
$error = '';
$entries = [];
$available = true;
$saved = !empty($_SESSION['tmth_knowledge_saved']);
unset($_SESSION['tmth_knowledge_saved']);

try {
    if ($id) {
        $query = $pdo->prepare('SELECT title, keywords, source_url, answer, answer_bn, active
                                FROM tmth_chat_knowledge WHERE id = ?');
        $query->execute([$id]);
        $values = $query->fetch(PDO::FETCH_ASSOC);
        if (!$values) {
            http_response_code(404);
            exit('Knowledge entry not found.');
        }
        $active = (bool) $values['active'];
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['tmth_knowledge_token'], (string) filter_input(INPUT_POST, 'token'))) {
            http_response_code(403);
            exit('Refresh the page and try again.');
        }
        foreach ($fields as $key => $field) {
            $values[$key] = trim((string) filter_input(INPUT_POST, $key));
        }
        $active = filter_input(INPUT_POST, 'active') === 'yes';
        try {
            $data = workflowFields($fields);
            $url = parse_url($data['source_url']);
            if (!filter_var($data['source_url'], FILTER_VALIDATE_URL) ||
                strtolower($url['scheme'] ?? '') !== 'https' || empty($url['host']) ||
                isset($url['user']) || isset($url['pass'])) {
                throw new InvalidArgumentException('Public HTTPS source URL');
            }
            $parameters = [...array_values($data), (int) $active];
            if ($id) {
                $save = $pdo->prepare('UPDATE tmth_chat_knowledge SET title = ?, keywords = ?, source_url = ?,
                                       answer = ?, answer_bn = ?, active = ? WHERE id = ?');
                $parameters[] = $id;
            } else {
                $save = $pdo->prepare('INSERT INTO tmth_chat_knowledge
                    (title, keywords, source_url, answer, answer_bn, active) VALUES (?, ?, ?, ?, ?, ?)');
            }
            $save->execute($parameters);
            $_SESSION['tmth_knowledge_saved'] = true;
            header('Location: chat_knowledge.php?id=' . ($id ?: $pdo->lastInsertId()), true, 303);
            exit;
        } catch (InvalidArgumentException $exception) {
            http_response_code(422);
            $error = 'Check the following field: ' . $exception->getMessage();
        }
    } elseif (!$id) {
        $list = $pdo->prepare('SELECT id, title, active FROM tmth_chat_knowledge'
            . ($before ? ' WHERE id < ?' : '') . ' ORDER BY id DESC LIMIT 51');
        $list->execute($before ? [$before] : []);
        $entries = $list->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $exception) {
    error_log('TMTH chatbot knowledge management unavailable');
    http_response_code(503);
    $available = false;
    $error = 'The Knowledge Base is temporarily unavailable.';
}
require __DIR__ . '/../includes/program_staff_header.php';
?>
<h1>Chatbot Knowledge Base</h1>
<?php if ($saved): ?><p class="notice" role="status">Knowledge entry saved.</p><?php endif; ?>
<?php if ($error !== ''): ?><p class="notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
<?php if ($available): ?>
    <h2><?= $id ? 'Edit entry' : 'Add entry' ?></h2>
    <p>Paste the public facts the chatbot should answer with and add the website as a source. Keep private information out of the answer fields.</p>
    <form method="post" class="workflow-form">
        <input type="hidden" name="token" value="<?= programEscape($_SESSION['tmth_knowledge_token']) ?>">
        <?php workflowFieldInputs($fields, $values); ?>
        <label class="gp-create-id"><input type="checkbox" name="active" value="yes" <?= $active ? 'checked' : '' ?>> Use in public chat</label>
        <button type="submit">Save entry</button>
    </form>
    <?php if ($id): ?>
        <p><a href="chat_knowledge.php">Back to Knowledge Base</a></p>
    <?php elseif ($entries): ?>
        <h2>Saved entries</h2>
        <ul>
            <?php foreach (array_slice($entries, 0, 50) as $entry): ?>
                <li><a href="?id=<?= (int) $entry['id'] ?>"><?= programEscape($entry['title']) ?></a>
                    · <?= $entry['active'] ? 'Active' : 'Draft' ?></li>
            <?php endforeach; ?>
        </ul>
        <?php if (count($entries) > 50): ?><a href="?before=<?= (int) $entries[49]['id'] ?>">Older entries</a><?php endif; ?>
    <?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>

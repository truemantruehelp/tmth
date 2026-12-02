<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/messenger_link.php';

requireProgramAccess($pdo, true);
$isProgrammeAdmin = true;
$pageTitle = 'Messenger sharing';
$contact = tmthMessengerPageLink();
$links = [
    'TMTH homepage' => 'https://tmth.online/',
    'Current projects' => 'https://tmth.online/campaigns.php',
    'Handover gallery' => 'https://tmth.online/gallery.php',
];

try {
    $projects = $pdo->query(
        "SELECT id, title FROM campaigns WHERE status IN ('active', 'completed') ORDER BY updated_at DESC LIMIT 50"
    );
    foreach ($projects as $project) {
        $links['Project #' . (int) $project['id'] . ' · ' . $project['title']] =
            'https://tmth.online/campaign.php?id=' . (int) $project['id'];
    }
} catch (PDOException $exception) {
    error_log('TMTH Messenger project links unavailable');
}

try {
    $handovers = $pdo->query(
        'SELECT id, title FROM tmth_handover_posts WHERE published_at IS NOT NULL ORDER BY published_at DESC, id DESC LIMIT 24'
    );
    foreach ($handovers as $handover) {
        $links['Handover #' . (int) $handover['id'] . ' · ' . $handover['title']] =
            'https://tmth.online/gallery.php#handover-' . (int) $handover['id'];
    }
} catch (PDOException $exception) {
    error_log('TMTH Messenger handover links unavailable');
}

require __DIR__ . '/../includes/program_staff_header.php';
?>
<h1>Messenger sharing</h1>
<p>Choose a public TMTH link, copy it, then open Messenger and paste it into your conversation.</p>
<div class="workflow-form">
    <label for="tmth-share-option">TMTH page or update</label>
    <select id="tmth-share-option">
        <?php foreach ($links as $label => $url): ?>
            <option value="<?= programEscape($url) ?>"><?= programEscape($label) ?></option>
        <?php endforeach; ?>
    </select>
    <label for="tmth-share-link">Link to share</label>
    <input id="tmth-share-link" value="https://tmth.online/" readonly>
    <div>
        <button type="button" id="tmth-copy-link">Copy link</button>
        <a href="https://www.messenger.com/" target="_blank" rel="noopener noreferrer">Open Messenger</a>
    </div>
    <p id="tmth-copy-status" role="status"></p>
</div>
<h2>Visitor enquiries</h2>
<?php if ($contact): ?>
    <p><a href="<?= programEscape($contact) ?>" target="_blank" rel="noopener noreferrer">Open TMTH’s Messenger chat</a></p>
<?php else: ?>
    <p>To show a Messenger contact link on the website, save your Facebook Page username as
       <code>page_username</code> in <code>tmth-messenger.ini</code>, one level above the website root.</p>
<?php endif; ?>
<script>
(() => {
    const option = document.getElementById('tmth-share-option');
    const link = document.getElementById('tmth-share-link');
    const status = document.getElementById('tmth-copy-status');
    option.addEventListener('change', () => {
        link.value = option.value;
        status.textContent = '';
    });
    document.getElementById('tmth-copy-link').addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(link.value);
            status.textContent = 'Link copied.';
        } catch {
            link.focus();
            link.select();
            status.textContent = 'Select Copy in your browser to copy the highlighted link.';
        }
    });
})();
</script>
</main>
</body>
</html>

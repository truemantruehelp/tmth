<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/discord_notifications.php';

requireProgramAccess($pdo, true);
$isProgrammeAdmin = true;
$pageTitle = 'Discord announcements';
$config = tmthDiscordConfig();
$webhook = tmthDiscordWebhook($config);
$invite = tmthDiscordInvite($config);
$ready = $webhook !== null && extension_loaded('curl');
$_SESSION['tmth_discord_token'] ??= bin2hex(random_bytes(32));
$posted = $_SESSION['tmth_discord_posted'] ?? null;
unset($_SESSION['tmth_discord_posted']);
$content = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['tmth_discord_token'], (string) filter_input(INPUT_POST, 'token'))) {
        http_response_code(403);
        exit('This form has expired. Return to Discord announcements and check the channel before sending again.');
    }

    $content = trim((string) filter_input(INPUT_POST, 'content'));
    $unicodeCharacters = strlen($content) <= 8000 ? preg_match_all('/./us', $content) : false;
    if (!$ready) {
        http_response_code(503);
        $error = 'Configure the Discord webhook and enable PHP cURL before sending.';
    } elseif ($unicodeCharacters === false || $unicodeCharacters < 1 || $unicodeCharacters > 2000) {
        http_response_code(422);
        $error = 'Enter a message of 1 to 2,000 characters.';
    } elseif (filter_input(INPUT_POST, 'confirm') !== 'yes') {
        http_response_code(422);
        $error = 'Confirm the message is suitable for everyone in the Discord channel.';
    } else {
        $_SESSION['tmth_discord_token'] = bin2hex(random_bytes(32));
        $result = sendTmthDiscordAnnouncement($webhook, $content);
        if (isset($result['id'])) {
            $_SESSION['tmth_discord_posted'] = $result['id'];
            error_log('TMTH Discord announcement ' . $result['id'] . ' posted by user ' . (int) $_SESSION['user_id']);
            header('Location: discord_notifications.php', true, 303);
            exit;
        }
        $error = $result['error'];
    }
}
require __DIR__ . '/../includes/program_staff_header.php';
?>
<h1>Discord announcements</h1>
<p>Send general TMTH updates to the announcements channel. Share only information suitable for everyone in the channel.</p>
<?php if ($posted): ?>
    <p class="notice" role="status">Posted to Discord. Message ID <?= programEscape($posted) ?>.</p>
<?php endif; ?>
<?php if ($error !== ''): ?>
    <p class="notice error" role="alert"><?= programEscape($error) ?></p>
<?php endif; ?>
<?php if ($ready): ?>
    <form method="post" class="workflow-form">
        <input type="hidden" name="token" value="<?= programEscape($_SESSION['tmth_discord_token']) ?>">
        <label>Announcement
            <textarea name="content" rows="7" maxlength="2000" required><?= programEscape($content) ?></textarea>
        </label>
        <label class="gp-create-id">
            <input type="checkbox" name="confirm" value="yes" required>
            This message is suitable for everyone in the channel.
        </label>
        <button type="submit">Send to Discord</button>
    </form>
<?php endif; ?>
<?php if ($invite): ?>
    <p><a href="<?= programEscape($invite) ?>" target="_blank" rel="noopener noreferrer">Open the Discord invitation</a></p>
<?php endif; ?>
<details <?= (!$ready || !$invite) ? 'open' : '' ?>>
    <summary>Discord setup</summary>
    <ol>
        <li>Create an incoming webhook in the Discord channel you use for TMTH announcements.</li>
        <li>Create <code>tmth-discord.ini</code> one level above the website root, beside <code>tmth-mail.ini</code>. Restrict access to the hosting account.</li>
        <li>Add <code>webhook_url</code> with the secret webhook URL. Enable PHP cURL on the host.</li>
        <li>Add <code>invite_url</code> with a Discord invitation to make the join link appear on the TMTH programmes page.</li>
        <li>Send a test announcement and verify it in the intended channel before sharing the invitation.</li>
    </ol>
</details>
</main>
</body>
</html>

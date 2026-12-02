<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/discord_notifications.php';

require_once __DIR__ . '/../includes/program_notifications.php';

requireProgramAccess($pdo, true);
$isProgrammeAdmin = true;
$pageTitle = 'Discord announcements';
$config = tmthDiscordConfig();
$webhook = tmthDiscordWebhook($config);
$invite = tmthDiscordInvite($config);
$ready = $webhook !== null && extension_loaded('curl');
$_SESSION['tmth_discord_token'] ??= bin2hex(random_bytes(32));
$posted = $_SESSION['tmth_discord_posted'] ?? null;
$invitationSent = !empty($_SESSION['tmth_discord_invitation_sent']);
unset($_SESSION['tmth_discord_posted'], $_SESSION['tmth_discord_invitation_sent']);
$inviteEmail = '';
$inviteError = '';
$content = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['tmth_discord_token'], (string) filter_input(INPUT_POST, 'token'))) {
        http_response_code(403);
        exit('This form has expired. Return to Discord announcements before trying again.');
    }

    if (filter_input(INPUT_POST, 'action') === 'email_invite') {
        $inviteEmail = trim((string) filter_input(INPUT_POST, 'recipient'));
        if ($invite === null) {
            http_response_code(503);
            $inviteError = 'Configure a Discord invite link before sending invitations.';
        } elseif (strlen($inviteEmail) > 254 || !filter_var($inviteEmail, FILTER_VALIDATE_EMAIL)) {
            http_response_code(422);
            $inviteError = 'Enter a valid recipient email address.';
        } else {
            $_SESSION['tmth_discord_token'] = bin2hex(random_bytes(32));
            $subject = 'Join True Man True Help on Discord';
            $body = <<<EMAIL
আসসালামু আলাইকুম,

True Man True Help (TMTH)-এর সাধারণ ঘোষণা পেতে আমাদের Discord চ্যানেলে যোগ দিন।

১. Android ফোনে Google Play থেকে Discord ইনস্টল করুন:
https://play.google.com/store/apps/details?id=com.discord

২. Discord-এ সাইন ইন করে TMTH-এর আমন্ত্রণ লিংক খুলুন এবং যোগ দিন:
$invite

Discord আগে থেকেই ইনস্টল করা থাকলে সরাসরি আমন্ত্রণ লিংকটি খুলুন।

ধন্যবাদ,
True Man True Help (TMTH)
https://tmth.online/
EMAIL;
            if (sendTmthEmail(tmthMailConfig(), $inviteEmail, $subject, $body)) {
                $_SESSION['tmth_discord_invitation_sent'] = true;
                header('Location: discord_notifications.php#discord-email-invite', true, 303);
                exit;
            }
            http_response_code(502);
            $inviteError = 'The mail server did not confirm sending the invitation. Check the TMTH email settings and try again.';
        }
    } else {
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
<section id="discord-email-invite" class="workflow-record">
    <h2>Email a Discord invitation</h2>
    <p>The email uses the default TMTH sender and includes the Google Play install link and the TMTH invite.</p>
    <?php if ($invitationSent): ?>
        <p class="notice" role="status">The TMTH mail server accepted the invitation email.</p>
    <?php endif; ?>
    <?php if ($inviteError !== ''): ?>
        <p class="notice error" role="alert"><?= programEscape($inviteError) ?></p>
    <?php endif; ?>
    <?php if ($invite): ?>
        <form method="post" action="discord_notifications.php#discord-email-invite" class="workflow-form">
            <input type="hidden" name="action" value="email_invite">
            <input type="hidden" name="token" value="<?= programEscape($_SESSION['tmth_discord_token']) ?>">
            <label>Recipient email
                <input type="email" name="recipient" maxlength="254" required value="<?= programEscape($inviteEmail) ?>">
            </label>
            <button type="submit">Send Discord invitation</button>
        </form>
    <?php else: ?>
        <p>Add the Discord invite link in the hosting configuration to enable invitation emails.</p>
    <?php endif; ?>
</section>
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

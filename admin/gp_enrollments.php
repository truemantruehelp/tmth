<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/gp_chat_accounts.php';
require_once __DIR__ . '/../includes/program_workflow.php';

$access = requireProgramAccess($pdo, true);
$isProgrammeAdmin = true;
$pageTitle = 'Doctor applications and messages';
$adminId = (int) $_SESSION['user_id'];
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$showInbox = filter_input(INPUT_GET, 'view') === 'inbox';
$before = filter_input(INPUT_GET, 'before', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$_SESSION['gp_enrollment_token'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['gp_enrollment_token'];
$_SESSION['gp_broadcast_nonce'] ??= bin2hex(random_bytes(32));
$broadcastNonce = $_SESSION['gp_broadcast_nonce'];
$error = '';
$doctor = null;
$notices = $directory = $broadcasts = $received = [];
$broadcastSent = $_SESSION['gp_broadcast_sent'] ?? false;
unset($_SESSION['gp_broadcast_sent']);
try {
    $base = "SELECT u.id, u.email, u.phone, u.status AS account_status, p.professional_name,
                    COALESCE(p.registration_number, a.requested_registration) AS registration_number, s.program,
                    a.status AS application_status
        FROM users u JOIN tmth_gp_doctor_profiles p ON p.user_id = u.id
        LEFT JOIN tmth_gp_enrollments a ON a.user_id = u.id
        LEFT JOIN tmth_program_staff s ON s.user_id = u.id
        WHERE u.role = 'user' AND COALESCE(u.is_guest, 0) = 0 AND (a.user_id IS NOT NULL OR s.program = 'gp')";
    if ($id) {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!hash_equals($token, (string) filter_input(INPUT_POST, 'token'))) {
                http_response_code(403);
                exit('Refresh this page and try again.');
            }
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
            $lock->execute([$id]);
        }
        $select = $pdo->prepare($base . ' AND u.id = ?');
        $select->execute([$id]);
        $doctor = $select->fetch(PDO::FETCH_ASSOC);
        if (!$doctor) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            http_response_code(404);
            exit('Doctor not found.');
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = (string) filter_input(INPUT_POST, 'action');
            if ($action === 'mark_read') {
                $messageId = filter_input(INPUT_POST, 'message_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $read = $pdo->prepare('UPDATE tmth_gp_doctor_admin_messages SET read_at = CURRENT_TIMESTAMP, read_by = ?
                    WHERE id = ? AND user_id = ? AND read_at IS NULL');
                $read->execute([$adminId, $messageId ?: 0, $id]);
                $pdo->commit();
                header('Location: gp_enrollments.php?id=' . $id . '#received-messages', true, 303);
                exit;
            }
            $message = workflowFields(['message' => ['Message for the doctor', 1000, true]])['message'];
            if (in_array($action, ['approve', 'decline'], true)) {
                if ($doctor['application_status'] !== 'pending' || $doctor['account_status'] !== 'inactive') {
                    throw new InvalidArgumentException('This application has already been handled or needs an account review.');
                }
                if ($action === 'approve') {
                    if ($doctor['program'] && $doctor['program'] !== 'gp') {
                        throw new InvalidArgumentException('Review this account’s existing programme assignment before approving it.');
                    }
                    if (!$doctor['registration_number'] || filter_input(INPUT_POST, 'confirmed') !== 'yes') {
                        throw new InvalidArgumentException('Confirm that you checked the doctor’s professional name and BMDC registration.');
                    }
                    $pdo->prepare("INSERT INTO tmth_program_staff (user_id, program) VALUES (?, 'gp')
                        ON DUPLICATE KEY UPDATE program = 'gp'")->execute([$id]);
                    $pdo->prepare('UPDATE tmth_gp_doctor_profiles SET registration_number = ?, verified_at = CURRENT_TIMESTAMP WHERE user_id = ?')
                        ->execute([$doctor['registration_number'], $id]);
                    $pdo->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$id]);
                    tmthRoleAudit($pdo,$adminId,'admin','role_granted',$id,'gp (verified enrolment)');
                }
                $pdo->prepare('UPDATE tmth_gp_enrollments SET status = ?, reviewed_at = CURRENT_TIMESTAMP WHERE user_id = ?')
                    ->execute([$action === 'approve' ? 'approved' : 'declined', $id]);
            } elseif ($action !== 'message') {
                throw new InvalidArgumentException('Choose a valid action.');
            }
            gpChatNotice($pdo, $id, $adminId, $message);
            $pdo->commit();
            header('Location: gp_enrollments.php?id=' . $id, true, 303);
            exit;
        }
        $history = $pdo->prepare('SELECT message, created_at FROM tmth_gp_doctor_notices WHERE user_id = ? ORDER BY id DESC LIMIT 50');
        $history->execute([$id]);
        $notices = $history->fetchAll(PDO::FETCH_ASSOC);
        $inbound = $pdo->prepare('SELECT id, message, created_at, read_at FROM tmth_gp_doctor_admin_messages
            WHERE user_id = ? AND id < ? ORDER BY id DESC LIMIT 51');
        $inbound->execute([$id, $before ?: PHP_INT_MAX]);
        $received = $inbound->fetchAll(PDO::FETCH_ASSOC);
    } else {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!hash_equals($token, (string) filter_input(INPUT_POST, 'token'))
                || !hash_equals($broadcastNonce, (string) filter_input(INPUT_POST, 'nonce'))
                || filter_input(INPUT_POST, 'action') !== 'broadcast') {
                http_response_code(403);
                exit('Refresh this page and try again.');
            }
            $message = workflowFields(['message' => ['Message for all doctors', 1000, true]])['message'];
            if (filter_input(INPUT_POST, 'confirm_broadcast') !== 'yes') {
                throw new InvalidArgumentException('Confirm that this announcement is for all doctors.');
            }
            $publish = $pdo->prepare('INSERT INTO tmth_gp_doctor_broadcasts (admin_id, message) VALUES (?, ?)');
            $publish->execute([$adminId, $message]);
            unset($_SESSION['gp_broadcast_nonce']);
            $_SESSION['gp_broadcast_sent'] = true;
            header('Location: gp_enrollments.php#doctor-announcements', true, 303);
            exit;
        }
        if ($showInbox) {
            $inbound = $pdo->prepare('SELECT m.id, m.user_id, m.message, m.created_at, m.read_at, p.professional_name
                FROM tmth_gp_doctor_admin_messages m JOIN tmth_gp_doctor_profiles p ON p.user_id = m.user_id
                WHERE m.id < ? ORDER BY m.id DESC LIMIT 51');
            $inbound->execute([$before ?: PHP_INT_MAX]);
            $received = $inbound->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $select = $pdo->prepare($base . ' AND u.id < ? ORDER BY u.id DESC LIMIT 51');
            $select->execute([$before ?: PHP_INT_MAX]);
            $directory = $select->fetchAll(PDO::FETCH_ASSOC);
            $broadcasts = $pdo->query('SELECT message, created_at FROM tmth_gp_doctor_broadcasts
                ORDER BY id DESC LIMIT 10')->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch (InvalidArgumentException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(422);
    $error = $exception->getMessage();
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('TMTH doctor enrollment administration failed');
    if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
        http_response_code(409);
        $error = 'This BMDC registration number belongs to an existing doctor profile.';
    } else {
        http_response_code(503);
        exit('Doctor applications are temporarily unavailable.');
    }
}
require __DIR__ . '/../includes/program_staff_header.php';
?>
<h1><?= programEscape($pageTitle) ?></h1>
<p><a href="gp_enrollments.php">Doctor applications</a> · <a href="gp_enrollments.php?view=inbox">Doctor inbox</a></p>
<?php if ($error): ?><p class="notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
<?php if ($doctor): ?>
    <h2><?= programEscape($doctor['professional_name']) ?></h2>
    <dl>
        <dt>BMDC registration</dt><dd><?= programEscape($doctor['registration_number'] ?? '—') ?></dd>
        <dt>Mobile</dt><dd><?= programEscape($doctor['phone'] ?? '—') ?></dd>
        <dt>Email</dt><dd><?= programEscape($doctor['email'] ?? '—') ?></dd>
        <dt>Application</dt><dd><?= programEscape(ucfirst($doctor['application_status'] ?? 'Existing GP')) ?></dd>
    </dl>
    <form method="post" class="workflow-form">
        <input type="hidden" name="token" value="<?= programEscape($token) ?>">
        <label>Private message for the doctor<textarea name="message" maxlength="1000" required></textarea></label>
        <?php if ($doctor['application_status'] === 'pending'): ?>
            <label class="gp-create-id"><input type="checkbox" name="confirmed" value="yes"> I verified the name and registration with BMDC.</label>
            <button name="action" value="approve">Approve and grant GP access</button>
            <button name="action" value="decline">Decline application</button>
        <?php endif; ?>
        <button name="action" value="message">Publish private message</button>
    </form>
    <p><a href="gp_enrollments.php">All doctor applications</a> · <a href="gp_doctors.php?id=<?= $id ?>">Doctor profile</a></p>
    <section id="received-messages">
        <h2>Messages from this doctor</h2>
        <?php if (!$received): ?><p>No messages on this page.</p><?php endif; ?>
        <?php foreach (array_slice($received, 0, 50) as $item): ?>
            <article class="workflow-record">
                <strong><?= programEscape($item['created_at']) ?> · <?= $item['read_at'] ? 'Read' : 'Unread' ?></strong>
                <p><?= nl2br(programEscape($item['message'])) ?></p>
                <?php if (!$item['read_at']): ?>
                    <form method="post" action="?id=<?= $id ?>">
                        <input type="hidden" name="token" value="<?= programEscape($token) ?>">
                        <input type="hidden" name="message_id" value="<?= (int) $item['id'] ?>">
                        <button name="action" value="mark_read">Mark read</button>
                    </form>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
        <?php if (count($received) > 50): ?>
            <a href="?id=<?= $id ?>&amp;before=<?= (int) $received[49]['id'] ?>#received-messages">Older messages</a>
        <?php endif; ?>
    </section>
    <h2>Messages sent to this doctor</h2>
    <?php foreach ($notices as $notice): ?>
        <article class="workflow-record"><strong><?= programEscape($notice['created_at']) ?></strong>
            <p><?= nl2br(programEscape($notice['message'])) ?></p></article>
    <?php endforeach; ?>
<?php elseif ($showInbox): ?>
    <h2>Messages from doctors</h2>
    <?php if (!$received): ?><p>No doctor messages on this page.</p><?php endif; ?>
    <?php foreach (array_slice($received, 0, 50) as $item): ?>
        <article class="workflow-record">
            <strong><a href="?id=<?= (int) $item['user_id'] ?>#received-messages"><?= programEscape($item['professional_name']) ?></a></strong>
            · <?= programEscape($item['created_at']) ?> · <?= $item['read_at'] ? 'Read' : 'Unread' ?>
            <p><?= nl2br(programEscape($item['message'])) ?></p>
        </article>
    <?php endforeach; ?>
    <?php if (count($received) > 50): ?><a href="?view=inbox&amp;before=<?= (int) $received[49]['id'] ?>">Older messages</a><?php endif; ?>
<?php else: ?>
    <section id="doctor-announcements" aria-labelledby="doctor-announcement-title">
        <h2 id="doctor-announcement-title">Message all doctors</h2>
        <p>Approved doctors and pending applicants can read this announcement after verifying in chat.</p>
        <?php if ($broadcastSent): ?><p class="notice" role="status">Announcement published to the doctor chatbot.</p><?php endif; ?>
        <form method="post" class="workflow-form">
            <input type="hidden" name="token" value="<?= programEscape($token) ?>">
            <input type="hidden" name="nonce" value="<?= programEscape($broadcastNonce) ?>">
            <label>Announcement<textarea name="message" maxlength="1000" required></textarea></label>
            <label class="gp-create-id"><input type="checkbox" name="confirm_broadcast" value="yes" required> Publish to all doctor accounts in the audience.</label>
            <button name="action" value="broadcast">Publish to all doctors</button>
        </form>
        <?php if ($broadcasts): ?>
            <details>
                <summary>Recent announcements</summary>
                <?php foreach ($broadcasts as $announcement): ?>
                    <article class="workflow-record"><strong><?= programEscape($announcement['created_at']) ?></strong>
                        <p><?= nl2br(programEscape($announcement['message'])) ?></p></article>
                <?php endforeach; ?>
            </details>
        <?php endif; ?>
    </section>
    <h2>Message an individual doctor</h2>
    <?php if (!$directory): ?><p>No doctors to show.</p><?php endif; ?>
    <ul>
        <?php foreach (array_slice($directory, 0, 50) as $person): ?>
            <li><a href="?id=<?= (int) $person['id'] ?>"><?= programEscape($person['professional_name']) ?></a>
                · <?= programEscape(ucfirst($person['application_status'] ?? 'Existing GP')) ?></li>
        <?php endforeach; ?>
    </ul>
    <?php if (count($directory) > 50): ?><p><a href="?before=<?= (int) $directory[49]['id'] ?>">Older entries</a></p><?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>

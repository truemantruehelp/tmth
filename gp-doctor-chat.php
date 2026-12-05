<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/gp_chat_accounts.php';
require_once __DIR__ . '/includes/program_notifications.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['tmth_chat_token'])
    || !hash_equals($_SESSION['tmth_chat_token'], (string) filter_input(INPUT_POST, 'token'))) {
    http_response_code(403);
    exit(json_encode(['error' => 'Refresh the chat and try again.']));
}

$action = (string) filter_input(INPUT_POST, 'action');
$reply = ['message' => 'Choose a doctor service.'];
if ($action === 'status') $reply['message'] = 'Your doctor account is shown below.';
try {
    if ($action === 'register' || $action === 'lookup') {
        if (!gpChatRate($pdo, 'ip:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 15)) {
            throw new InvalidArgumentException('Too many requests. Please try again later.');
        }
        $email = null;
        $account = null;
        if ($action === 'register') {
            $name = trim((string) filter_input(INPUT_POST, 'name'));
            $registration = strtoupper(trim((string) filter_input(INPUT_POST, 'registration')));
            $phone = gpChatMobile((string) filter_input(INPUT_POST, 'phone'));
            $email = strtolower(trim((string) filter_input(INPUT_POST, 'email')));
            if (!preg_match('/\A[^\p{C}]{2,100}\z/u', $name)
                || !preg_match('/\A[A-Z0-9][A-Z0-9 .\/-]{1,59}\z/', $registration)
                || !$phone || strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Check your name, BMDC registration number, Bangladesh mobile number and email.');
            }
            $account = compact('name', 'registration', 'phone', 'email');
        } else {
            $account = gpChatIdentifier($pdo, (string) filter_input(INPUT_POST, 'identifier'));
            $email = $account['email'] ?? null;
        }

        if (!$email) {
            unset($_SESSION['gp_chat_verified'], $_SESSION['gp_chat_challenge']);
            $reply = ['error' => 'If a matching doctor account exists, a code can be sent to its registered email. Check the details and try again.'];
        } elseif (!gpChatRate($pdo, 'mail:' . strtolower($email), 4)) {
            throw new InvalidArgumentException('Too many verification code requests. Please wait before requesting another code.');
        } else {
            unset($_SESSION['gp_chat_verified'], $_SESSION['gp_chat_challenge']);
            $code = (string) random_int(10000000, 99999999);
            $secret = bin2hex(random_bytes(32));
            $_SESSION['gp_chat_challenge'] = [
                'action' => $action, 'account' => $account, 'secret' => $secret,
                'hash' => hash_hmac('sha256', $code, $secret), 'expires' => time() + 600, 'tries' => 0,
            ];
            // Persist the challenge before SMTP can time out or close the request.
            session_write_close();
            $sent = sendTmthEmail(tmthMailConfig(), $email, 'TMTH doctor verification code',
                'Your TMTH doctor verification code is ' . $code . '. It expires in 10 minutes.');
            $reply = ['step' => 'code', 'message' => $sent
                ? ($action === 'register'
                    ? 'Enter the verification code sent to the email you provided. It expires in 10 minutes. Use the latest code if you requested more than one.'
                    : 'If we found a matching doctor account, a code was sent to its registered email. Enter the latest code to continue.')
                : 'Email delivery could not be confirmed. If you received a code, enter it now. Otherwise start the doctor registration or status check again.'];
        }
    } elseif ($action === 'verify') {
        $challenge = $_SESSION['gp_chat_challenge'] ?? null;
        $code = (string) filter_input(INPUT_POST, 'code');
        if (!$challenge || $challenge['expires'] <= time() || $challenge['tries'] >= 5) {
            unset($_SESSION['gp_chat_challenge']);
            throw new InvalidArgumentException('The code expired or is unavailable. Start again.');
        }
        $_SESSION['gp_chat_challenge']['tries']++;
        if (!preg_match('/\A[0-9]{8}\z/', $code)
            || !hash_equals($challenge['hash'], hash_hmac('sha256', $code, $challenge['secret']))) {
            throw new InvalidArgumentException('Check the verification code and try again.');
        }
        unset($_SESSION['gp_chat_challenge']);
        $account = $challenge['account'];
        if ($challenge['action'] === 'register') {
            $pdo->beginTransaction();
            $check = $pdo->prepare('SELECT id FROM users WHERE email = ? OR phone IN (?, ?, ?) LIMIT 1');
            $check->execute([$account['email'], $account['phone'], '+88' . $account['phone'], '88' . $account['phone']]);
            if ($check->fetchColumn()) {
                throw new InvalidArgumentException('These details cannot be registered here. Try Doctor status or contact TMTH.');
            }
            $new = $pdo->prepare("INSERT INTO users (name, email, phone, password, role, status, is_guest)
                VALUES (?, ?, ?, ?, 'user', 'inactive', 0)");
            $new->execute([$account['name'], $account['email'], $account['phone'],
                password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT)]);
            $userId = (int) $pdo->lastInsertId();
            $profile = $pdo->prepare('INSERT INTO tmth_gp_doctor_profiles (user_id, professional_name) VALUES (?, ?)');
            $profile->execute([$userId, $account['name']]);
            $pdo->prepare('INSERT INTO tmth_gp_enrollments (user_id, requested_registration) VALUES (?, ?)')
                ->execute([$userId, $account['registration']]);
            $pdo->commit();
            $config = tmthMailConfig();
            sendTmthEmail($config, $config['notification_email'] ?? '', 'New TMTH doctor registration',
                "A doctor registration is awaiting review. Sign in to TMTH and open Doctor applications.\nhttps://tmth.online/admin/gp_enrollments.php");
            $reply['message'] = 'Your registration is pending review. Use your mobile number or BMDC registration number in Doctor status to check for updates.';
        } else {
            $userId = (int) $account['id'];
            $reply['message'] = 'Verified. Your doctor account is shown below.';
        }
        session_regenerate_id(true);
        $_SESSION['gp_chat_verified'] = ['user' => $userId, 'expires' => time() + 900];
        $action = 'status';
    } elseif ($action === 'end') {
        unset($_SESSION['gp_chat_verified'], $_SESSION['gp_chat_challenge']);
        $reply['message'] = 'The private doctor session is closed.';
    }

    if (in_array($action, ['status', 'profile', 'password', 'message_admin'], true)) {
        $verified = $_SESSION['gp_chat_verified'] ?? null;
        if (!$verified || $verified['expires'] <= time()) {
            unset($_SESSION['gp_chat_verified']);
            throw new InvalidArgumentException('Verify your doctor account again.');
        }
        $userId = $verified['user'];
        $lookup = $pdo->prepare("SELECT p.*, a.status AS enrollment, u.status AS account_status, u.created_at AS account_created_at,
                EXISTS (SELECT 1 FROM tmth_program_staff s WHERE s.user_id = u.id AND s.program = 'gp') AS gp
            FROM tmth_gp_doctor_profiles p JOIN users u ON u.id = p.user_id
            LEFT JOIN tmth_gp_enrollments a ON a.user_id = u.id
            WHERE p.user_id = ? AND u.role = 'user' AND COALESCE(u.is_guest, 0) = 0");
        $pdo->beginTransaction();
        if ($action !== 'status') {
            $lock = $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
            $lock->execute([$userId]);
        }
        $lookup->execute([$userId]);
        $doctor = $lookup->fetch(PDO::FETCH_ASSOC);
        if (!$doctor) {
            throw new InvalidArgumentException('This doctor account is unavailable.');
        }
        $approved = $doctor['gp'] && $doctor['account_status'] === 'active' && $doctor['verified_at'] !== null;
        $canMessage = in_array($doctor['enrollment'], ['pending', 'approved', 'declined'], true)
            || ($doctor['gp'] && $doctor['account_status'] === 'active');
        $newAdminMessage = false;
        if ($action === 'message_admin') {
            $message = trim((string) filter_input(INPUT_POST, 'message'));
            $submission = (string) filter_input(INPUT_POST, 'submission_key');
            if (!$canMessage || !preg_match('/\A[a-f0-9]{32}\z/', $submission)
                || !preg_match('/\A[^\x00]{1,1000}\z/us', $message)) {
                throw new InvalidArgumentException('Enter a message of up to 1,000 characters.');
            }
            $check = $pdo->prepare('SELECT id FROM tmth_gp_doctor_admin_messages WHERE user_id = ? AND submission_key = ?');
            $check->execute([$userId, $submission]);
            if (!$check->fetchColumn()) {
                if (!gpChatRate($pdo, 'doctor-message:' . $userId, 8)) {
                    throw new InvalidArgumentException('Too many messages this hour. Please try again later.');
                }
                $save = $pdo->prepare('INSERT INTO tmth_gp_doctor_admin_messages (user_id, submission_key, message) VALUES (?, ?, ?)');
                $save->execute([$userId, $submission, $message]);
                $newAdminMessage = true;
            }
            $reply['message'] = 'Your message is saved in the TMTH admin inbox.';
        }
        if ($action === 'password' || $action === 'profile') {
            if (!$approved) {
                throw new InvalidArgumentException('This feature is available after approval.');
            }
            if ($action === 'password' && $doctor['enrollment'] === 'approved') {
                $password = (string) filter_input(INPUT_POST, 'new_password');
                if (strlen($password) < 12 || strlen($password) > 72 || trim($password) !== $password || str_contains($password, "\0")) {
                    throw new InvalidArgumentException('Choose a password from 12 to 72 bytes without leading or trailing spaces.');
                }
                $save = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
                $save->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
                $reply['message'] = 'Password saved. Sign in to the doctor dashboard with your mobile number or BMDC registration number.';
            } elseif ($action === 'profile') {
                $editable = ['qualifications', 'specialty', 'designation', 'availability', 'work_email', 'work_phone'];
                $pending = $pdo->prepare('SELECT proposed_fields FROM tmth_gp_doctor_profile_requests WHERE user_id = ?');
                $pending->execute([$userId]);
                $previous = $pending->fetchColumn();
                $proposal = $previous ? json_decode($previous, true, 512, JSON_THROW_ON_ERROR) : [];
                $fields = gpChatProfileFields();
                foreach ($fields as $key => [$label, $limit]) {
                    if (!array_key_exists($key, $proposal)) {
                        $proposal[$key] = $doctor[$key];
                    }
                    if (!in_array($key, $editable, true)) {
                        continue;
                    }
                    $value = trim((string) filter_input(INPUT_POST, $key));
                    if (!preg_match('/\A[^\x00]{0,' . $limit . '}\z/us', $value)
                        || ($key === 'work_email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL))) {
                        throw new InvalidArgumentException('Check ' . $label . '.');
                    }
                    $proposal[$key] = $value === '' ? null : $value;
                }
                // Keep the field order used by the existing administrator approval form.
                $ordered = [];
                foreach ($fields as $key => $spec) {
                    $ordered[$key] = $proposal[$key];
                }
                $save = $pdo->prepare('INSERT INTO tmth_gp_doctor_profile_requests (user_id, request_key, proposed_fields)
                    VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE request_key = VALUES(request_key),
                    proposed_fields = VALUES(proposed_fields)');
                $save->execute([$userId, bin2hex(random_bytes(16)), json_encode($ordered, JSON_THROW_ON_ERROR)]);
                $reply['message'] = 'Your profile changes were sent for administrator review.';
            }
        }
        $pending = $pdo->prepare('SELECT proposed_fields FROM tmth_gp_doctor_profile_requests WHERE user_id = ?');
        $pending->execute([$userId]);
        $request = $pending->fetchColumn();
        $noticePage = $action === 'status'
            ? (filter_input(INPUT_POST, 'notice_page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]) ?: 0)
            : 0;
        $notices = $pdo->prepare("SELECT message, created_at, audience FROM (
            SELECT id, message, created_at, 'private' AS audience FROM tmth_gp_doctor_notices WHERE user_id = ?
            UNION ALL
            SELECT id, message, created_at, 'sent' AS audience FROM tmth_gp_doctor_admin_messages WHERE user_id = ?
            UNION ALL
            SELECT id, message, created_at, 'all' AS audience FROM tmth_gp_doctor_broadcasts
            WHERE ? = 1 AND created_at >= ?
        ) AS inbox ORDER BY created_at DESC, id DESC, audience LIMIT 51 OFFSET ?");
        $broadcastAudience = $doctor['enrollment'] === 'pending'
            || ($doctor['account_status'] === 'active' && (bool) $doctor['gp'] && $doctor['enrollment'] !== 'declined');
        $notices->bindValue(1, $userId, PDO::PARAM_INT);
        $notices->bindValue(2, $userId, PDO::PARAM_INT);
        $notices->bindValue(3, (int) $broadcastAudience, PDO::PARAM_INT);
        $notices->bindValue(4, $doctor['account_created_at']);
        $notices->bindValue(5, $noticePage * 50, PDO::PARAM_INT);
        $notices->execute();
        $inbox = $notices->fetchAll(PDO::FETCH_ASSOC);
        $certificates = $pdo->prepare('SELECT certificate_id, service_role, served_from, served_until
            FROM tmth_gp_service_certificates WHERE doctor_id = ? ORDER BY id DESC LIMIT 50');
        $certificates->execute([$userId]);
        $editable = array_flip(['qualifications', 'specialty', 'designation', 'availability', 'work_email', 'work_phone']);
        $reply['dashboard'] = [
            'secondsRemaining' => max(0, $verified['expires'] - time()),
            'name' => $doctor['professional_name'], 'status' => $approved ? 'Approved'
                : ($doctor['enrollment'] === 'declined' ? 'Declined' : ($doctor['enrollment'] === 'pending' ? 'Pending review' : 'Access inactive')),
            'messageKey' => $canMessage ? bin2hex(random_bytes(16)) : null,
            'canPassword' => $approved && $doctor['enrollment'] === 'approved',
            'profile' => $approved ? array_intersect_key(($request ? json_decode($request, true, 512, JSON_THROW_ON_ERROR) : []) + $doctor, $editable) : null,
            'profilePending' => $request !== false,
            'notices' => array_slice($inbox, 0, 50), 'noticePage' => $noticePage, 'moreNotices' => count($inbox) > 50,
            'certificates' => $certificates->fetchAll(PDO::FETCH_ASSOC),
        ];
        $pdo->commit();
        if ($newAdminMessage) {
            $config = tmthMailConfig();
            $notified = sendTmthEmail($config, $config['notification_email'] ?? '', 'New TMTH doctor message',
                "A doctor sent a private message. Sign in to TMTH to read it:\nhttps://tmth.online/admin/gp_enrollments.php?id=" . $userId);
            $reply['message'] .= $notified ? ' The mail server accepted the admin notification.'
                : ' Email notification could not be confirmed.';
        }
    }
} catch (InvalidArgumentException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(422);
    $reply = ['error' => $exception->getMessage()];
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $duplicate = $exception instanceof PDOException && (int) ($exception->errorInfo[1] ?? 0) === 1062;
    http_response_code($duplicate ? 409 : 503);
    if (!$duplicate) error_log('TMTH doctor chat account operation failed');
    $reply = ['error' => $duplicate ? 'These details cannot be registered here. Try Doctor status or contact TMTH.'
        : 'Doctor services are temporarily unavailable.'];
}
echo json_encode($reply, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);

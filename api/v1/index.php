<?php
require_once __DIR__ . '/bootstrap.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$path = tmthApiRequestPath();
$segments = array_values(array_filter(explode('/', trim($path, '/')), 'strlen'));
$body = [];

if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
    header('Allow: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    tmthApiError(405, 'method_not_allowed', 'This endpoint does not support that HTTP method.');
}
if (count($segments) > 4) {
    tmthApiError(404, 'not_found', 'API endpoint not found.');
}

try {
    $isAuthRoute = ($segments[0] ?? '') === 'auth';
    $rateScope = $isAuthRoute ? 'auth' : (in_array(($segments[0] ?? ''), ['applications', 'program-requests', 'donations', 'chat'], true)
        ? (string) $segments[0] : 'public');
    $rateLimit = $rateScope === 'auth' ? 12 : ($rateScope === 'public' ? 180 : 20);
    if ($method === 'POST' && in_array(($segments[1] ?? ''), ['login', 'register'], true)) {
        $rateLimit = 8;
    }
    tmthApiRateLimit($pdo, $rateScope, $rateLimit);

    $isStoryMediaUpload = $method === 'POST' && count($segments) === 3
        && ($segments[0] ?? '') === 'applicant-stories'
        && ctype_digit((string) ($segments[1] ?? ''))
        && ($segments[2] ?? '') === 'media';
    if ($isStoryMediaUpload) {
        $uploadLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        if ($uploadLength > 26 * 1024 * 1024) {
            tmthApiError(413, 'payload_too_large', 'Media upload request must not exceed 26 MB.');
        }
        if (!str_starts_with($contentType, 'multipart/form-data;')) {
            tmthApiError(415, 'unsupported_media_type', 'Upload media as multipart/form-data.');
        }
    } elseif (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        $body = tmthApiJsonBody();
    }

    if ($segments === ['health'] && $method === 'GET') {
        $pdo->query('SELECT 1')->fetchColumn();
        tmthApiOk(['service' => 'TMTH API', 'version' => 'v1', 'status' => 'ok']);
    }

    if ($segments === ['site'] && $method === 'GET') {
        require_once __DIR__ . '/../../includes/site_settings.php';
        $siteName = tmthSiteSetting($pdo, 'site_name', defined('SITE_NAME') ? SITE_NAME : 'True Man True Help');
        $siteDescription = tmthSiteSetting($pdo, 'site_description', 'Support TMTH campaigns, healthcare, education and emergency relief.');
        tmthApiOk(['name' => $siteName, 'description' => $siteDescription]);
    }

    if ($segments === ['categories'] && $method === 'GET') {
        $query = $pdo->query(
            "SELECT id, name, description, parent_id
             FROM categories WHERE status = 'active' ORDER BY name, id"
        );
        tmthApiOk(['items' => $query->fetchAll()]);
    }

    if ($segments === ['campaigns'] && $method === 'GET') {
        $limit = min(50, max(1, (int) ($_GET['limit'] ?? 20)));
        $offset = max(0, min(10000, (int) ($_GET['offset'] ?? 0)));
        $query = $pdo->prepare(
            "SELECT c.id, c.title, c.short_description, c.description, c.goal_amount,
                    c.raised_amount, c.image, c.start_date, c.end_date, c.featured,
                    cat.name AS category_name, c.created_at, c.updated_at
             FROM campaigns AS c LEFT JOIN categories AS cat ON cat.id = c.category_id
             WHERE c.status = 'active'
             ORDER BY c.featured DESC, c.created_at DESC, c.id DESC LIMIT ? OFFSET ?"
        );
        $query->bindValue(1, $limit, PDO::PARAM_INT);
        $query->bindValue(2, $offset, PDO::PARAM_INT);
        $query->execute();
        $items = $query->fetchAll();
        foreach ($items as &$campaign) {
            $campaign['image_url'] = !empty($campaign['image'])
                ? rtrim((string) SITE_URL, '/') . '/' . ltrim((string) $campaign['image'], '/')
                : null;
        }
        unset($campaign);
        tmthApiOk(['items' => $items, 'pagination' => ['limit' => $limit, 'offset' => $offset]]);
    }

    if (($segments[0] ?? '') === 'campaigns' && isset($segments[1]) && count($segments) === 2 && $method === 'GET') {
        $campaignId = tmthApiInteger($segments[1], 'id', 1, PHP_INT_MAX);
        $query = $pdo->prepare(
            "SELECT c.id, c.title, c.short_description, c.description, c.goal_amount,
                    c.raised_amount, c.image, c.start_date, c.end_date, c.status,
                    cat.name AS category_name, c.created_at, c.updated_at
             FROM campaigns AS c LEFT JOIN categories AS cat ON cat.id = c.category_id
             WHERE c.id = ? AND c.status IN ('active','completed') LIMIT 1"
        );
        $query->execute([$campaignId]);
        $campaign = $query->fetch();
        if (!$campaign) {
            tmthApiError(404, 'not_found', 'Campaign not found.');
        }
        $campaign['image_url'] = !empty($campaign['image'])
            ? rtrim((string) SITE_URL, '/') . '/' . ltrim((string) $campaign['image'], '/')
            : null;
        tmthApiOk($campaign);
    }

    if ($segments === ['doctors'] && $method === 'GET') {
        $limit = min(100, max(1, (int) ($_GET['limit'] ?? 30)));
        $query = $pdo->prepare(
            "SELECT p.professional_name AS name, p.qualifications, p.specialty,
                    p.designation, p.registration_number, p.joined_on,
                    p.service_mode, p.availability
             FROM tmth_gp_doctor_profiles AS p
             JOIN users AS u ON u.id = p.user_id AND u.status = 'active'
             JOIN tmth_program_staff AS s ON s.user_id = p.user_id AND s.program = 'gp'
             WHERE p.verified_at IS NOT NULL
             ORDER BY p.professional_name LIMIT ?"
        );
        $query->bindValue(1, $limit, PDO::PARAM_INT);
        $query->execute();
        tmthApiOk(['items' => $query->fetchAll()]);
    }

    if ($segments === ['new-applicants'] && $method === 'GET') {
        $limit = min(30, max(1, (int) ($_GET['limit'] ?? 20)));
        $query = $pdo->prepare(
            "SELECT id, display_name, summary, published_at
             FROM tmth_applicant_stories
             WHERE status = 'approved' AND published_at IS NOT NULL
             ORDER BY published_at DESC, id DESC LIMIT ?"
        );
        $query->bindValue(1, $limit, PDO::PARAM_INT);
        $query->execute();
        $stories = $query->fetchAll();
        $mediaQuery = $pdo->prepare(
            "SELECT id, story_id, media_type, mime_type, alt_text, sort_order
             FROM tmth_applicant_story_media WHERE story_id = ?
             ORDER BY sort_order, id"
        );
        foreach ($stories as &$story) {
            $mediaQuery->execute([(int) $story['id']]);
            $media = $mediaQuery->fetchAll();
            foreach ($media as &$item) {
                $item['url'] = rtrim((string) SITE_URL, '/') . '/new_applicant_media.php?media=' . (int) $item['id'];
            }
            unset($item);
            $story['media'] = $media;
            $story['support_url'] = rtrim((string) SITE_URL, '/') . '/campaigns.php';
        }
        unset($story);
        tmthApiOk(['items' => $stories]);
    }

    if ($segments === ['auth', 'register'] && $method === 'POST') {
        $name = tmthApiString($body, 'name', 100, true);
        $email = strtolower((string) tmthApiString($body, 'email', 100, true));
        $phone = tmthApiString($body, 'phone', 20);
        $password = tmthApiString($body, 'password', 128, true);
        $deviceName = tmthApiString($body, 'device_name', 80);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            tmthApiError(422, 'validation_error', 'Enter a valid email address.', ['field' => 'email']);
        }
        if ($phone !== null && !preg_match('/\\A01[3-9][0-9]{8}\\z/', $phone)) {
            tmthApiError(422, 'validation_error', 'Enter a valid Bangladesh mobile number.', ['field' => 'phone']);
        }
        if (strlen((string) $password) < 10) {
            tmthApiError(422, 'validation_error', 'Password must contain at least 10 characters.', ['field' => 'password']);
        }
        $duplicate = $pdo->prepare('SELECT id FROM users WHERE email = ? OR (? IS NOT NULL AND phone = ?) LIMIT 1');
        $duplicate->execute([$email, $phone, $phone]);
        if ($duplicate->fetchColumn()) {
            tmthApiError(409, 'account_exists', 'An account already uses that email address or phone number.');
        }
        $token = bin2hex(random_bytes(32));
        $expiresAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+30 days');
        try {
            $pdo->beginTransaction();
            $insert = $pdo->prepare(
                "INSERT INTO users (name, email, phone, password, role, status, is_guest)
                 VALUES (?, ?, ?, ?, 'user', 'active', 0)"
            );
            $insert->execute([$name, $email, $phone, password_hash((string) $password, PASSWORD_DEFAULT)]);
            $userId = (int) $pdo->lastInsertId();
            $saveToken = $pdo->prepare(
                'INSERT INTO tmth_api_tokens (user_id, token_hash, device_name, expires_at)
                 VALUES (?, ?, ?, ?)'
            );
            $saveToken->execute([$userId, hash('sha256', $token), $deviceName, $expiresAt->format('Y-m-d H:i:s')]);
            $pdo->commit();
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ((string) $exception->getCode() === '23000') {
                tmthApiError(409, 'account_exists', 'An account already uses that email address or phone number.');
            }
            throw $exception;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        tmthApiOk([
            'access_token' => $token,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->format(DateTimeInterface::ATOM),
            'user' => ['id' => $userId, 'name' => $name, 'email' => $email, 'phone' => $phone, 'role' => 'user'],
        ], 201);
    }

    if ($segments === ['auth', 'login'] && $method === 'POST') {
        $login = tmthApiString($body, 'login', 254, true);
        $password = tmthApiString($body, 'password', 128, true);
        $deviceName = tmthApiString($body, 'device_name', 80);
        $query = $pdo->prepare(
            'SELECT id, name, email, phone, password, role, status, is_guest
             FROM users WHERE email = ? OR phone = ? LIMIT 1'
        );
        $query->execute([$login, $login]);
        $user = $query->fetch();
        if (!$user || $user['status'] !== 'active' || (int) $user['is_guest'] === 1 ||
            !password_verify((string) $password, (string) $user['password'])) {
            tmthApiError(401, 'invalid_credentials', 'Email/phone or password is incorrect.');
        }
        $token = bin2hex(random_bytes(32));
        $expiresAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+30 days');
        $saveToken = $pdo->prepare(
            'INSERT INTO tmth_api_tokens (user_id, token_hash, device_name, expires_at)
             VALUES (?, ?, ?, ?)'
        );
        $saveToken->execute([(int) $user['id'], hash('sha256', $token), $deviceName, $expiresAt->format('Y-m-d H:i:s')]);
        unset($user['password'], $user['status'], $user['is_guest']);
        tmthApiOk([
            'access_token' => $token,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->format(DateTimeInterface::ATOM),
            'user' => $user,
        ]);
    }

    if ($segments === ['auth', 'me'] && $method === 'GET') {
        tmthApiOk(tmthApiCurrentUser($pdo));
    }

    if ($segments === ['auth', 'logout'] && $method === 'POST') {
        $user = tmthApiCurrentUser($pdo);
        $authorization = tmthApiHeader('Authorization');
        preg_match('/\\ABearer\\s+([A-Fa-f0-9]{64})\\z/', $authorization, $match);
        $revoke = $pdo->prepare(
            'UPDATE tmth_api_tokens SET revoked_at = UTC_TIMESTAMP()
             WHERE user_id = ? AND token_hash = ? AND revoked_at IS NULL'
        );
        $revoke->execute([(int) $user['id'], hash('sha256', strtolower($match[1]))]);
        tmthApiOk(['logged_out' => true]);
    }

    if ($segments === ['applications'] && $method === 'POST') {
        $mobile = tmthApiString($body, 'mobile', 15, true);
        if (!preg_match('/\\A01[3-9][0-9]{8}\\z/', (string) $mobile)) {
            tmthApiError(422, 'validation_error', 'Enter a valid Bangladesh mobile number.', ['field' => 'mobile']);
        }
        $name = tmthApiString($body, 'name', 100);
        $address = tmthApiString($body, 'address', 2000);
        $purpose = tmthApiString($body, 'fund_purpose', 50);
        $story = tmthApiString($body, 'story', 10000);
        $refName = tmthApiString($body, 'ref_name', 100);
        $age = null;
        if (isset($body['age']) && $body['age'] !== '') {
            $age = tmthApiInteger($body['age'], 'age', 1, 125);
        }
        $urgent = filter_var($body['urgent'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        $save = $pdo->prepare(
            "INSERT INTO applications
             (name, age, address, mobile, fund_purpose, story, urgent, id_card, photo, proof, ref_name, status, application_date)
             VALUES (?, ?, ?, ?, ?, ?, ?, NULL, NULL, NULL, ?, 'pending', UTC_TIMESTAMP())"
        );
        $save->execute([$name, $age, $address, $mobile, $purpose, $story, $urgent, $refName]);
        tmthApiOk([
            'application_id' => (int) $pdo->lastInsertId(),
            'status' => 'pending',
            'message' => 'Your application was submitted. TMTH will contact you using the mobile number provided.',
        ], 201);
    }

    if ($segments === ['program-requests'] && $method === 'POST') {
        $program = tmthApiString($body, 'program', 16, true);
        if (!in_array($program, ['gp', 'training'], true)) {
            tmthApiError(422, 'validation_error', 'Program must be gp or training.', ['field' => 'program']);
        }
        $name = tmthApiString($body, 'applicant_name', 100, true);
        $phone = tmthApiString($body, 'phone', 16, true);
        if (!preg_match('/\\A01[3-9][0-9]{8}\\z/', (string) $phone)) {
            tmthApiError(422, 'validation_error', 'Enter a valid Bangladesh mobile number.', ['field' => 'phone']);
        }
        $requestKey = bin2hex(random_bytes(32));
        $pdo->beginTransaction();
        try {
            $save = $pdo->prepare(
                "INSERT INTO tmth_program_requests (program, applicant_name, phone, status, submission_key)
                 VALUES (?, ?, ?, 'new', ?)"
            );
            $save->execute([$program, $name, $phone, $requestKey]);
            $requestId = (int) $pdo->lastInsertId();
            if ($program === 'training') {
                $email = tmthApiString($body, 'email', 254);
                if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    tmthApiError(422, 'validation_error', 'Enter a valid email address.', ['field' => 'email']);
                }
                $locality = tmthApiString($body, 'locality', 120, true);
                $education = tmthApiString($body, 'education', 120, true);
                $experience = tmthApiString($body, 'experience', 32, true);
                $availability = tmthApiString($body, 'availability', 120, true);
                $motivation = tmthApiString($body, 'motivation', 5000, true);
                $extra = $pdo->prepare(
                    'INSERT INTO tmth_training_applications
                     (request_id, email, locality, education, experience, availability, motivation)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $extra->execute([$requestId, $email, $locality, $education, $experience, $availability, $motivation]);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        tmthApiOk(['request_id' => $requestId, 'program' => $program, 'status' => 'new'], 201);
    }

    if ($segments === ['donations'] && $method === 'POST') {
        $user = tmthApiCurrentUser($pdo, false);
        $campaignId = null;
        if (isset($body['campaign_id']) && $body['campaign_id'] !== '') {
            $campaignId = tmthApiInteger($body['campaign_id'], 'campaign_id', 1, PHP_INT_MAX);
            $campaignCheck = $pdo->prepare("SELECT id FROM campaigns WHERE id = ? AND status = 'active' LIMIT 1");
            $campaignCheck->execute([$campaignId]);
            if (!$campaignCheck->fetchColumn()) {
                tmthApiError(404, 'campaign_not_found', 'The selected campaign is not available.');
            }
        }
        $amount = $body['amount'] ?? null;
        if (!is_numeric($amount) || (float) $amount <= 0 || (float) $amount > 10000000 ||
            round((float) $amount, 2) !== (float) $amount) {
            tmthApiError(422, 'validation_error', 'Enter a positive donation amount with up to two decimal places.', ['field' => 'amount']);
        }
        $method = tmthApiString($body, 'payment_method', 20, true);
        if (!in_array($method, ['bikash', 'bank_transfer'], true)) {
            tmthApiError(422, 'payment_not_supported', 'Use bKash or bank transfer. Online card payments are not enabled.');
        }
        $name = tmthApiString($body, 'donor_name', 100) ?? ($user['name'] ?? null);
        $email = tmthApiString($body, 'donor_email', 100) ?? ($user['email'] ?? null);
        $phone = tmthApiString($body, 'donor_phone', 20) ?? ($user['phone'] ?? null);
        if (!$name || (!$email && !$phone)) {
            tmthApiError(422, 'contact_required', 'Provide a donor name and an email address or phone number.');
        }
        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            tmthApiError(422, 'validation_error', 'Enter a valid donor email address.', ['field' => 'donor_email']);
        }
        $transactionId = tmthApiString($body, 'transaction_id', 255);
        if ($method === 'bikash' && !$transactionId) {
            tmthApiError(422, 'validation_error', 'Enter the bKash transaction reference.', ['field' => 'transaction_id']);
        }
        $message = tmthApiString($body, 'message', 2000);
        $anonymous = filter_var($body['is_anonymous'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        $save = $pdo->prepare(
            "INSERT INTO donations
             (campaign_id, donor_id, donor_name, donor_email, donor_phone, amount, payment_method,
              transaction_id, status, is_anonymous, message, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, UTC_TIMESTAMP())"
        );
        $save->execute([
            $campaignId, $user['id'] ?? null, $name, $email, $phone,
            number_format((float) $amount, 2, '.', ''), $method, $transactionId, $anonymous, $message,
        ]);
        tmthApiOk([
            'donation_id' => (int) $pdo->lastInsertId(),
            'status' => 'pending',
            'message' => 'Donation recorded as pending. TMTH will confirm it after verifying the payment.',
        ], 201);
    }

    if ($segments === ['me', 'donations'] && $method === 'GET') {
        $user = tmthApiCurrentUser($pdo);
        $limit = min(50, max(1, (int) ($_GET['limit'] ?? 20)));
        $offset = max(0, min(10000, (int) ($_GET['offset'] ?? 0)));
        $query = $pdo->prepare(
            'SELECT d.id, d.amount, d.status, d.created_at, d.payment_method, d.is_anonymous,
                    c.title AS campaign_title
             FROM donations AS d LEFT JOIN campaigns AS c ON c.id = d.campaign_id
             WHERE d.donor_id = ? ORDER BY d.created_at DESC, d.id DESC LIMIT ? OFFSET ?'
        );
        $query->bindValue(1, (int) $user['id'], PDO::PARAM_INT);
        $query->bindValue(2, $limit, PDO::PARAM_INT);
        $query->bindValue(3, $offset, PDO::PARAM_INT);
        $query->execute();
        tmthApiOk(['items' => $query->fetchAll(), 'pagination' => ['limit' => $limit, 'offset' => $offset]]);
    }

    if ($segments === ['chat', 'ask'] && $method === 'POST') {
        $question = tmthApiString($body, 'question', 1200, true);
        if (preg_match('/password|passcode|\\botp\\b|পাসওয়ার্ড|ওটিপি/iu', (string) $question)) {
            tmthApiError(422, 'sensitive_query', 'Do not send passwords or verification codes to the chatbot.');
        }
        require_once __DIR__ . '/../../includes/tmth_assistant.php';
        $bangla = (bool) preg_match('/[\\x{0980}-\\x{09FF}]/u', (string) $question);
        $topics = tmthTopicAnswers($pdo, (string) $question);
        if (!$topics) {
            tmthApiOk([
                'text' => $bangla
                    ? 'TMTH-এর সেবা, অনুদান, ক্যাম্পেইন বা যোগাযোগের বিষয়ে প্রশ্ন করুন।'
                    : 'Ask about TMTH programmes, donations, campaigns, or contact details.',
                'links' => [],
            ]);
        }
        if ($topics[0]['bangla'] !== null) {
            $topics = array_values(array_filter($topics, static fn(array $topic): bool =>
                $topic['score'] === $topics[0]['score'] && $topic['bangla'] !== null));
            $text = implode("\n\n", array_column($topics, $bangla ? 'bangla' : 'summary'));
        } else {
            $text = tmthHostedAnswer($topics, $bangla)
                ?? implode("\n\n", array_column($topics, 'summary'));
        }
        tmthApiOk([
            'text' => $text,
            'links' => array_map(static fn(array $topic): array => [
                'label' => $topic['title'],
                'url' => rtrim((string) SITE_URL, '/') . '/' . ltrim((string) $topic['link'], '/'),
            ], $topics),
        ]);
    }

    require_once __DIR__ . '/extended.php';
    tmthApiExtended($pdo, $method, $segments, $body);
    tmthApiError(404, 'not_found', 'API endpoint not found.');
} catch (PDOException $exception) {
    error_log('TMTH API database operation failed');
    tmthApiError(503, 'temporarily_unavailable', 'The API is temporarily unavailable.');
} catch (Throwable $exception) {
    error_log('TMTH API request failed: ' . get_class($exception));
    tmthApiError(500, 'internal_error', 'The API could not complete this request.');
}

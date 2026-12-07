<?php
declare(strict_types=1);

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
$allowedOrigins = array_values(array_filter(array_map('trim', explode(',', (string) getenv('TMTH_API_ALLOWED_ORIGINS')))));
if ($origin !== '' && in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
}
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Authorization, Content-Type, Idempotency-Key');
header('Access-Control-Max-Age: 600');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../../includes/config.php';
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

function tmthApiResponse(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
    exit;
}

function tmthApiOk(array $data, int $status = 200): never
{
    tmthApiResponse($status, ['success' => true, 'data' => $data]);
}

function tmthApiError(int $status, string $code, string $message, array $details = []): never
{
    $error = ['code' => $code, 'message' => $message];
    if ($details) {
        $error['details'] = $details;
    }
    tmthApiResponse($status, ['success' => false, 'error' => $error]);
}

function tmthApiRequestPath(): string
{
    $requestPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    $mount = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/api/v1/index.php'))), '/');
    if ($mount !== '' && $mount !== '.' && str_starts_with($requestPath, $mount)) {
        $requestPath = substr($requestPath, strlen($mount));
    } elseif (preg_match('#/api/v1(?:/|$)#', $requestPath, $match, PREG_OFFSET_CAPTURE)) {
        $requestPath = substr($requestPath, $match[0][1] + strlen($match[0][0]) - 1);
    }
    return '/' . trim($requestPath, '/');
}

function tmthApiJsonBody(): array
{
    $length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($length > 1048576) {
        tmthApiError(413, 'payload_too_large', 'Request body must not exceed 1 MB.');
    }
    if ($length === 0) {
        return [];
    }
    $contentType = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
    if ($contentType !== 'application/json') {
        tmthApiError(415, 'unsupported_media_type', 'Send request data as application/json.');
    }
    $raw = file_get_contents('php://input');
    $body = json_decode(is_string($raw) ? $raw : '', true);
    if (!is_array($body) || array_is_list($body)) {
        tmthApiError(400, 'invalid_json', 'Request body must be a JSON object.');
    }
    return $body;
}

function tmthApiString(array $body, string $key, int $maxLength, bool $required = false): ?string
{
    $value = $body[$key] ?? null;
    if ($value === null || $value === '') {
        if ($required) {
            tmthApiError(422, 'validation_error', 'A required field is missing.', ['field' => $key]);
        }
        return null;
    }
    $length = function_exists('mb_strlen') ? mb_strlen((string) $value, 'UTF-8') : strlen((string) $value);
    if (!is_string($value) || !preg_match('//u', $value) || $length > $maxLength) {
        tmthApiError(422, 'validation_error', 'A field has an invalid value or is too long.', ['field' => $key]);
    }
    return trim($value);
}

function tmthApiInteger(mixed $value, string $field, int $minimum, int $maximum): int
{
    $parsed = filter_var($value, FILTER_VALIDATE_INT);
    if ($parsed === false || $parsed < $minimum || $parsed > $maximum) {
        tmthApiError(422, 'validation_error', 'A numeric field is outside the allowed range.', ['field' => $field]);
    }
    return (int) $parsed;
}

function tmthApiRateLimit(PDO $pdo, string $scope, int $limit, int $windowSeconds = 60): void
{
    $client = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $salt = (string) (getenv('TMTH_API_RATE_SALT') ?: __FILE__);
    $key = hash_hmac('sha256', $scope . '|' . $client, $salt);
    $now = time();

    try {
        $pdo->beginTransaction();
        $insert = $pdo->prepare('INSERT IGNORE INTO tmth_api_rate_limits (rate_key, window_start, hits) VALUES (?, ?, 0)');
        $insert->execute([$key, $now]);
        $query = $pdo->prepare('SELECT window_start, hits FROM tmth_api_rate_limits WHERE rate_key = ? FOR UPDATE');
        $query->execute([$key]);
        $row = $query->fetch();
        if (!$row) {
            throw new RuntimeException('Rate limit record unavailable');
        }
        $windowStart = (int) $row['window_start'];
        $hits = (int) $row['hits'];
        if ($windowStart <= $now - $windowSeconds) {
            $windowStart = $now;
            $hits = 1;
        } else {
            $hits++;
        }
        $update = $pdo->prepare('UPDATE tmth_api_rate_limits SET window_start = ?, hits = ? WHERE rate_key = ?');
        $update->execute([$windowStart, $hits, $key]);
        $pdo->commit();
        if (random_int(1, 200) === 1) {
            $cleanup = $pdo->prepare('DELETE FROM tmth_api_rate_limits WHERE window_start < ?');
            $cleanup->execute([$now - 86400]);
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('TMTH API rate limiter unavailable');
        tmthApiError(503, 'temporarily_unavailable', 'The API is temporarily unavailable.');
    }
    if ($hits > $limit) {
        header('Retry-After: ' . max(1, $windowSeconds - ($now - $windowStart)));
        tmthApiError(429, 'rate_limited', 'Too many requests. Please try again shortly.');
    }
}

function tmthApiHeader(string $name): string
{
    $serverKey = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
    if (isset($_SERVER[$serverKey])) {
        return trim((string) $_SERVER[$serverKey]);
    }
    if (function_exists('getallheaders')) {
        foreach (getallheaders() as $key => $value) {
            if (strcasecmp($key, $name) === 0) {
                return trim((string) $value);
            }
        }
    }
    return '';
}

function tmthApiCurrentUser(PDO $pdo, bool $required = true): ?array
{
    $authorization = tmthApiHeader('Authorization');
    if ($authorization === '') {
        if ($required) {
            header('WWW-Authenticate: Bearer');
            tmthApiError(401, 'authentication_required', 'Sign in to use this endpoint.');
        }
        return null;
    }
    if (!preg_match('/\\ABearer\\s+([A-Fa-f0-9]{64})\\z/', $authorization, $match)) {
        tmthApiError(401, 'invalid_token', 'The access token is invalid or expired.');
    }
    $tokenHash = hash('sha256', strtolower($match[1]));
    try {
        $query = $pdo->prepare(
            'SELECT t.id AS token_id, u.id, u.name, u.email, u.phone, u.role
             FROM tmth_api_tokens AS t JOIN users AS u ON u.id = t.user_id
             WHERE t.token_hash = ? AND t.revoked_at IS NULL
               AND t.expires_at > UTC_TIMESTAMP() AND u.status = ? AND COALESCE(u.is_guest, 0) = 0
             LIMIT 1'
        );
        $query->execute([$tokenHash, 'active']);
        $user = $query->fetch();
        if (!$user) {
            tmthApiError(401, 'invalid_token', 'The access token is invalid or expired.');
        }
        $touch = $pdo->prepare('UPDATE tmth_api_tokens SET last_used_at = UTC_TIMESTAMP() WHERE id = ?');
        $touch->execute([(int) $user['token_id']]);
        unset($user['token_id']);
        return $user;
    } catch (PDOException $exception) {
        error_log('TMTH API authentication storage unavailable');
        tmthApiError(503, 'temporarily_unavailable', 'The API is temporarily unavailable.');
    }
}

function tmthApiRequireRole(array $user, array $roles): void
{
    if (!in_array($user['role'] ?? '', $roles, true)) {
        tmthApiError(403, 'forbidden', 'Your account is not allowed to use this endpoint.');
    }
}

function tmthApiRequireAdmin(array $user): void
{
    tmthApiRequireRole($user, ['admin']);
}

function tmthApiHasProgram(PDO $pdo, array $user, string $program): bool
{
    if (($user['role'] ?? '') === 'admin') {
        return true;
    }
    $query = $pdo->prepare(
        'SELECT 1 FROM tmth_program_staff
         WHERE user_id = ? AND program = ? LIMIT 1'
    );
    $query->execute([(int) $user['id'], $program]);
    return (bool) $query->fetchColumn();
}

function tmthApiRequireProgram(PDO $pdo, array $user, string $program): void
{
    try {
        if (tmthApiHasProgram($pdo, $user, $program)) {
            return;
        }
    } catch (PDOException $exception) {
        error_log('TMTH API programme permissions unavailable');
        tmthApiError(503, 'temporarily_unavailable', 'The API is temporarily unavailable.');
    }
    tmthApiError(403, 'forbidden', 'Your account is not assigned to this programme.');
}

function tmthApiRequireApplicantStaff(PDO $pdo, array $user): void
{
    if (($user['role'] ?? '') === 'admin') {
        return;
    }
    try {
        $query = $pdo->prepare(
            "SELECT 1 FROM tmth_applicant_story_staff access
             JOIN users u ON u.id = access.user_id
             WHERE access.user_id = ? AND u.status = 'active'
               AND u.role = 'user' AND COALESCE(u.is_guest, 0) = 0 LIMIT 1"
        );
        $query->execute([(int) $user['id']]);
        if ($query->fetchColumn()) {
            return;
        }
    } catch (PDOException $exception) {
        error_log('TMTH API applicant permissions unavailable');
        tmthApiError(503, 'temporarily_unavailable', 'The API is temporarily unavailable.');
    }
    tmthApiError(403, 'forbidden', 'Your account is not assigned to applicant stories.');
}

function tmthApiRequireAccountant(PDO $pdo, array $user): void
{
    if (($user['role'] ?? '') === 'admin') {
        return;
    }
    try {
        $query = $pdo->prepare('SELECT 1 FROM tmth_accountants WHERE user_id = ? LIMIT 1');
        $query->execute([(int) $user['id']]);
        if ($query->fetchColumn()) {
            return;
        }
    } catch (PDOException $exception) {
        error_log('TMTH API accounting permissions unavailable');
        tmthApiError(503, 'temporarily_unavailable', 'The API is temporarily unavailable.');
    }
    tmthApiError(403, 'forbidden', 'Your account is not assigned to accounting.');
}

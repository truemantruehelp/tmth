<?php

function gpChatMobile(string $value): ?string
{
    $number = preg_replace('/[\s()-]+/', '', trim($value));
    return preg_match('/\A(?:\+?88)?(01[3-9][0-9]{8})\z/', $number, $matches) ? $matches[1] : null;
}

function gpChatIdentifier(PDO $pdo, string $identifier): ?array
{
    $identifier = strtoupper(trim($identifier));
    if (!preg_match('/\A[^\p{C}]{1,60}\z/u', $identifier)) {
        return null;
    }
    $phone = gpChatMobile($identifier);
    $statement = $pdo->prepare("SELECT u.id, u.email, p.registration_number = ? AS verified_identifier FROM users u
        JOIN tmth_gp_doctor_profiles p ON p.user_id = u.id
        LEFT JOIN tmth_gp_enrollments a ON a.user_id = u.id
        LEFT JOIN tmth_program_staff s ON s.user_id = u.id
        WHERE u.role = 'user' AND COALESCE(u.is_guest, 0) = 0
          AND (a.user_id IS NOT NULL OR (u.status = 'active' AND s.program = 'gp'))
          AND (p.registration_number = ? OR (p.registration_number IS NULL AND a.requested_registration = ?) OR u.phone IN (?, ?, ?))
        ORDER BY verified_identifier DESC LIMIT 2");
    $statement->execute([$identifier, $identifier, $identifier, $phone, $phone ? '+88' . $phone : null, $phone ? '88' . $phone : null]);
    $matches = $statement->fetchAll(PDO::FETCH_ASSOC);
    return count($matches) === 1 || (!empty($matches[0]['verified_identifier']) && empty($matches[1]['verified_identifier']))
        ? $matches[0] : null;
}

function gpChatRate(PDO $pdo, string $key, int $limit): bool
{
    $now = time();
    $key = hash('sha256', $key);
    $statement = $pdo->prepare('INSERT INTO tmth_gp_chat_limits (rate_key, started_at, hits) VALUES (?, ?, 1)
        ON DUPLICATE KEY UPDATE hits = IF(started_at <= ?, 1, hits + 1),
            started_at = IF(started_at <= ?, VALUES(started_at), started_at)');
    $statement->execute([$key, $now, $now - 3600, $now - 3600]);
    $lookup = $pdo->prepare('SELECT hits FROM tmth_gp_chat_limits WHERE rate_key = ?');
    $lookup->execute([$key]);
    return (int) $lookup->fetchColumn() <= $limit;
}

function gpChatProfileFields(): array
{
    return [
        'professional_name' => ['Professional name', 150],
        'qualifications' => ['Qualifications', 255],
        'specialty' => ['Specialty', 120],
        'designation' => ['Designation', 120],
        'registration_number' => ['BMDC registration number', 60],
        'joined_on' => ['TMTH joining date', 10],
        'service_mode' => ['Service mode', 30],
        'availability' => ['Availability', 255],
        'work_email' => ['Work email', 150],
        'work_phone' => ['Work phone', 40],
    ];
}

function gpChatNotice(PDO $pdo, int $userId, int $adminId, string $message): void
{
    $statement = $pdo->prepare('INSERT INTO tmth_gp_doctor_notices (user_id, admin_id, message) VALUES (?, ?, ?)');
    $statement->execute([$userId, $adminId, $message]);
}

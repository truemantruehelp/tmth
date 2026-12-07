<?php
/**
 * Reads administrator-managed public site metadata.
 * Missing tables and unavailable database rows fall back to page defaults.
 */
function tmthSiteSetting(PDO $pdo, string $key, ?string $default = null): ?string
{
    static $cache = [];
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    try {
        $statement = $pdo->prepare('SELECT setting_value FROM tmth_site_settings WHERE setting_key = ? LIMIT 1');
        $statement->execute([$key]);
        $value = $statement->fetchColumn();
        $cache[$key] = $value === false ? $default : (string) $value;
    } catch (PDOException $exception) {
        $cache[$key] = $default;
    }
    return $cache[$key];
}

function tmthPageMetadata(PDO $pdo, string $script, string $defaultTitle, string $defaultDescription): array
{
    $script = basename($script);
    if (!preg_match('/\\A[a-z0-9_-]+\\.php\\z/i', $script)) {
        return ['title' => $defaultTitle, 'description' => $defaultDescription];
    }

    $defaultDescription = tmthSiteSetting($pdo, 'site_description', $defaultDescription) ?? $defaultDescription;
    $title = tmthSiteSetting($pdo, 'page:' . $script . ':title', $defaultTitle);
    $description = tmthSiteSetting($pdo, 'page:' . $script . ':description', $defaultDescription);
    return [
        'title' => trim((string) $title) !== '' ? (string) $title : $defaultTitle,
        'description' => trim((string) $description) !== '' ? (string) $description : $defaultDescription,
    ];
}

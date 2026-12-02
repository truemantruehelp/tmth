<?php

function tmthDiscordConfig(): array
{
    $path = dirname(__DIR__, 2) . '/tmth-discord.ini';
    if (!is_readable($path)) {
        return [];
    }
    $config = @parse_ini_file($path, false, INI_SCANNER_RAW);
    return is_array($config) ? $config : [];
}

function tmthDiscordWebhook(array $config): ?string
{
    $url = trim((string) ($config['webhook_url'] ?? ''));
    return preg_match('~\Ahttps://discord\.com/api/(?:v10/)?webhooks/[0-9]{17,20}/[A-Za-z0-9_-]{20,200}\z~', $url)
        ? $url : null;
}

function tmthDiscordInvite(array $config): ?string
{
    $url = trim((string) ($config['invite_url'] ?? ''));
    return preg_match('~\Ahttps://(?:discord\.gg/|discord\.com/invite/)[A-Za-z0-9-]{2,100}\z~', $url)
        ? $url : null;
}

function sendTmthDiscordAnnouncement(string $webhook, string $content): array
{
    $client = curl_init($webhook . '?wait=true');
    curl_setopt_array($client, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'],
        CURLOPT_POSTFIELDS => json_encode([
            'content' => $content,
            'allowed_mentions' => ['parse' => []],
        ], JSON_THROW_ON_ERROR),
    ]);
    $body = curl_exec($client);
    $status = (int) curl_getinfo($client, CURLINFO_HTTP_CODE);
    curl_close($client);

    $message = is_string($body) ? json_decode($body, true) : null;
    if ($status === 200 && preg_match('/\A[0-9]{17,20}\z/', (string) ($message['id'] ?? ''))) {
        return ['id' => $message['id']];
    }

    if ($status === 429) {
        $delay = $message['retry_after'] ?? null;
        return ['error' => is_numeric($delay) && $delay > 0 && $delay <= 3600
            ? 'Discord rate limited this request. Try again in ' . (int) ceil($delay) . ' seconds.'
            : 'Discord rate limited this request. Wait before trying again.'];
    }
    if (in_array($status, [401, 403, 404], true)) {
        return ['error' => 'Discord rejected the webhook. Check the server configuration.'];
    }
    if ($status === 400) {
        return ['error' => 'Discord rejected the message. Check the content and try again.'];
    }
    return ['error' => 'Discord did not confirm the post. Check the channel before trying again.'];
}

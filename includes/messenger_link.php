<?php

function tmthMessengerPageLink(): ?string
{
    $path = dirname(__DIR__, 2) . '/tmth-messenger.ini';
    $config = is_readable($path) ? @parse_ini_file($path, false, INI_SCANNER_RAW) : false;
    $username = is_array($config) ? trim((string) ($config['page_username'] ?? '')) : '';
    return preg_match('/\A[A-Za-z0-9.]{5,100}\z/', $username) ? 'https://m.me/' . $username : null;
}

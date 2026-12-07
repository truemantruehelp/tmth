<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
requireProgramAccess($pdo, true);

$page_title = 'Site Settings';
$csrfKey = 'tmth_site_settings_csrf';
$_SESSION[$csrfKey] ??= bin2hex(random_bytes(32));
$token = $_SESSION[$csrfKey];
$keyPath = dirname(__DIR__, 2) . '/.tmth-groq-key';
$keyPresent = is_readable($keyPath) && trim((string) @file_get_contents($keyPath, false, null, 0, 512)) !== '';
$pages = [
    'index.php' => 'Home',
    'campaigns.php' => 'Campaigns',
    'campaign.php' => 'Campaign',
    'donate.php' => 'Donate',
    'application.php' => 'Apply for Financial Help',
    'programs.php' => 'Programmes',
    'new_applicants.php' => 'New Applicants',
    'gallery.php' => 'Gallery',
    'international_research.php' => 'International Research',
    'research_publications.php' => 'Research Publications',
    'free-ai-models.php' => 'Free AI Models',
    'services_guide.php' => 'Public Services Guide',
    'gp-world-guide.php' => 'GP Around the World',
];
$defaults = [
    'site_name' => 'True Man True Help',
    'site_description' => 'Join True Man True Help in supporting people through education, healthcare, emergency relief and community programmes.'
];
$metadata = $defaults;
$metadataAvailable = true;
$message = '';
$error = '';

try {
    $rows = $pdo->query('SELECT setting_key, setting_value FROM tmth_site_settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    $metadata = array_merge($metadata, $rows);
} catch (PDOException $exception) {
    $metadataAvailable = false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($token, $postedToken)) {
        http_response_code(403);
        exit('Refresh the page and try again.');
    }

    $changed = [];
    $newKey = ($_POST['action'] ?? '') === 'save_key' ? trim((string) ($_POST['groq_api_key'] ?? '')) : '';
    $removeKey = ($_POST['action'] ?? '') === 'save_key' && isset($_POST['remove_groq_api_key']);
    if ($newKey !== '' || $removeKey) {
        if ($removeKey) {
            if (is_file($keyPath) && !@unlink($keyPath)) {
                $error = 'Could not remove the private API key file. Check file permissions.';
            } else {
                $keyPresent = false;
                $changed[] = 'API key setting updated';
            }
        } elseif (!preg_match('/\\A[A-Za-z0-9_-]{16,255}\\z/', $newKey)) {
            $error = 'The API key format is invalid. Enter the provider key or leave the field blank to keep the current key.';
        } else {
            $directory = dirname($keyPath);
            $temporaryPath = @tempnam($directory, '.tmth-groq-key-');
            if ($temporaryPath === false) {
                $error = 'The private key directory is not writable by PHP.';
            } else {
                $written = @file_put_contents($temporaryPath, $newKey . "
", LOCK_EX);
                @chmod($temporaryPath, 0600);
                if ($written === false || !@rename($temporaryPath, $keyPath)) {
                    @unlink($temporaryPath);
                    $error = 'Could not save the API key securely. Check the account home directory permissions.';
                } else {
                    @chmod($keyPath, 0600);
                    $keyPresent = true;
                    $changed[] = 'Chatbot API key saved privately';
                }
            }
        }
    }

    if (($_POST['action'] ?? '') === 'save_metadata' && $metadataAvailable && $error === '') {
        try {
            $siteName = trim((string) ($_POST['site_name'] ?? ''));
            $siteDescription = trim((string) ($_POST['site_description'] ?? ''));
            if ($siteName === '' || tmthSettingsLength($siteName) > 100 || tmthSettingsLength($siteDescription) > 500) {
                throw new InvalidArgumentException('Enter a site name (up to 100 characters) and a description (up to 500 characters).');
            }
            $pageValues = [];
            foreach ($pages as $script => $label) {
                $title = trim((string) ($_POST['page_title'][$script] ?? ''));
                $description = trim((string) ($_POST['page_description'][$script] ?? ''));
                if (tmthSettingsLength($title) > 150 || tmthSettingsLength($description) > 500) {
                    throw new InvalidArgumentException('Page titles are limited to 150 characters and descriptions to 500 characters.');
                }
                $pageValues[$script] = [$title, $description];
            }

            $pdo->beginTransaction();
            try {
                $save = $pdo->prepare('INSERT INTO tmth_site_settings (setting_key, setting_value) VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
                $save->execute(['site_name', $siteName]);
                $save->execute(['site_description', $siteDescription]);
                foreach ($pageValues as $script => [$title, $description]) {
                    $save->execute(['page:' . $script . ':title', $title]);
                    $save->execute(['page:' . $script . ':description', $description]);
                }
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
            $metadata = array_merge($metadata, [
                'site_name' => $siteName,
                'site_description' => $siteDescription
            ]);
            foreach ($pages as $script => $label) {
                $metadata['page:' . $script . ':title'] = trim((string) ($_POST['page_title'][$script] ?? ''));
                $metadata['page:' . $script . ':description'] = trim((string) ($_POST['page_description'][$script] ?? ''));
            }
            $changed[] = 'Site and page metadata saved';
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        } catch (PDOException $exception) {
            $error = 'Could not save site metadata. Confirm the site settings migration has been applied.';
        }
    }

    if ($error === '' && $changed) {
        $message = implode('. ', $changed) . '.';
    }
}

function tmthSettingsLength(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function tmthSettingsEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

include __DIR__ . '/header.php';
?>
<div class="container-fluid py-4">
    <h1 class="text-dark">Site Settings</h1>
    <p class="text-muted">Manage the chatbot API key and public website titles and descriptions.</p>
    <?php if ($message !== ''): ?><div class="alert alert-success" role="status"><?= tmthSettingsEscape($message) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= tmthSettingsEscape($error) ?></div><?php endif; ?>
    <?php if (!$metadataAvailable): ?>
        <div class="alert alert-warning">Run <code>sql/site_settings.sql</code> in phpMyAdmin to enable site and page metadata editing. The private API key setting works independently.</div>
    <?php endif; ?>

    <section class="card shadow-sm mb-4">
        <div class="card-header"><h2 class="h5 mb-0">Chatbot API key</h2></div>
        <div class="card-body">
            <p>Provider: Groq. Key status: <strong><?= $keyPresent ? 'Configured (value hidden)' : 'Not configured' ?></strong></p>
            <p class="text-muted">The key is saved in a private file outside <code>public_html</code> with owner-only permissions. It is never shown after saving. A key saved here takes priority over the server environment variable.</p>
            <form method="post" autocomplete="off">
                <input type="hidden" name="action" value="save_key">
                <input type="hidden" name="csrf_token" value="<?= tmthSettingsEscape($token) ?>">
                <label class="form-label" for="groq_api_key">New API key</label>
                <input class="form-control mb-3" id="groq_api_key" name="groq_api_key" type="password" maxlength="255" autocomplete="new-password" placeholder="Leave blank to keep the current key">
                <div class="form-check mb-3">
                    <input class="form-check-input" id="remove_groq_api_key" name="remove_groq_api_key" type="checkbox" value="1">
                    <label class="form-check-label" for="remove_groq_api_key">Remove the privately saved key (the environment key may still be used)</label>
                </div>
                <button class="btn btn-primary" type="submit">Save chatbot key</button>
            </form>
        </div>
    </section>

    <section class="card shadow-sm mb-4">
        <div class="card-header"><h2 class="h5 mb-0">Website name and default description</h2></div>
        <div class="card-body">
            <label class="form-label" for="site_name">Website title</label>
            <input class="form-control mb-3" id="site_name" name="site_name" form="metadata-form" maxlength="100" required value="<?= tmthSettingsEscape((string) ($metadata['site_name'] ?? $defaults['site_name'])) ?>">
            <label class="form-label" for="site_description">Default search description</label>
            <textarea class="form-control" id="site_description" name="site_description" form="metadata-form" rows="3" maxlength="500"><?= tmthSettingsEscape((string) ($metadata['site_description'] ?? $defaults['site_description'])) ?></textarea>
        </div>
    </section>

    <?php if ($metadataAvailable): ?>
    <form id="metadata-form" method="post">
        <input type="hidden" name="action" value="save_metadata">
        <input type="hidden" name="csrf_token" value="<?= tmthSettingsEscape($token) ?>">
        <section class="card shadow-sm mb-4">
            <div class="card-header"><h2 class="h5 mb-0">Page titles and descriptions</h2></div>
            <div class="card-body">
                <p class="text-muted">These fields control each page’s browser title and search description. Page headings and visible body text are still managed in their page content.</p>
                <?php foreach ($pages as $script => $label):
                    $titleKey = 'page:' . $script . ':title';
                    $descriptionKey = 'page:' . $script . ':description';
                ?>
                <details class="border rounded p-3 mb-3">
                    <summary class="fw-semibold"><?= tmthSettingsEscape($label) ?> <small class="text-muted">(<?= tmthSettingsEscape($script) ?>)</small></summary>
                    <div class="pt-3">
                        <label class="form-label" for="title-<?= tmthSettingsEscape($script) ?>">Browser title</label>
                        <input class="form-control mb-3" id="title-<?= tmthSettingsEscape($script) ?>" name="page_title[<?= tmthSettingsEscape($script) ?>]" maxlength="150" value="<?= tmthSettingsEscape((string) ($metadata[$titleKey] ?? '')) ?>">
                        <label class="form-label" for="description-<?= tmthSettingsEscape($script) ?>">Search description</label>
                        <textarea class="form-control" id="description-<?= tmthSettingsEscape($script) ?>" name="page_description[<?= tmthSettingsEscape($script) ?>]" rows="3" maxlength="500"><?= tmthSettingsEscape((string) ($metadata[$descriptionKey] ?? '')) ?></textarea>
                    </div>
                </details>
                <?php endforeach; ?>
            </div>
        </section>
        <button class="btn btn-success btn-lg" type="submit">Save site and page settings</button>
    </form>
    <?php endif; ?>
</div>

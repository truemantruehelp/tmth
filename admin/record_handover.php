<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/application_handovers.php';
require_once __DIR__ . '/../includes/application_cases.php';

if (!tmthApplicantPermissions($pdo)['admin']) {
    redirect('../login.php');
}
header('Cache-Control: private, no-store');
$applicationId = (int) filter_input(INPUT_GET, 'application', FILTER_VALIDATE_INT);
$appQuery = $pdo->prepare('SELECT id, name, status FROM applications WHERE id = ?');
$appQuery->execute([$applicationId]);
$application = $appQuery->fetch(PDO::FETCH_ASSOC);
if (!$application) {
    http_response_code(404);
    exit('Application not found.');
}

$_SESSION['tmth_handover_csrf'] ??= bin2hex(random_bytes(32));
$csrf = $_SESSION['tmth_handover_csrf'];
$categories = ['Food', 'Medicine', 'Clothing', 'Cash', 'Equipment', 'Other'];
$input = $_POST;
$error = '';
$ready = true;
$url = 'record_handover.php?application=' . $applicationId;

function handoverText(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function handoverField(array $data, string $key, int $limit): string
{
    $value = trim((string) ($data[$key] ?? ''));
    $length = preg_match_all('/./us', $value);
    if ($length === false || $length > $limit) {
        throw new InvalidArgumentException('One of the text fields is too long or has invalid characters.');
    }
    return $value;
}

function tmthReadHandoverAllocations(PDO $pdo, array $input, ?int $campaignId): array
{
    $allocations = [];
    $ids = $input['donation_id'] ?? [];
    $amounts = $input['amount'] ?? [];
    if (!is_array($ids) || !is_array($amounts) || count($ids) > 5 || count($ids) !== count($amounts)) {
        throw new InvalidArgumentException('Enter up to five donation allocations.');
    }
    foreach ($ids as $index => $rawId) {
        $rawId = trim((string) $rawId);
        $amount = trim((string) ($amounts[$index] ?? ''));
        if ($rawId === '' && $amount === '') {
            continue;
        }
        $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $cents = tmthHandoverCents($amount);
        if (!$id || $cents < 1 || isset($allocations[$id])) {
            throw new InvalidArgumentException('Enter a unique donation number and positive amount on each line.');
        }
        $allocations[$id] = $cents;
    }
    ksort($allocations, SORT_NUMERIC);

    $donation = $pdo->prepare("SELECT amount, campaign_id FROM donations WHERE id = ? AND status = 'completed' FOR UPDATE");
    $used = $pdo->prepare('SELECT amount FROM tmth_handover_allocations WHERE donation_id = ? FOR UPDATE');
    foreach ($allocations as $id => $cents) {
        $donation->execute([$id]);
        $confirmed = $donation->fetch(PDO::FETCH_ASSOC);
        if ($confirmed === false) {
            throw new InvalidArgumentException("Donation #$id must be confirmed before it can fund a handover.");
        }
        if ($confirmed['campaign_id'] !== null && (int) $confirmed['campaign_id'] !== $campaignId) {
            throw new InvalidArgumentException("Donation #$id is restricted to its campaign. Select that campaign for the handover.");
        }
        $used->execute([$id]);
        $remaining = tmthHandoverCents((string) $confirmed['amount']);
        foreach ($used->fetchAll(PDO::FETCH_COLUMN) as $previous) {
            $remaining -= tmthHandoverCents((string) $previous);
        }
        if ($cents > $remaining) {
            throw new InvalidArgumentException("Donation #$id does not have enough unallocated funds.");
        }
    }

    return $allocations;
}

function tmthHandoverSetCampaign(PDO $pdo, int $handoverId, int $campaignId, int $actor): void
{
    $query = $pdo->prepare(
        'INSERT INTO tmth_handover_projects (handover_id, campaign_id, linked_by)
         SELECT ?, id, ? FROM campaigns WHERE id = ?'
    );
    $query->execute([$handoverId, $actor, $campaignId]);
    if ($query->rowCount() !== 1) {
        throw new InvalidArgumentException('Choose an existing campaign.');
    }
}

function tmthSaveHandoverAllocations(PDO $pdo, int $handoverId, array $allocations): void
{
    $saveAllocation = $pdo->prepare('INSERT INTO tmth_handover_allocations (handover_id, donation_id, amount) VALUES (?, ?, ?)');
    foreach ($allocations as $id => $cents) {
        $saveAllocation->execute([$handoverId, $id, tmthHandoverMoney($cents)]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string) ($input['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Refresh the page and try again.');
    }
    $storedPhotos = [];
    try {
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT status FROM applications WHERE id = ? FOR UPDATE');
        $lock->execute([$applicationId]);
        $approved = $lock->fetchColumn() === 'approved';
        $action = $input['action'] ?? '';
        if ($action === 'sharing') {
            $handoverId = (int) ($input['handover_id'] ?? 0);
            $share = ($input['share'] ?? '') === '1';
            $name = $share ? handoverField($input, 'recipient_name', 120) : '';
            $summary = $share ? handoverField($input, 'recipient_summary', 500) : '';
            $sharePhotos = $share && ($input['photo_consent'] ?? '') === '1';
            if ($share) {
                $check = $pdo->prepare('SELECT 1 FROM tmth_handover_allocations WHERE handover_id = ? LIMIT 1');
                $check->execute([$handoverId]);
                if (!$approved || !$check->fetchColumn() || $name === '' || $summary === '' ||
                    ($input['recipient_consent'] ?? '') !== '1') {
                    throw new InvalidArgumentException('Sharing requires an approved application, a donation allocation, and the receiver’s consented name and summary.');
                }
            }
            $sqlDate = $share ? 'CURRENT_TIMESTAMP' : 'NULL';
            $update = $pdo->prepare(
                "UPDATE tmth_application_handovers
                 SET recipient_name = ?, recipient_summary = ?, share_photos = ?, shared_at = $sqlDate,
                     sharing_updated_by = ?, sharing_updated_at = CURRENT_TIMESTAMP
                 WHERE id = ? AND application_id = ?"
            );
            $update->execute([$name, $summary, (int) $sharePhotos, (int) $_SESSION['user_id'], $handoverId, $applicationId]);
            if ($update->rowCount() > 0) {
                tmthCaseEvent($pdo, $applicationId, $share ? 'handover_shared' : 'handover_unshared',
                    (int) $_SESSION['user_id'], null, $handoverId);
            }
        } elseif ($action === 'allocate' || $action === 'set_campaign') {
            $handoverId = (int) ($input['handover_id'] ?? 0);
            $check = $pdo->prepare(
                'SELECT h.id, p.campaign_id FROM tmth_application_handovers h
                 LEFT JOIN tmth_handover_projects p ON p.handover_id = h.id
                 WHERE h.id = ? AND h.application_id = ? AND h.shared_at IS NULL'
            );
            $check->execute([$handoverId, $applicationId]);
            $selected = $check->fetch(PDO::FETCH_ASSOC);
            if (!$approved || !$selected) {
                throw new InvalidArgumentException('Choose a private handover on this approved application.');
            }
            $campaignId = $selected['campaign_id'] === null ? null : (int) $selected['campaign_id'];
            if ($action === 'set_campaign') {
                $chosen = (int) filter_input(INPUT_POST, 'campaign_id', FILTER_VALIDATE_INT);
                if ($campaignId !== null) {
                    throw new InvalidArgumentException('This handover already has a campaign.');
                }
                $conflict = $pdo->prepare(
                    'SELECT 1 FROM tmth_handover_allocations a JOIN donations d ON d.id = a.donation_id
                     WHERE a.handover_id = ? AND d.campaign_id IS NOT NULL AND d.campaign_id <> ? LIMIT 1'
                );
                $conflict->execute([$handoverId, $chosen]);
                if ($conflict->fetchColumn()) {
                    throw new InvalidArgumentException('An existing donation is restricted to a different campaign.');
                }
                tmthHandoverSetCampaign($pdo, $handoverId, $chosen, (int) $_SESSION['user_id']);
                tmthCaseEvent($pdo, $applicationId, 'campaign_linked', (int) $_SESSION['user_id'], null, $chosen);
            }
            $allocations = $action === 'allocate' ? tmthReadHandoverAllocations($pdo, $input, $campaignId) : [];
            if ($action === 'allocate' && !$allocations) {
                throw new InvalidArgumentException('Enter a confirmed donation number and amount.');
            }
            $existing = $pdo->prepare('SELECT 1 FROM tmth_handover_allocations WHERE handover_id = ? AND donation_id = ?');
            foreach ($allocations as $id => $amount) {
                $existing->execute([$handoverId, $id]);
                if ($existing->fetchColumn()) {
                    throw new InvalidArgumentException("Donation #$id is already linked to this handover.");
                }
            }
            if ($allocations) {
                tmthSaveHandoverAllocations($pdo, $handoverId, $allocations);
                tmthCaseEvent($pdo, $applicationId, 'donation_allocated', (int) $_SESSION['user_id'], null, $handoverId);
            }
        } elseif ($action === 'record') {
            if (!$approved) {
                throw new InvalidArgumentException('Approve this application before recording a handover.');
            }
            $date = (string) ($input['handover_date'] ?? '');
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('Asia/Dhaka'));
            $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Dhaka'));
            $category = (string) ($input['category'] ?? '');
            $items = handoverField($input, 'items', 500);
            $token = (string) ($input['request_token'] ?? '');
            if (!$parsed || $parsed->format('Y-m-d') !== $date || $parsed > $today ||
                !in_array($category, $categories, true) || $items === '' ||
                !preg_match('/\A[a-f0-9]{64}\z/', $token)) {
                throw new InvalidArgumentException('Enter a valid handover date, category, and the items and quantities delivered.');
            }
            $duplicate = $pdo->prepare('SELECT id FROM tmth_application_handovers WHERE application_id = ? AND request_token = ?');
            $duplicate->execute([$applicationId, $token]);
            if ($duplicate->fetchColumn()) {
                $pdo->rollBack();
                redirect($url . '&saved=1');
                exit;
            }

            $campaignId = (int) filter_input(INPUT_POST, 'campaign_id', FILTER_VALIDATE_INT) ?: null;
            $allocations = tmthReadHandoverAllocations($pdo, $input, $campaignId);
            $uploads = [];
            foreach (['camera', 'browse'] as $source) {
                $files = $_FILES[$source] ?? [];
                foreach ($files['error'] ?? [] as $index => $uploadError) {
                    if ($uploadError === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }
                    $uploads[] = [
                        'error' => $uploadError,
                        'tmp_name' => $files['tmp_name'][$index],
                        'size' => $files['size'][$index],
                    ];
                }
            }
            if (!$uploads || count($uploads) > 3) {
                throw new InvalidArgumentException('Take or browse for one to three handover photos.');
            }
            foreach ($uploads as $upload) {
                $storedPhotos[] = tmthApplicantStorePhoto($upload, 960, 250 * 1024)['storage_name'];
            }

            $save = $pdo->prepare(
                'INSERT INTO tmth_application_handovers
                 (application_id, recorded_by, request_token, handover_date, category, items)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $save->execute([$applicationId, (int) $_SESSION['user_id'], $token, $date, $category, $items]);
            $handoverId = (int) $pdo->lastInsertId();
            if ($campaignId !== null) {
                tmthHandoverSetCampaign($pdo, $handoverId, $campaignId, (int) $_SESSION['user_id']);
                tmthCaseEvent($pdo, $applicationId, 'campaign_linked', (int) $_SESSION['user_id'], null, $campaignId);
            }
            $savePhoto = $pdo->prepare('INSERT INTO tmth_handover_photos (handover_id, storage_name) VALUES (?, ?)');
            foreach ($storedPhotos as $photo) {
                $savePhoto->execute([$handoverId, $photo]);
            }
            tmthSaveHandoverAllocations($pdo, $handoverId, $allocations);
            $progress = $pdo->prepare(
                "UPDATE tmth_application_tracking SET public_status = 'assistance_in_progress', status_updated_at = UTC_TIMESTAMP()
                 WHERE application_id = ? AND public_status <> 'completed'"
            );
            $progress->execute([$applicationId]);
            tmthCaseEvent($pdo, $applicationId, 'handover_recorded', (int) $_SESSION['user_id'],
                $progress->rowCount() > 0 ? 'assistance_in_progress' : null, $handoverId);
            if ($allocations) {
                tmthCaseEvent($pdo, $applicationId, 'donation_allocated', (int) $_SESSION['user_id'], null, $handoverId);
            }
        } else {
            throw new InvalidArgumentException('Choose a valid handover action.');
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ($storedPhotos as $photo) {
            tmthApplicantRemoveFile($photo);
        }
        if ($exception instanceof InvalidArgumentException) {
            $error = $exception->getMessage();
        } else {
            error_log('TMTH handover save failed: ' . get_class($exception));
            $error = 'The handover could not be saved. Check that the handover database and private photo storage are ready.';
        }
    }
    if ($error === '') {
        redirect($url . '&saved=1');
        exit;
    }
}

$history = $photos = $funding = $campaigns = [];
try {
    $query = $pdo->prepare(
        'SELECT h.*, p.campaign_id, c.title AS campaign_title, u.name AS recorder FROM tmth_application_handovers h
         LEFT JOIN tmth_handover_projects p ON p.handover_id = h.id
         LEFT JOIN campaigns c ON c.id = p.campaign_id
         LEFT JOIN users u ON u.id = h.recorded_by WHERE h.application_id = ?
         ORDER BY h.handover_date DESC, h.id DESC'
    );
    $query->execute([$applicationId]);
    $history = $query->fetchAll(PDO::FETCH_ASSOC);
    $campaigns = $pdo->query('SELECT id, title FROM campaigns ORDER BY title, id')->fetchAll(PDO::FETCH_ASSOC);
    $query = $pdo->prepare(
        'SELECT p.id, p.handover_id FROM tmth_handover_photos p
         JOIN tmth_application_handovers h ON h.id = p.handover_id WHERE h.application_id = ? ORDER BY p.id'
    );
    $query->execute([$applicationId]);
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $photos[$row['handover_id']][] = $row['id'];
    }
    $query = $pdo->prepare(
        'SELECT alloc.* FROM tmth_handover_allocations alloc
         JOIN tmth_application_handovers h ON h.id = alloc.handover_id WHERE h.application_id = ?
         ORDER BY alloc.donation_id'
    );
    $query->execute([$applicationId]);
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $funding[$row['handover_id']][] = $row;
    }
} catch (PDOException $exception) {
    $ready = false;
    http_response_code(503);
    $error = 'Handover setup is unavailable. Apply the application handover database migration.';
}

$page_title = 'Application handover';
include __DIR__ . '/header.php';
?>
<main class="container py-4">
    <a href="applications.php">Back to applications</a> · <a href="application_case.php?id=<?= $applicationId ?>">Case history</a>
    <h1 class="h3 mt-3">Handover for <?= handoverText($application['name']) ?></h1>
    <p class="text-muted">Application #<?= $applicationId ?></p>
    <?php if ($error !== ''): ?>
        <p class="alert alert-danger" role="alert"><?= handoverText($error) ?></p>
    <?php elseif (isset($_GET['saved'])): ?>
        <p class="alert alert-success" role="status">Handover changes saved.</p>
    <?php endif; ?>

    <?php if ($ready && $application['status'] === 'approved'): ?>
    <form method="post" enctype="multipart/form-data" class="card card-body mb-4">
        <h2 class="h5">Record a handover</h2>
        <input type="hidden" name="csrf" value="<?= handoverText($csrf) ?>">
        <input type="hidden" name="action" value="record">
        <input type="hidden" name="request_token" value="<?= bin2hex(random_bytes(32)) ?>">
        <div class="row g-3">
            <label class="col-md-4">Handover date
                <input class="form-control" type="date" name="handover_date" required value="<?= handoverText((string) ($input['handover_date'] ?? (new DateTimeImmutable('today', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d'))) ?>">
            </label>
            <label class="col-md-4">Category
                <select class="form-select" name="category" required>
                    <?php foreach ($categories as $category): ?>
                        <option<?= ($input['category'] ?? '') === $category ? ' selected' : '' ?>><?= handoverText($category) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="col-md-4">Campaign
                <select class="form-select" name="campaign_id">
                    <option value="">General assistance</option>
                <?php foreach ($campaigns as $campaign): ?>
                    <option value="<?= (int) $campaign['id'] ?>"<?= (int) ($input['campaign_id'] ?? 0) === (int) $campaign['id'] ? ' selected' : '' ?>><?= handoverText($campaign['title']) ?></option>
                <?php endforeach; ?>
                </select>
            </label>
            <label class="col-12">Items and quantities
                <textarea class="form-control" name="items" maxlength="500" required><?= handoverText((string) ($input['items'] ?? '')) ?></textarea>
            </label>
            <fieldset class="col-md-6">
                <legend class="h6">Take Photo</legend>
                <?php for ($slot = 1; $slot <= 3; $slot++): ?>
                    <label class="d-block mb-2">
                        <?= $slot === 1 ? 'Take first photo' : 'Take photo ' . $slot . ' (optional)' ?>
                        <input class="form-control" type="file" name="camera[]" accept="image/*" capture="environment"
                               aria-describedby="handover-photo-help">
                    </label>
                <?php endfor; ?>
            </fieldset>
            <label class="col-md-6">Browse Photos
                <input class="form-control" type="file" name="browse[]" accept="image/jpeg,image/png,image/webp" multiple aria-describedby="handover-photo-help">
            </label>
        </div>
        <p class="small text-muted mt-2" id="handover-photo-help">Add one to three photos total from the camera, gallery, or both. JPEG, PNG, and WebP files can be up to 10 MB each. TMTH saves each photo as a JPEG of up to 250 KB.</p>
        <p class="small mb-2" id="handover-photo-count" role="status"></p>
        <div id="handover-preview" class="d-flex flex-wrap gap-2" aria-live="polite"></div>
        <button type="button" class="btn btn-outline-secondary btn-sm align-self-start mt-2" id="clear-handover-photos" hidden>Clear selected photos</button>
        <fieldset class="mt-3">
            <legend class="h6">Donation allocations</legend>
            <p class="small">If this handover used donor funds, enter the confirmed donation number and amount used. Find donation numbers in <a href="donations.php" target="_blank" rel="noopener">Manage Donations</a>.</p>
            <?php for ($i = 0; $i < 5; $i++): ?>
                <div class="row g-2 mb-2">
                    <label class="col-6 col-md-4">Donation # (line <?= $i + 1 ?>)
                        <input class="form-control" name="donation_id[]" type="number" min="1" value="<?= handoverText((string) ($input['donation_id'][$i] ?? '')) ?>">
                    </label>
                    <label class="col-6 col-md-4">Amount in BDT
                        <input class="form-control" name="amount[]" type="number" min="0.01" step="0.01" value="<?= handoverText((string) ($input['amount'][$i] ?? '')) ?>">
                    </label>
                </div>
            <?php endfor; ?>
        </fieldset>
        <button class="btn btn-primary align-self-start mt-2">Save handover</button>
    </form>
    <?php endif; ?>

    <h2 class="h5">Handover history</h2>
    <?php if ($ready && !$history): ?><p>No handovers recorded yet.</p><?php endif; ?>
    <?php foreach ($history as $entry): $entryId = (int) $entry['id']; ?>
        <article class="card card-body mb-3">
            <h3 class="h6"><?= handoverText($entry['handover_date'] . ' · ' . $entry['category']) ?></h3>
            <p><?= nl2br(handoverText($entry['items'])) ?></p>
            <p class="small text-muted">Recorded by <?= handoverText($entry['recorder'] ?? ('staff #' . $entry['recorded_by'])) ?></p>
            <div class="d-flex flex-wrap gap-2 mb-3">
                <?php foreach ($photos[$entryId] ?? [] as $photo): ?>
                    <a href="../donation_handover.php?photo=<?= (int) $photo ?>">
                        <img src="../donation_handover.php?photo=<?= (int) $photo ?>" alt="Handover photo" width="120" loading="lazy" class="img-thumbnail">
                    </a>
                <?php endforeach; ?>
            </div>
            <?php foreach ($funding[$entryId] ?? [] as $allocation): ?>
                <p class="mb-1">Donation #<?= (int) $allocation['donation_id'] ?> · ৳<?= handoverText($allocation['amount']) ?></p>
            <?php endforeach; ?>
            <p class="small">Campaign <?= handoverText($entry['campaign_title'] ?? ($entry['campaign_id'] ? ('#' . $entry['campaign_id']) : 'General assistance')) ?></p>
            <?php if (!$entry['shared_at'] && $application['status'] === 'approved' && !$entry['campaign_id']): ?>
                <form method="post" class="row g-2 mb-2">
                    <input type="hidden" name="csrf" value="<?= handoverText($csrf) ?>">
                    <input type="hidden" name="action" value="set_campaign">
                    <input type="hidden" name="handover_id" value="<?= $entryId ?>">
                    <label class="col-md-6">Link this handover to a campaign
                        <select class="form-select" name="campaign_id" required>
                            <option value="">Choose a campaign</option>
                <?php foreach ($campaigns as $campaign): ?>
                    <option value="<?= (int) $campaign['id'] ?>"<?= (int) ($input['campaign_id'] ?? 0) === (int) $campaign['id'] ? ' selected' : '' ?>><?= handoverText($campaign['title']) ?></option>
                <?php endforeach; ?>
                        </select>
                    </label>
                    <div class="col-12"><button class="btn btn-outline-secondary btn-sm">Link campaign</button></div>
                </form>
            <?php endif; ?>
            <?php if (!$entry['shared_at'] && $application['status'] === 'approved'): ?>
                <details class="mt-3">
                    <summary>Link a donation</summary>
                    <form method="post" class="row g-2 mt-1">
                        <input type="hidden" name="csrf" value="<?= handoverText($csrf) ?>">
                        <input type="hidden" name="action" value="allocate">
                        <input type="hidden" name="handover_id" value="<?= $entryId ?>">
                        <label class="col-6 col-md-4">Donation number
                            <input class="form-control" name="donation_id[]" type="number" min="1" required>
                        </label>
                        <label class="col-6 col-md-4">Amount in BDT
                            <input class="form-control" name="amount[]" type="number" min="0.01" step="0.01" required>
                        </label>
                        <div class="col-12"><button class="btn btn-outline-primary btn-sm">Link donation</button></div>
                    </form>
                </details>
            <?php endif; ?>
            <?php if ($entry['shared_at']): ?>
                <form method="post" class="mt-3">
                    <input type="hidden" name="csrf" value="<?= handoverText($csrf) ?>">
                    <input type="hidden" name="action" value="sharing">
                    <input type="hidden" name="handover_id" value="<?= $entryId ?>">
                    <button class="btn btn-outline-danger btn-sm">Stop sharing with donors</button>
                </form>
            <?php elseif (!empty($funding[$entryId]) && $application['status'] === 'approved'): ?>
                <details class="mt-3">
                    <summary>Share with linked donors</summary>
                    <form method="post" class="mt-2">
                        <input type="hidden" name="csrf" value="<?= handoverText($csrf) ?>">
                        <input type="hidden" name="action" value="sharing">
                        <input type="hidden" name="handover_id" value="<?= $entryId ?>">
                        <input type="hidden" name="share" value="1">
                        <label class="d-block mb-2">Receiver’s consented display name
                            <input class="form-control" name="recipient_name" maxlength="120" required>
                        </label>
                        <label class="d-block mb-2">Donor-facing summary including items and quantities
                            <textarea class="form-control" name="recipient_summary" maxlength="500" required></textarea>
                        </label>
                        <p class="small">Linked donors see this summary and the handover date and category. Keep phone numbers, addresses, IDs, and medical details out of shared text and photos.</p>
                        <label class="d-block mb-2"><input type="checkbox" name="recipient_consent" value="1" required> The receiver consented to share this name and summary with linked donors.</label>
                        <label class="d-block mb-2"><input type="checkbox" name="photo_consent" value="1"> The receiver also consented to share these photos with linked donors.</label>
                        <button class="btn btn-success btn-sm">Share with linked donors</button>
                    </form>
                </details>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</main>
<script>
(() => {
    const inputs = [...document.querySelectorAll('input[type="file"]')];
    const preview = document.getElementById('handover-preview');
    if (!preview) return;
    const clear = document.getElementById('clear-handover-photos');
    const count = document.getElementById('handover-photo-count');
    const browse = document.querySelector('input[name="browse[]"]');
    let urls = [];
    function updatePreview() {
        urls.forEach(url => URL.revokeObjectURL(url));
        urls = [];
        preview.replaceChildren();
        const files = inputs.flatMap(field => [...field.files]);
        const tooMany = files.length > 3;
        const message = 'Choose up to three photos total. Clear the selection or select fewer photos.';
        browse.setCustomValidity(tooMany ? message : '');
        count.textContent = tooMany ? message : files.length + ' of 3 photos selected';
        count.classList.toggle('text-danger', tooMany);
        for (const file of files.slice(0, 3)) {
            const image = document.createElement('img');
            const url = URL.createObjectURL(file);
            urls.push(url);
            image.src = url;
            image.alt = 'Selected handover photo';
            image.width = 120;
            image.className = 'img-thumbnail';
            preview.append(image);
        }
        clear.hidden = urls.length === 0;
    }
    inputs.forEach(input => input.addEventListener('change', updatePreview));
    clear.addEventListener('click', () => {
        inputs.forEach(input => { input.value = ''; });
        updatePreview();
    });
})();
</script>
<?php include __DIR__ . '/footer.php'; ?>

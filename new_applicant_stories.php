<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/program_access.php';
require_once __DIR__ . '/includes/new_applicant_stories.php';
require_once __DIR__ . '/includes/application_cases.php';

header('Cache-Control: no-store, private');
$permissions = tmthApplicantPermissions($pdo);
if (!$permissions['admin'] && !$permissions['staff']) {
    if (!isLoggedIn()) {
        redirect('login.php?next=new-applicant-stories');
    }
    http_response_code(403);
    exit('You do not have access to applicant stories.');
}
$access = $permissions['admin'] ? 'admin' : 'applicant_stories';
$isProgrammeAdmin = $permissions['admin'];
$canManageApplicantStories = true;
$pageTitle = 'New Applicant Stories';
$_SESSION['tmth_applicant_story_token'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['tmth_applicant_story_token'];
$_SESSION['tmth_story_create_token'] ??= bin2hex(random_bytes(32));
$createToken = $_SESSION['tmth_story_create_token'];
$message = $_SESSION['tmth_applicant_story_message'] ?? '';
unset($_SESSION['tmth_applicant_story_message']);
$error = '';
$storyId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$story = null;
$media = [];
$applications = [];

function tmthStoryEsc($value): string
{
    return programEscape((string) ($value ?? ''));
}

function tmthStoryCanEdit(array $story, array $permissions): bool
{
    return $permissions['admin'] ||
        ((int) $story['created_by'] === (int) $_SESSION['user_id'] && in_array($story['status'], ['draft', 'submitted', 'rejected'], true));
}

function tmthStoryRequireApprovedApplication(PDO $pdo, int $applicationId): void
{
    $query = $pdo->prepare("SELECT id FROM applications WHERE id = ? AND status = 'approved'");
    $query->execute([$applicationId]);
    if (!$query->fetchColumn()) {
        throw new InvalidArgumentException('Link this story to an approved application and save changes first.');
    }
}

function tmthStoryPublishIssue(PDO $pdo, int $id): ?string
{
    $query = $pdo->prepare('SELECT consent_recorded, consent_summary_public, consent_photos_public, consent_video_public
        FROM tmth_applicant_stories WHERE id = ?');
    $query->execute([$id]);
    $consent = $query->fetch(PDO::FETCH_ASSOC);
    if (!$consent || !(int) $consent['consent_recorded']) {
        return 'Record and save the applicant’s consent before submitting.';
    }
    if (!(int) $consent['consent_summary_public']) {
        return 'Check the applicant’s public-summary consent and click Save changes before submitting.';
    }
    $query = $pdo->prepare('SELECT media_type, COUNT(*) AS total FROM tmth_applicant_story_media WHERE story_id = ? GROUP BY media_type');
    $query->execute([$id]);
    $types = $query->fetchAll(PDO::FETCH_KEY_PAIR);
    if (!$types) {
        return 'No media is saved yet. Click Save media privately and wait until the photo or video preview appears.';
    }
    if (!empty($types['photo']) && !(int) $consent['consent_photos_public']) {
        return 'Photo publication consent is not saved. Check photo consent and click Save changes.';
    }
    if (!empty($types['video']) && !(int) $consent['consent_video_public']) {
        return 'Video publication consent is not saved. Check video consent and click Save changes.';
    }
    return null;
}

function tmthStoryPublishable(PDO $pdo, int $id): bool
{
    return tmthStoryPublishIssue($pdo, $id) === null;
}

$isMediaUploadRequest = (string) ($_SERVER['HTTP_X_TMTH_MEDIA_UPLOAD'] ?? '') === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postStoryId = filter_input(INPUT_POST, 'story_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    try {
        if (!hash_equals($token, (string) filter_input(INPUT_POST, 'token'))) {
            http_response_code(403);
            throw new InvalidArgumentException('Your session expired. Refresh the page and try again.');
        }
        $action = (string) filter_input(INPUT_POST, 'action');
        $actorId = (int) $_SESSION['user_id'];
        $current = null;
        $savingStory = $action === 'create' || $action === 'save';
        if ($savingStory) {
            if ($action === 'create' && !hash_equals($createToken, (string) filter_input(INPUT_POST, 'create_token'))) {
                throw new InvalidArgumentException('This draft was already sent or the form expired. Reload New Applicant Stories before creating another.');
            }
            $pdo->beginTransaction();
        }
        if ($postStoryId) {
            $query = $pdo->prepare('SELECT * FROM tmth_applicant_stories WHERE id = ?' . ($savingStory ? ' FOR UPDATE' : ''));
            $query->execute([$postStoryId]);
            $current = $query->fetch(PDO::FETCH_ASSOC);
            if (!$current || (!$permissions['admin'] && (int) $current['created_by'] !== $actorId)) {
                http_response_code(404);
                throw new InvalidArgumentException('Story not found.');
            }
        }

        if ($action === 'create' || $action === 'save') {
            if ($action === 'save' && (!$current || !tmthStoryCanEdit($current, $permissions))) {
                throw new InvalidArgumentException('This story is locked for review.');
            }
            $displayName = trim((string) filter_input(INPUT_POST, 'display_name'));
            $summary = trim((string) filter_input(INPUT_POST, 'summary'));
            $postedApplication = trim((string) filter_input(INPUT_POST, 'application_id'));
            $applicationId = $postedApplication === '' ? (int) ($current['application_id'] ?? 0)
                : filter_var($postedApplication, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($applicationId === false) {
                throw new InvalidArgumentException('Enter a valid assistance application number or leave it blank to create a case.');
            }
            if ($displayName === '') {
                $displayName = 'TMTH applicant';
            }
            if (!preg_match('/\A[^\x00]{2,100}\z/us', $displayName) ||
                !preg_match('/\A[^\x00]{0,3000}\z/us', $summary)) {
                throw new InvalidArgumentException('Enter a display name under 100 characters and a summary under 3,000 characters.');
            }
            if ($applicationId) {
                $check = $pdo->prepare('SELECT status FROM applications WHERE id = ? FOR UPDATE');
                $check->execute([$applicationId]);
                $applicationStatus = $check->fetchColumn();
                if ($applicationStatus === false) {
                    throw new InvalidArgumentException('That assistance application was not found. Check the number or clear it to create a new case.');
                }
                if (($current['status'] ?? '') === 'approved' && $applicationStatus !== 'approved') {
                    throw new InvalidArgumentException('An approved story must link to an approved application.');
                }
            }

            $recorded = filter_input(INPUT_POST, 'consent_recorded') === '1';
            $method = (string) filter_input(INPUT_POST, 'consent_method');
            $summaryConsent = filter_input(INPUT_POST, 'consent_summary_public') === '1';
            $photoConsent = filter_input(INPUT_POST, 'consent_photos_public') === '1';
            $videoConsent = filter_input(INPUT_POST, 'consent_video_public') === '1';
            if ($recorded && !in_array($method, ['verbal', 'written'], true)) {
                throw new InvalidArgumentException('Record whether the applicant gave verbal or written consent.');
            }
            $consentChanged = $action === 'create' || !$recorded ||
                !(int) ($current['consent_recorded'] ?? 0) ||
                ($current['consent_method'] ?? null) !== $method ||
                (!(int) ($current['consent_summary_public'] ?? 0) && $summaryConsent) ||
                (!(int) ($current['consent_photos_public'] ?? 0) && $photoConsent) ||
                (!(int) ($current['consent_video_public'] ?? 0) && $videoConsent);
            $consentBy = !$recorded ? null : ($consentChanged ? $actorId : (int) $current['consent_recorded_by']);
            $consentAt = !$recorded ? null : ($consentChanged ? date('Y-m-d H:i:s') : $current['consent_recorded_at']);

            $trackingCode = null;
            if (!$applicationId) {
                $privateName = trim((string) filter_input(INPUT_POST, 'applicant_name'));
                $mobile = tmthCasePhone(trim((string) filter_input(INPUT_POST, 'applicant_mobile')));
                $purpose = (string) filter_input(INPUT_POST, 'applicant_purpose');
                if (!preg_match('/\A[^\p{C}]{2,100}\z/u', $privateName) ||
                    !preg_match('/\A[0-9]{10,11}\z/', $mobile) ||
                    !in_array($purpose, ['food', 'medical', 'education', 'emergency', 'other'], true)) {
                    throw new InvalidArgumentException('Enter the applicant’s private name, mobile number, and assistance category to create the application.');
                }
                $insertCase = $pdo->prepare(
                    "INSERT INTO applications (name, mobile, fund_purpose, status, application_date)
                     VALUES (?, ?, ?, 'pending', NOW())"
                );
                $insertCase->execute([$privateName, $mobile, $purpose]);
                $applicationId = (int) $pdo->lastInsertId();
                $trackingCode = tmthCaseIssueTracking($pdo, $applicationId, 'received');
            }

            if ($action === 'create') {
                $insert = $pdo->prepare('INSERT INTO tmth_applicant_stories
                    (application_id, created_by, display_name, summary, consent_recorded, consent_method,
                     consent_recorded_by, consent_recorded_at, consent_summary_public, consent_photos_public, consent_video_public)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $insert->execute([$applicationId ?: null, $actorId, $displayName, $summary, (int) $recorded,
                    $recorded ? $method : null, $consentBy, $consentAt, (int) $summaryConsent, (int) $photoConsent, (int) $videoConsent]);
                $newId = (int) $pdo->lastInsertId();
                tmthApplicantAudit($pdo, $newId, $actorId, 'create');
                tmthCaseEvent($pdo, $applicationId, $trackingCode ? 'submitted_from_story' : 'story_linked', $actorId,
                    $trackingCode ? 'received' : null, $newId);
                $pdo->commit();
                unset($_SESSION['tmth_story_create_token']);
                $_SESSION['tmth_applicant_story_message'] = $trackingCode
                    ? "Private story draft and pending assistance application #$applicationId created. Give this private tracking code only to the verified applicant: $trackingCode."
                    : "Private draft linked to assistance application #$applicationId. Add consented media, then submit for review.";
                header('Location: new_applicant_stories.php?id=' . $newId, true, 303);
                exit;
            }

            $wasPublished = $current['published_at'] !== null;
            $wasSubmitted = $current['status'] === 'submitted';
            $update = $pdo->prepare('UPDATE tmth_applicant_stories SET application_id = ?, display_name = ?, summary = ?,
                consent_recorded = ?, consent_method = ?, consent_recorded_by = ?, consent_recorded_at = ?,
                consent_summary_public = ?, consent_photos_public = ?, consent_video_public = ?,
                status = CASE WHEN ? = 1 OR status = "submitted" THEN "draft" ELSE status END,
                published_at = NULL,
                privacy_reviewed_by = NULL, privacy_reviewed_at = NULL, updated_at = CURRENT_TIMESTAMP
                WHERE id = ?');
            $update->execute([$applicationId ?: null, $displayName, $summary, (int) $recorded,
                $recorded ? $method : null, $consentBy, $consentAt, (int) $summaryConsent,
                (int) $photoConsent, (int) $videoConsent, $postStoryId]);
            tmthApplicantAudit($pdo, $postStoryId, $actorId, 'edit');
            if ($trackingCode !== null || $applicationId !== (int) ($current['application_id'] ?? 0)) {
                tmthCaseEvent($pdo, $applicationId, $trackingCode ? 'submitted_from_story' : 'story_linked', $actorId,
                    $trackingCode ? 'received' : null, $postStoryId);
            }
            $pdo->commit();
            $_SESSION['tmth_applicant_story_message'] = $trackingCode
                ? "Pending assistance application #$applicationId created and linked. The story is a private draft. Give this tracking code only to the verified applicant: $trackingCode."
                : ($wasPublished
                    ? 'Changes saved. The story is unpublished and must be reviewed again.'
                    : ($wasSubmitted ? 'Changes saved to a private draft. Submit it again for administrator review.' : 'Draft saved.'));
            header('Location: new_applicant_stories.php?id=' . $postStoryId, true, 303);
            exit;
        }

        if (!$current) {
            throw new InvalidArgumentException('Open a story before choosing this action.');
        }

        if ($action === 'add_media') {
            if (!tmthStoryCanEdit($current, $permissions)) {
                throw new InvalidArgumentException('This story is locked for review.');
            }
            if ($current['published_at'] !== null) {
                throw new InvalidArgumentException('Unpublish the story before adding media.');
            }
            if (!(int) $current['consent_recorded']) {
                throw new InvalidArgumentException('Record the applicant’s consent before adding media.');
            }
            $images = $_FILES['photos'] ?? [];
            $video = $_FILES['video'] ?? [];
            $imageCount = isset($images['name']) && is_array($images['name'])
                ? count(array_filter($images['name'], static fn($name) => $name !== '')) : 0;
            $hasVideo = ($video['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            if (!$imageCount && !$hasVideo) {
                throw new InvalidArgumentException('Take or choose one or more photos, or add a short video.');
            }
            $counts = $pdo->prepare('SELECT media_type, COUNT(*) AS total FROM tmth_applicant_story_media WHERE story_id = ? GROUP BY media_type');
            $counts->execute([$postStoryId]);
            $existing = $counts->fetchAll(PDO::FETCH_KEY_PAIR);
            if ($imageCount && !(int) $current['consent_photos_public']) {
                throw new InvalidArgumentException('Confirm the applicant agreed to publish photos before uploading them.');
            }
            if ($hasVideo && !(int) $current['consent_video_public']) {
                throw new InvalidArgumentException('Confirm the applicant agreed to publish video before uploading it.');
            }
            if ((int) ($existing['photo'] ?? 0) + $imageCount > 5) {
                throw new InvalidArgumentException('Each story can have up to five photos.');
            }
            if ($hasVideo && (int) ($existing['video'] ?? 0) > 0) {
                throw new InvalidArgumentException('Remove the existing video before adding another.');
            }
            $altText = trim((string) filter_input(INPUT_POST, 'alt_text'));
            if (!preg_match('/\A[^\x00]{5,500}\z/us', $altText)) {
                throw new InvalidArgumentException('Describe the selected photos or video in 5 to 500 characters for accessibility.');
            }
            $savedNames = [];
            $pdo->beginTransaction();
            try {
                if ($imageCount) {
                    for ($i = 0; $i < count($images['name']); $i++) {
                        if ($images['name'][$i] === '') {
                            continue;
                        }
                        $file = [
                            'name' => $images['name'][$i], 'type' => $images['type'][$i] ?? '',
                            'tmp_name' => $images['tmp_name'][$i], 'error' => $images['error'][$i],
                            'size' => $images['size'][$i],
                        ];
                        $stored = tmthApplicantStorePhoto($file);
                        $savedNames[] = $stored['storage_name'];
                        $insert = $pdo->prepare('INSERT INTO tmth_applicant_story_media
                            (story_id, media_type, storage_name, mime_type, alt_text, size_bytes, created_by)
                            VALUES (?, "photo", ?, ?, ?, ?, ?)');
                        $insert->execute([$postStoryId, $stored['storage_name'], $stored['mime_type'], $altText, $stored['size_bytes'], $actorId]);
                    }
                }
                if ($hasVideo) {
                    $stored = tmthApplicantStoreVideo($video);
                    $savedNames[] = $stored['storage_name'];
                    $insert = $pdo->prepare('INSERT INTO tmth_applicant_story_media
                        (story_id, media_type, storage_name, mime_type, alt_text, size_bytes, created_by)
                        VALUES (?, "video", ?, ?, ?, ?, ?)');
                    $insert->execute([$postStoryId, $stored['storage_name'], $stored['mime_type'], $altText, $stored['size_bytes'], $actorId]);
                }
                $pdo->commit();
                $unlock = $pdo->prepare('UPDATE tmth_applicant_stories SET status = "draft" WHERE id = ? AND status = "submitted"');
                $unlock->execute([$postStoryId]);
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                foreach ($savedNames as $name) {
                    tmthApplicantRemoveFile($name);
                }
                throw $exception;
            }
            tmthApplicantAudit($pdo, $postStoryId, $actorId, 'add_media');
            $_SESSION['tmth_applicant_story_message'] = 'Media saved privately to the draft.';
            if ($isMediaUploadRequest) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => true, 'message' => 'Media saved privately to the draft.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            header('Location: new_applicant_stories.php?id=' . $postStoryId, true, 303);
            exit;
        }

        if ($action === 'delete_media') {
            $mediaId = filter_input(INPUT_POST, 'media_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!tmthStoryCanEdit($current, $permissions) && !$permissions['admin']) {
                throw new InvalidArgumentException('This story is locked for media changes.');
            }
            if ($current['published_at'] !== null) {
                throw new InvalidArgumentException('Unpublish the story before changing its media.');
            }
            $query = $pdo->prepare('SELECT id, storage_name FROM tmth_applicant_story_media WHERE id = ? AND story_id = ?');
            $query->execute([$mediaId ?: 0, $postStoryId]);
            $row = $query->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                throw new InvalidArgumentException('Media not found.');
            }
            $delete = $pdo->prepare('DELETE FROM tmth_applicant_story_media WHERE id = ?');
            $delete->execute([$row['id']]);
            $unlock = $pdo->prepare('UPDATE tmth_applicant_stories SET status = "draft" WHERE id = ? AND status = "submitted"');
            $unlock->execute([$postStoryId]);
            tmthApplicantRemoveFile($row['storage_name']);
            tmthApplicantAudit($pdo, $postStoryId, $actorId, 'remove_media');
            $_SESSION['tmth_applicant_story_message'] = 'Media removed from the draft.';
            header('Location: new_applicant_stories.php?id=' . $postStoryId, true, 303);
            exit;
        }

        if ($action === 'submit') {
            if ((int) $current['created_by'] !== $actorId ||
                !in_array($current['status'], ['draft', 'rejected'], true)) {
                throw new InvalidArgumentException('Only the story’s staff owner can submit this draft.');
            }
            $publishIssue = tmthStoryPublishIssue($pdo, $postStoryId);
            if ($publishIssue !== null) {
                throw new InvalidArgumentException($publishIssue);
            }
            $update = $pdo->prepare('UPDATE tmth_applicant_stories SET status = "submitted", rejection_note = NULL,
                privacy_reviewed_by = NULL, privacy_reviewed_at = NULL WHERE id = ?');
            $update->execute([$postStoryId]);
            tmthApplicantAudit($pdo, $postStoryId, $actorId, 'submit');
            $_SESSION['tmth_applicant_story_message'] = 'Submitted for administrator review.';
            header('Location: new_applicant_stories.php?id=' . $postStoryId, true, 303);
            exit;
        }

        if (!$permissions['admin']) {
            throw new InvalidArgumentException('Only an administrator can review or publish stories.');
        }
        if ($action === 'approve') {
            tmthStoryRequireApprovedApplication($pdo, (int) $current['application_id']);
            if ($current['status'] !== 'submitted' || !tmthStoryPublishable($pdo, $postStoryId)) {
                throw new InvalidArgumentException('The story is not ready for approval. Check consent and media.');
            }
            $update = $pdo->prepare('UPDATE tmth_applicant_stories SET status = "approved", approved_by = ?,
                approved_at = CURRENT_TIMESTAMP, rejection_note = NULL WHERE id = ? AND status = "submitted"');
            $update->execute([$actorId, $postStoryId]);
            $_SESSION['tmth_applicant_story_message'] = 'Story approved. Review privacy and publish when ready.';
        } elseif ($action === 'reject') {
            $note = trim((string) filter_input(INPUT_POST, 'rejection_note'));
            if ($current['status'] !== 'submitted' || !preg_match('/\A[^\x00]{1,1000}\z/us', $note)) {
                throw new InvalidArgumentException('Enter a short reason for the staff member.');
            }
            $update = $pdo->prepare('UPDATE tmth_applicant_stories SET status = "rejected", rejection_note = ? WHERE id = ?');
            $update->execute([$note, $postStoryId]);
            $_SESSION['tmth_applicant_story_message'] = 'Story returned to staff for changes.';
        } elseif ($action === 'publish') {
            tmthStoryRequireApprovedApplication($pdo, (int) $current['application_id']);
            if ($current['status'] !== 'approved' || !tmthStoryPublishable($pdo, $postStoryId) ||
                filter_input(INPUT_POST, 'privacy_reviewed') !== 'confirmed') {
                throw new InvalidArgumentException('Approve the story, confirm privacy review, and verify all media consent before publishing.');
            }
            $update = $pdo->prepare('UPDATE tmth_applicant_stories SET published_at = CURRENT_TIMESTAMP,
                privacy_reviewed_by = ?, privacy_reviewed_at = CURRENT_TIMESTAMP WHERE id = ? AND status = "approved"');
            $update->execute([$actorId, $postStoryId]);
            $_SESSION['tmth_applicant_story_message'] = 'Applicant story published on the public site.';
        } elseif ($action === 'unpublish') {
            $update = $pdo->prepare('UPDATE tmth_applicant_stories SET published_at = NULL,
                privacy_reviewed_by = NULL, privacy_reviewed_at = NULL, status = "approved"
                WHERE id = ? AND published_at IS NOT NULL');
            $update->execute([$postStoryId]);
            $_SESSION['tmth_applicant_story_message'] = 'Story unpublished.';
        } elseif ($action === 'withdraw') {
            $update = $pdo->prepare('UPDATE tmth_applicant_stories SET status = "withdrawn", published_at = NULL,
                consent_recorded = 0, consent_method = NULL, consent_recorded_by = NULL, consent_recorded_at = NULL,
                consent_summary_public = 0, consent_photos_public = 0, consent_video_public = 0,
                withdrawn_by = ?, withdrawn_at = CURRENT_TIMESTAMP WHERE id = ?');
            $update->execute([$actorId, $postStoryId]);
            $_SESSION['tmth_applicant_story_message'] = 'Consent withdrawn. The public story and media are no longer accessible.';
        } elseif ($action === 'archive') {
            $update = $pdo->prepare('UPDATE tmth_applicant_stories SET status = "archived", published_at = NULL WHERE id = ?');
            $update->execute([$postStoryId]);
            $_SESSION['tmth_applicant_story_message'] = 'Story archived and unpublished.';
        } elseif ($action === 'delete') {
            $query = $pdo->prepare('SELECT storage_name FROM tmth_applicant_story_media WHERE story_id = ?');
            $query->execute([$postStoryId]);
            $names = $query->fetchAll(PDO::FETCH_COLUMN);
            tmthApplicantAudit($pdo, $postStoryId, $actorId, 'delete');
            $delete = $pdo->prepare('DELETE FROM tmth_applicant_stories WHERE id = ?');
            $delete->execute([$postStoryId]);
            foreach ($names as $name) {
                tmthApplicantRemoveFile($name);
            }
            $_SESSION['tmth_applicant_story_message'] = 'Story and its media were deleted.';
            header('Location: new_applicant_stories.php', true, 303);
            exit;
        } else {
            throw new InvalidArgumentException('Choose a valid story action.');
        }
        tmthApplicantAudit($pdo, $postStoryId, $actorId, $action);
        header('Location: new_applicant_stories.php?id=' . $postStoryId, true, 303);
        exit;
    } catch (InvalidArgumentException $exception) {
        if (($savingStory ?? false) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception->getMessage();
        if ($isMediaUploadRequest) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => $error], JSON_UNESCAPED_UNICODE);
            exit;
        }
    } catch (Throwable $exception) {
        if (($savingStory ?? false) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('TMTH applicant story operation failed: ' . get_class($exception));
        http_response_code(503);
        $error = 'The story could not be saved. Check the migration and media storage, then try again.';
        if ($isMediaUploadRequest) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => $error], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
}

if ($storyId) {
    $query = $pdo->prepare('SELECT s.*, u.name AS staff_name, consent_user.name AS consent_staff_name
        FROM tmth_applicant_stories AS s
        JOIN users AS u ON u.id = s.created_by
        LEFT JOIN users AS consent_user ON consent_user.id = s.consent_recorded_by
        WHERE s.id = ?');
    $query->execute([$storyId]);
    $story = $query->fetch(PDO::FETCH_ASSOC);
    if (!$story || (!$permissions['admin'] && (int) $story['created_by'] !== (int) $_SESSION['user_id'])) {
        http_response_code(404);
        exit('Story not found.');
    }
    $query = $pdo->prepare('SELECT id, media_type, mime_type, alt_text, size_bytes, storage_name FROM tmth_applicant_story_media
        WHERE story_id = ? ORDER BY sort_order, id');
    $query->execute([$storyId]);
    $media = $query->fetchAll(PDO::FETCH_ASSOC);
}

try {
if (!$storyId) {
    if ($permissions['admin']) {
        $query = $pdo->query('SELECT s.id, s.display_name, s.summary, s.status, s.created_at, s.updated_at, u.name AS staff_name
            FROM tmth_applicant_stories AS s JOIN users AS u ON u.id = s.created_by ORDER BY s.updated_at DESC LIMIT 100');
    } else {
        $query = $pdo->prepare('SELECT s.id, s.display_name, s.summary, s.status, s.created_at, s.updated_at, u.name AS staff_name
            FROM tmth_applicant_stories AS s JOIN users AS u ON u.id = s.created_by
            WHERE s.created_by = ? ORDER BY s.updated_at DESC LIMIT 100');
        $query->execute([(int) $_SESSION['user_id']]);
    }
    $stories = $query->fetchAll(PDO::FETCH_ASSOC);
} else {
    $stories = [];
}
} catch (PDOException $exception) {
    $stories = [];
    error_log('TMTH applicant story list unavailable');
    $error = 'Applicant stories are temporarily unavailable. Try again later.';
}

include __DIR__ . '/includes/program_staff_header.php';
?>
<h1><?= tmthStoryEsc($pageTitle) ?> <small lang="bn">নতুন আবেদনকারীর গল্প</small></h1>
<p>Record a short, respectful story. Private application details are never shown on the public page. Public media and summaries require the applicant’s consent and administrator approval.<br><span lang="bn">সংক্ষিপ্ত ও সম্মানজনকভাবে আবেদনকারীর গল্প লিখুন। ব্যক্তিগত আবেদনের তথ্য প্রকাশ করা হবে না। প্রকাশের আগে আবেদনকারীর সম্মতি ও প্রশাসকের অনুমোদন আবশ্যক।</span></p>
<?php if ($message !== ''): ?><p class="notice" role="status"><?= tmthStoryEsc($message) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="notice error" role="alert"><?= tmthStoryEsc($error) ?></p><?php endif; ?>

<?php if (!$storyId): ?>
    <?php if (!$permissions['admin']): ?>
        <h2>Create a private draft <small lang="bn">ব্যক্তিগত খসড়া তৈরি</small></h2>
        <form method="post" class="workflow-form">
            <input type="hidden" name="token" value="<?= tmthStoryEsc($token) ?>">
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="create_token" value="<?= tmthStoryEsc($createToken) ?>">
            <?php include __DIR__ . '/includes/new_applicant_story_fields.php'; ?>
            <button type="submit">Create private draft</button>
        </form>
    <?php else: ?>
        <p><a href="new_applicant_stories.php?new=1">Create a story draft</a></p>
    <?php endif; ?>
    <?php if ($permissions['admin'] && filter_input(INPUT_GET, 'new') === '1'): ?>
        <h2>Create a private draft</h2>
        <form method="post" class="workflow-form">
            <input type="hidden" name="token" value="<?= tmthStoryEsc($token) ?>">
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="create_token" value="<?= tmthStoryEsc($createToken) ?>">
            <?php include __DIR__ . '/includes/new_applicant_story_fields.php'; ?>
            <button type="submit">Create private draft</button>
        </form>
    <?php endif; ?>
    <h2><?= $permissions['admin'] ? 'All applicant stories' : 'My applicant stories' ?></h2>
    <?php if (!$stories): ?><p>No stories have been drafted yet.</p><?php else: ?>
        <div class="table-scroll" tabindex="0" role="region" aria-label="Applicant story list">
            <table><thead><tr><th>Applicant</th><th>Summary</th><th>Status</th><th>Updated</th><th>Staff</th></tr></thead><tbody>
            <?php foreach ($stories as $item): ?>
                <tr>
                    <th scope="row"><a href="new_applicant_stories.php?id=<?= (int) $item['id'] ?>"><?= tmthStoryEsc($item['display_name']) ?></a></th>
                    <td><?= tmthStoryEsc((function_exists('mb_strimwidth') ? mb_strimwidth((string) $item['summary'], 0, 110, '…', 'UTF-8') : substr((string) $item['summary'], 0, 107) . '…')) ?></td>
                    <td><?= tmthStoryEsc(ucfirst($item['status'])) ?></td>
                    <td><?= tmthStoryEsc($item['updated_at']) ?></td>
                    <td><?= tmthStoryEsc($item['staff_name']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody></table>
        </div>
    <?php endif; ?>
<?php elseif ($story): ?>
    <?php
    $canEdit = tmthStoryCanEdit($story, $permissions);
    $mediaByType = ['photo' => [], 'video' => []];
    foreach ($media as $item) {
        $mediaByType[$item['media_type']][] = $item;
    }
    ?>
    <p><a href="new_applicant_stories.php">← Back to stories</a> · Status: <strong><?= tmthStoryEsc(ucfirst($story['status'])) ?></strong></p>
    <?php if ($story['application_id']): ?>
        <p>Assistance application
            <?php if ($permissions['admin']): ?>
                <a href="admin/application_case.php?id=<?= (int) $story['application_id'] ?>">#<?= (int) $story['application_id'] ?></a>
            <?php else: ?>
                #<?= (int) $story['application_id'] ?>
            <?php endif; ?>
            · Approve the assistance application in Admin → Applications before approving the story.
        </p>
    <?php endif; ?>
    <?php if ($story['rejection_note']): ?><p class="notice error">Administrator feedback: <?= tmthStoryEsc($story['rejection_note']) ?></p><?php endif; ?>
    <?php if ($canEdit): ?>
        <h2>Edit private story details</h2>
        <form method="post" class="workflow-form">
            <input type="hidden" name="token" value="<?= tmthStoryEsc($token) ?>">
            <input type="hidden" name="story_id" value="<?= (int) $storyId ?>">
            <input type="hidden" name="action" value="save">
            <?php include __DIR__ . '/includes/new_applicant_story_fields.php'; ?>
            <button type="submit">Save changes</button>
        </form>
    <?php else: ?>
        <section class="workflow-record"><h2><?= tmthStoryEsc($story['display_name']) ?></h2>
            <p><?= nl2br(tmthStoryEsc($story['summary'])) ?></p>
            <p>Applicant consent recorded: <?= (int) $story['consent_recorded'] ? 'Yes' : 'No' ?>
                <?php if ($story['consent_recorded_at']): ?>by <?= tmthStoryEsc($story['consent_staff_name'] ?: 'authorized staff') ?>
                    on <?= tmthStoryEsc($story['consent_recorded_at']) ?> (<?= tmthStoryEsc($story['consent_method']) ?>)<?php endif; ?> ·
                Public summary consent: <?= (int) $story['consent_summary_public'] ? 'Yes' : 'No' ?> ·
                Photo consent: <?= (int) $story['consent_photos_public'] ? 'Yes' : 'No' ?> ·
                Video consent: <?= (int) $story['consent_video_public'] ? 'Yes' : 'No' ?></p>
        </section>
    <?php endif; ?>

    <h2>Photos and video</h2>
    <p>Images are resized and re-encoded to remove metadata. Videos are limited to 45 seconds; compression uses FFmpeg when available.</p>
    <?php foreach ($media as $item): ?>
        <article class="workflow-record">
            <?php if ($item['media_type'] === 'photo'): ?>
                <img src="new_applicant_media.php?media=<?= (int) $item['id'] ?>" alt="<?= tmthStoryEsc($item['alt_text']) ?>" style="max-width:min(100%,36rem);height:auto">
            <?php else: ?>
                <video controls playsinline preload="metadata" style="max-width:min(100%,36rem);height:auto">
                    <source src="new_applicant_media.php?media=<?= (int) $item['id'] ?>" type="<?= tmthStoryEsc($item['mime_type']) ?>">
                </video>
            <?php endif; ?>
            <p><?= tmthStoryEsc($item['alt_text']) ?><br><?= tmthStoryEsc($item['media_type'] === 'photo' ? 'Photo' : 'Video') ?> · <?= number_format((int) $item['size_bytes'] / 1048576, 2) ?> MB</p>
            <?php if ($canEdit || $permissions['admin']): ?>
                <form method="post">
                    <input type="hidden" name="token" value="<?= tmthStoryEsc($token) ?>">
                    <input type="hidden" name="story_id" value="<?= (int) $storyId ?>">
                    <input type="hidden" name="media_id" value="<?= (int) $item['id'] ?>">
                    <button type="submit" name="action" value="delete_media">Remove media</button>
                </form>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>

    <?php if ($canEdit): ?>
        <?php if ($story['published_at'] === null && (int) $story['consent_recorded'] === 1 && ((int) $story['consent_photos_public'] === 1 || (int) $story['consent_video_public'] === 1)): ?>
        <h3>Add photos or a video <small lang="bn">ছবি বা ভিডিও যোগ করুন</small></h3>
        <form method="post" enctype="multipart/form-data" class="workflow-form" id="story-media-form">
            <input type="hidden" name="token" value="<?= tmthStoryEsc($token) ?>">
            <input type="hidden" name="story_id" value="<?= (int) $storyId ?>">
            <input type="hidden" name="action" value="add_media">
            <label>Media description for accessibility (5–500 characters; describe each selected photo or the video) 
                <textarea name="alt_text" minlength="5" maxlength="500" rows="2" required></textarea>
            </label>
            <?php if ((int) $story['consent_photos_public'] === 1): ?>
                <label>Take or upload up to five photos (originals up to 40 MB and 50 megapixels; automatically resized to 1,600 px max and compressed to JPEG)
                    <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" capture="environment" multiple>
                </label>
            <?php endif; ?>
            <?php if ((int) $story['consent_video_public'] === 1): ?>
            <fieldset>
                <legend>Record a short video or upload one</legend>
                <video id="story-camera-preview" autoplay muted playsinline hidden style="max-width:min(100%,36rem);height:auto"></video>
                <p id="story-recording-status" role="status">Use Record video for a compressed 45-second clip. Uploads are limited to 25 MB; without FFmpeg, clips must be under 8 MB and the server needs FFprobe to verify them.</p>
                <button type="button" id="story-start-recording">Start camera</button>
                <button type="button" id="story-stop-recording" disabled>Stop and use clip</button>
                <label>Or choose a video file
                    <input type="file" id="story-video-file" name="video" accept="video/mp4,video/webm,video/quicktime">
                </label>
            </fieldset>
            <?php endif; ?>
            <progress id="story-upload-progress" max="100" value="0" hidden aria-label="Upload progress"></progress>
            <p id="story-upload-status" role="status" aria-live="polite"></p>
            <button type="submit">Save media privately · ব্যক্তিগতভাবে সংরক্ষণ</button>
        </form>
        <script src="assets/js/new-applicant-media.js?v=6" defer></script>
        <?php else: ?>
            <p class="notice"><?= $story['published_at'] !== null ? 'Unpublish this story before editing its media.' : 'Save explicit consent for the selected photo or video type before opening the camera or uploading media.' ?></p>
        <?php endif; ?>
        <form method="post" class="workflow-form">
            <input type="hidden" name="token" value="<?= tmthStoryEsc($token) ?>">
            <input type="hidden" name="story_id" value="<?= (int) $storyId ?>">
            <button type="submit" name="action" value="submit">Submit story for admin review · পর্যালোচনার জন্য জমা দিন</button>
        </form>
    <?php endif; ?>

    <?php if ($permissions['admin']): ?>
        <?php if ($story['status'] === 'submitted'): ?>
            <form method="post" class="workflow-form">
                <input type="hidden" name="token" value="<?= tmthStoryEsc($token) ?>">
                <input type="hidden" name="story_id" value="<?= (int) $storyId ?>">
                <button type="submit" name="action" value="approve">Approve story · অনুমোদন</button>
                <label>Reason to return to staff
                    <textarea name="rejection_note" maxlength="1000" required></textarea>
                </label>
                <button type="submit" name="action" value="reject">Reject and return · সংশোধনের জন্য ফেরত</button>
            </form>
        <?php endif; ?>
        <?php if ($story['status'] === 'approved' && $story['published_at'] === null): ?>
            <form method="post" class="workflow-form">
                <input type="hidden" name="token" value="<?= tmthStoryEsc($token) ?>">
                <input type="hidden" name="story_id" value="<?= (int) $storyId ?>">
                <label><input type="checkbox" name="privacy_reviewed" value="confirmed" required>
                    I reviewed every photo/video and summary for private information and confirmed that the recorded applicant consent covers all published material.
                </label>
                <button type="submit" name="action" value="publish">Publish on New Applicants · প্রকাশ করুন</button>
            </form>
        <?php endif; ?>
        <?php if ($story['published_at'] !== null): ?>
            <p>Published: <?= tmthStoryEsc($story['published_at']) ?></p>
            <form method="post" class="workflow-form">
                <input type="hidden" name="token" value="<?= tmthStoryEsc($token) ?>">
                <input type="hidden" name="story_id" value="<?= (int) $storyId ?>">
                <button type="submit" name="action" value="unpublish">Unpublish story</button>
            </form>
        <?php endif; ?>
        <?php if ($story['status'] !== 'withdrawn'): ?>
            <form method="post" class="workflow-form">
                <input type="hidden" name="token" value="<?= tmthStoryEsc($token) ?>">
                <input type="hidden" name="story_id" value="<?= (int) $storyId ?>">
                <button type="submit" name="action" value="withdraw">Withdraw consent and remove public story · সম্মতি প্রত্যাহার ও প্রকাশ বন্ধ</button>
            </form>
        <?php endif; ?>
        <?php if ($story['status'] !== 'archived' && $story['status'] !== 'withdrawn'): ?>
            <form method="post" class="workflow-form">
                <input type="hidden" name="token" value="<?= tmthStoryEsc($token) ?>">
                <input type="hidden" name="story_id" value="<?= (int) $storyId ?>">
                <button type="submit" name="action" value="archive">Archive story · সংরক্ষণাগারে রাখুন</button>
            </form>
        <?php endif; ?>
        <form method="post" class="workflow-form">
            <input type="hidden" name="token" value="<?= tmthStoryEsc($token) ?>">
            <input type="hidden" name="story_id" value="<?= (int) $storyId ?>">
            <button type="submit" name="action" value="delete" onclick="return confirm('Permanently delete this story and its media?')">Delete story and media · গল্প ও মিডিয়া মুছুন</button>
        </form>
    <?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>

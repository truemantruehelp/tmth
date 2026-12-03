<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/program_workflow.php';
require_once __DIR__ . '/../includes/gp_chat_accounts.php';

$access = requireProgramAccess($pdo);
$isProgrammeAdmin = $access === 'admin';
if (!$isProgrammeAdmin && $access !== 'gp') {
    http_response_code(403);
    exit('Doctor or administrator access is required.');
}

$pageTitle = $isProgrammeAdmin ? 'Doctor directory' : 'My doctor profile';
$id = $isProgrammeAdmin
    ? filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : (int) $_SESSION['user_id'];
$fields = [
    'professional_name' => ['Professional name', 150, true, 'text'],
    'qualifications' => ['Qualifications', 255, false, 'text'],
    'specialty' => ['Specialty', 120, false, 'text'],
    'designation' => ['Designation', 120, false, 'text'],
    'registration_number' => ['BMDC registration number', 60, false, 'text'],
    'joined_on' => ['TMTH joining date', 10, false, 'date'],
    'service_mode' => ['Service mode', 30, false, 'select'],
    'availability' => ['Availability', 255, false, 'text'],
    'work_email' => ['Work email', 150, false, 'email'],
    'work_phone' => ['Work phone', 40, false, 'tel'],
];
$modes = ['On-site', 'Remote', 'Hybrid'];
$_SESSION['gp_doctor_token'] ??= bin2hex(random_bytes(32));
$doctor = null;
$request = null;
$requestedValues = [];
$requestFeedback = $_SESSION['gp_doctor_feedback'] ?? '';
unset($_SESSION['gp_doctor_feedback']);
$directory = [];
$error = '';
$values = [];
$verified = false;
$query = "SELECT u.id, u.name, u.email,
                 EXISTS (SELECT 1 FROM tmth_gp_doctor_profile_requests r WHERE r.user_id = u.id) AS has_request,
                 (p.user_id IS NOT NULL) AS has_profile,
                 (u.status = 'active' AND u.role = 'user' AND COALESCE(u.is_guest, 0) = 0
                  AND COALESCE(s.program, '') = 'gp') AS serving,
                 p.*
          FROM users u
          LEFT JOIN tmth_program_staff s ON s.user_id = u.id
          LEFT JOIN tmth_gp_doctor_profiles p ON p.user_id = u.id
          WHERE (s.program = 'gp' OR p.user_id IS NOT NULL)";

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$id ||
            !hash_equals($_SESSION['gp_doctor_token'], (string) filter_input(INPUT_POST, 'token'))) {
            http_response_code(403);
            exit('A valid profile and form session are required.');
        }
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
        $lock->execute([$id]);
        $lock->fetchColumn();
    }

    if ($id) {
        $statement = $pdo->prepare($query . ' AND u.id = ?');
        $statement->execute([$id]);
        $doctor = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$doctor) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            http_response_code(404);
            exit('Doctor not found.');
        }
        $values = ['professional_name' => $doctor['professional_name'] ?? $doctor['name']] + $doctor;
        $verified = $doctor['verified_at'] !== null;
        $pending = $pdo->prepare(
            'SELECT request_key, proposed_fields, linkedin_url, cv_filename
             FROM tmth_gp_doctor_profile_requests WHERE user_id = ?'
        );
        $pending->execute([$id]);
        $request = $pending->fetch(PDO::FETCH_ASSOC);
        if ($request) {
            $requestedValues = json_decode($request['proposed_fields'], true, 512, JSON_THROW_ON_ERROR);
        }

        if (isset($_GET['cv'])) {
            if (!$request || !$request['cv_filename']) {
                http_response_code(404);
                exit('CV unavailable.');
            }
            $cv = $pdo->prepare('SELECT cv_data FROM tmth_gp_doctor_profile_requests WHERE user_id = ? AND request_key = ?');
            $cv->execute([$id, $request['request_key']]);
            $contents = $cv->fetchColumn();
            if ($contents === false) {
                http_response_code(404);
                exit('CV unavailable.');
            }
            header('Content-Type: application/octet-stream');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, no-store');
            header('Content-Disposition: attachment; filename="' . $request['cv_filename'] . '"');
            echo $contents;
            exit;
        }
    } elseif ($isProgrammeAdmin) {
        $directory = $pdo->query($query . ' ORDER BY EXISTS (SELECT 1 FROM tmth_gp_doctor_profile_requests r WHERE r.user_id = u.id) DESC, serving DESC, COALESCE(p.professional_name, u.name), u.id')
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = filter_input(INPUT_POST, 'action') ?? 'save';
        if ($isProgrammeAdmin && in_array($action, ['approve', 'reject'], true)) {
            if (!$request || !hash_equals($request['request_key'], (string) filter_input(INPUT_POST, 'request_key'))) {
                throw new InvalidArgumentException('This request has changed. Reopen the profile before reviewing it.');
            }
            if ($action === 'reject') {
                $pdo->prepare('DELETE FROM tmth_gp_doctor_profile_requests WHERE user_id = ?')->execute([$id]);
                gpChatNotice($pdo, (int) $id, (int) $_SESSION['user_id'], 'Your requested profile update was declined.');
                $pdo->commit();
                $_SESSION['gp_doctor_feedback'] = 'Profile update declined.';
                header('Location: gp_doctors.php?id=' . $id, true, 303);
                exit;
            }
        } elseif (($isProgrammeAdmin && $action !== 'save') || (!$isProgrammeAdmin && $action !== 'request')) {
            http_response_code(403);
            exit('This action is unavailable.');
        }

        foreach ($fields as $key => $spec) {
            $values[$key] = trim((string) filter_input(INPUT_POST, $key));
        }
        $data = $action === 'approve' ? $requestedValues : workflowFields($fields);
        if (!workflowDate($data['joined_on']) ||
            ($data['service_mode'] !== null && !in_array($data['service_mode'], $modes, true)) ||
            ($data['work_email'] !== null && !filter_var($data['work_email'], FILTER_VALIDATE_EMAIL))) {
            throw new InvalidArgumentException('Check the joining date, service mode and work email.');
        }

        if (!$isProgrammeAdmin) {
            $linkedin = trim((string) filter_input(INPUT_POST, 'linkedin_url'));
            if ($linkedin !== '' && !preg_match('~^https://(?:[a-z]{2}\.|www\.)?linkedin\.com/in/[a-z0-9_%.-]+/?(?:\?[^\s#]*)?$~iD', $linkedin)) {
                throw new InvalidArgumentException('Enter a valid HTTPS LinkedIn profile URL.');
            }
            if (strlen($linkedin) > 500) {
                throw new InvalidArgumentException('The LinkedIn URL must be 500 characters or fewer.');
            }
            $upload = $_FILES['cv'] ?? null;
            $cvName = null;
            $cvData = null;
            if ($upload && $upload['error'] !== UPLOAD_ERR_NO_FILE) {
                if ($upload['error'] !== UPLOAD_ERR_OK || $upload['size'] > 2 * 1024 * 1024 ||
                    !is_uploaded_file($upload['tmp_name'])) {
                    throw new InvalidArgumentException('Upload a CV of 2 MB or less.');
                }
                $extension = strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION));
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
                $allowed = [
                    'pdf' => ['application/pdf'],
                    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
                    'txt' => ['text/plain'],
                ];
                if (!in_array($mime, $allowed[$extension] ?? [], true)) {
                    throw new InvalidArgumentException('Choose a PDF, DOCX or plain text CV.');
                }
                $cvName = 'doctor-cv.' . $extension;
                $cvData = file_get_contents($upload['tmp_name']);
                if ($cvData === false) {
                    throw new InvalidArgumentException('The uploaded CV could not be read.');
                }
            }
            $save = $pdo->prepare(
                'INSERT INTO tmth_gp_doctor_profile_requests
                    (user_id, request_key, proposed_fields, linkedin_url, cv_filename, cv_data)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE request_key = VALUES(request_key),
                    proposed_fields = VALUES(proposed_fields), linkedin_url = VALUES(linkedin_url),
                    cv_filename = COALESCE(VALUES(cv_filename), cv_filename),
                    cv_data = COALESCE(VALUES(cv_data), cv_data)'
            );
            $save->execute([$id, bin2hex(random_bytes(16)), json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
                $linkedin === '' ? null : $linkedin, $cvName, $cvData]);
            $pdo->commit();
            $_SESSION['gp_doctor_feedback'] = 'Profile update submitted for administrator review.';
            header('Location: gp_doctors.php', true, 303);
            exit;
        }

        $registration = $data['registration_number'];
        $identityChanged = $doctor['has_profile'] &&
            ($registration !== $doctor['registration_number'] ||
                $data['professional_name'] !== $doctor['professional_name']);
        $verify = $action === 'approve'
            ? ($verified && !$identityChanged)
            : filter_input(INPUT_POST, 'verified') === 'yes';
        if ($verify && ($registration === null || $identityChanged)) {
            throw new InvalidArgumentException('Save the name and registration number first, then mark the saved profile verified.');
        }
        $columns = [...array_keys($fields), 'verified_at'];
        $verifiedAt = $verify ? ($doctor['verified_at'] ?? gmdate('Y-m-d H:i:s')) : null;
        $parameters = [...array_values($data), $verifiedAt, $id];
        if ($doctor['has_profile']) {
            $assignments = implode(', ', array_map(static fn($column) => "$column = ?", $columns));
            $statement = $pdo->prepare("UPDATE tmth_gp_doctor_profiles SET $assignments WHERE user_id = ?");
        } else {
            $names = implode(', ', $columns);
            $placeholders = implode(', ', array_fill(0, count($parameters), '?'));
            $statement = $pdo->prepare(
                "INSERT INTO tmth_gp_doctor_profiles ($names, user_id) VALUES ($placeholders)"
            );
        }
        $statement->execute($parameters);
        if ($action === 'approve') {
            $pdo->prepare('DELETE FROM tmth_gp_doctor_profile_requests WHERE user_id = ?')->execute([$id]);
            gpChatNotice($pdo, (int) $id, (int) $_SESSION['user_id'], 'Your requested profile update was approved.');
        }
        $pdo->commit();
        $_SESSION['gp_doctor_saved'] = (int) $id;
        header('Location: gp_doctors.php?id=' . $id, true, 303);
        exit;
    }
} catch (InvalidArgumentException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(422);
    $error = $exception->getMessage();
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $duplicate = ($exception->errorInfo[1] ?? null) === 1062;
    http_response_code($duplicate ? 422 : 503);
    $error = $duplicate ? 'That BMDC registration number is already on another doctor profile.'
        : 'Doctor profiles are temporarily unavailable.';
    if (!$duplicate) {
        error_log('TMTH doctor profile operation failed');
    }
}

$saved = $id && ($_SESSION['gp_doctor_saved'] ?? null) === (int) $id;
if ($saved) unset($_SESSION['gp_doctor_saved']);
require __DIR__ . '/../includes/program_staff_header.php';
?>
<h1><?= programEscape($pageTitle) ?></h1>
<?php if ($requestFeedback !== ''): ?><p class="notice" role="status"><?= programEscape($requestFeedback) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
<?php if ($saved): ?><p class="notice" role="status">Doctor profile saved.</p><?php endif; ?>
<details class="workflow-record"<?= $doctor && !$verified ? ' open' : '' ?>>
    <summary>Find or verify a BMDC registration number</summary>
    <form method="get" action="https://www.google.com/search" target="_blank" rel="noopener noreferrer" class="filters">
        <label>Search public profiles by doctor name
            <input type="search" name="q" maxlength="150" required
                   placeholder="Public professional name">
        </label>
        <input type="hidden" name="as_epq" value="BMDC">
        <button type="submit">Search the web</button>
    </form>
    <p>This opens Google in a new tab and sends the name you enter. If several doctors have the same name, add the public hospital or clinic name to narrow the results.</p>
    <ol>
        <li>If you need the number, search by the doctor's full professional name on
            <a href="https://doctime.com.bd/doctors" target="_blank" rel="noopener noreferrer">DocTime</a>
            or <a href="https://padma-bd.com/consultant/doctors/" target="_blank" rel="noopener noreferrer">Padma Diagnostic Centre</a>.
            Look for a BMDC number on the profile and compare the specialty and workplace.
            If the profile has no number, check the doctor's registration certificate.</li>
        <li>Open the <a href="https://verify.bmdc.org.bd/" target="_blank" rel="noopener noreferrer">official BMDC registration checker</a>.
            Enter the full number, select MBBS or BDS, and complete the CAPTCHA.
            Compare the full name, registration status and validity with the doctor's details.</li>
        <?php if ($isProgrammeAdmin): ?>
            <li>Save the registration number on the doctor profile and mark it verified after confirming it with BMDC.</li>
        <?php else: ?>
            <li>Enter your confirmed registration number in the profile update form for administrator review.</li>
        <?php endif; ?>
    </ol>
</details>
<?php if ($doctor): ?>
    <?php if ($isProgrammeAdmin): ?><p><a href="gp_doctors.php">Back to doctor directory</a></p><?php endif; ?>
    <h2><?= programEscape($doctor['professional_name'] ?? $doctor['name']) ?></h2>
    <p><?= $doctor['serving'] ? 'Active GP assignment' : 'Inactive GP assignment' ?> ·
       <?= $verified ? 'Registration verified' : 'Registration pending verification' ?></p>
    <?php if ($request && $isProgrammeAdmin): ?>
        <section class="workflow-record">
            <h3>Pending profile update</h3>
            <dl>
                <?php foreach ($fields as $key => [$label]): ?>
                    <dt><?= programEscape($label) ?></dt>
                    <dd><?= programEscape($requestedValues[$key] ?? '—') ?></dd>
                <?php endforeach; ?>
            </dl>
            <?php if ($request['linkedin_url']): ?>
                <p><a href="<?= programEscape($request['linkedin_url']) ?>" target="_blank" rel="noopener noreferrer">Open LinkedIn profile</a></p>
            <?php endif; ?>
            <?php if ($request['cv_filename']): ?>
                <p><a href="?id=<?= (int) $id ?>&amp;cv=1">Download submitted CV</a></p>
            <?php endif; ?>
            <form method="post" class="workflow-form">
                <input type="hidden" name="token" value="<?= programEscape($_SESSION['gp_doctor_token']) ?>">
                <input type="hidden" name="request_key" value="<?= programEscape($request['request_key']) ?>">
                <button name="action" value="approve">Approve profile update</button>
                <button name="action" value="reject">Decline profile update</button>
            </form>
        </section>
    <?php endif; ?>
    <?php if (!$isProgrammeAdmin && $request): ?>
        <p class="notice">You have a pending update. Submitting this form replaces that request.</p>
        <?php $values = $requestedValues; ?>
    <?php endif; ?>
        <form method="post" enctype="multipart/form-data" class="workflow-form">
            <input type="hidden" name="token" value="<?= programEscape($_SESSION['gp_doctor_token']) ?>">
            <?php foreach ($fields as $key => $field): ?>
                <?php if ($key !== 'service_mode'): ?>
                    <?php workflowFieldInputs([$key => $field], $values); ?>
                <?php else: ?>
                    <label>Service mode
                        <select name="service_mode">
                            <option value="">Select service mode</option>
                            <?php foreach ($modes as $mode): ?>
                                <option <?= ($values[$key] ?? '') === $mode ? 'selected' : '' ?>><?= $mode ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if ($isProgrammeAdmin): ?>
            <label class="gp-create-id">
                <input type="checkbox" name="verified" value="yes" <?= $verified ? 'checked' : '' ?>>
                I have verified this name and registration number against BMDC records.
            </label>
            <button type="submit" name="action" value="save">Save doctor profile</button>
            <?php else: ?>
                <label>LinkedIn profile URL
                    <input type="url" name="linkedin_url" maxlength="500" value="<?= programEscape($request['linkedin_url'] ?? '') ?>">
                </label>
                <label>CV for administrator review (PDF, DOCX or TXT, up to 2 MB)
                    <input type="file" name="cv" accept=".pdf,.docx,.txt">
                </label>
                <?php if (!empty($request['cv_filename'])): ?><p><a href="?cv=1">Download your submitted CV</a></p><?php endif; ?>
                <label>Paste LinkedIn or CV text to help fill in the form
                    <textarea id="profile-source" maxlength="16000" rows="4"></textarea>
                </label>
                <button type="button" id="profile-prefill">Fill blank fields from text</button>
                <p id="profile-prefill-feedback" role="status"></p>
                <button type="submit" name="action" value="request">Submit for administrator review</button>
            <?php endif; ?>
        </form>
        <?php if (!$isProgrammeAdmin): ?>
        <script>
        (() => {
            const button = document.getElementById('profile-prefill');
            const form = button.form;
            const source = document.getElementById('profile-source');
            const feedback = document.getElementById('profile-prefill-feedback');
            button.addEventListener('click', async () => {
                const cv = form.elements.cv.files[0];
                const cvText = cv && /\.txt$/i.test(cv.name) && cv.size <= 2 * 1024 * 1024
                    ? (await cv.text()).slice(0, 16000) : '';
                const text = source.value || cvText;
                const labels = {
                    qualifications: /^(?:qualifications?|education)\s*[:–-]\s*(.+)$/im,
                    specialty: /^(?:specialty|speciality|specialization)\s*[:–-]\s*(.+)$/im,
                    designation: /^(?:designation|job title|position)\s*[:–-]\s*(.+)$/im,
                    registration_number: /^BMDC(?: registration)?(?: number| no\.?)?\s*[:–-]\s*(.+)$/im,
                    work_email: /[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i,
                    work_phone: /^(?:phone|mobile|telephone)\s*[:–-]\s*([+0-9 ()-]+)$/im
                };
                let filled = 0;
                for (const [name, pattern] of Object.entries(labels)) {
                    const match = text.match(pattern);
                    const field = form.elements[name];
                    const value = match && (match[1] || match[0]).trim();
                    if (!field.value && value && value.length <= field.maxLength) {
                        field.value = value;
                        filled++;
                    }
                }
                feedback.textContent = filled
                    ? 'Fields filled: ' + filled + '. Review the values before submitting.'
                    : 'No blank fields could be filled. Paste labeled CV text or upload a TXT CV.';
            });
        })();
        </script>
        <?php endif; ?>
<?php elseif ($directory): ?>
    <div class="table-scroll" tabindex="0" role="region" aria-label="Doctor directory">
        <table>
            <thead><tr>
                <th scope="col">Doctor</th><th scope="col">Specialty</th><th scope="col">BMDC registration</th>
                <th scope="col">GP assignment</th><th scope="col">Profile</th>
            </tr></thead>
            <tbody>
                <?php foreach ($directory as $account): ?>
                    <tr>
                        <th scope="row"><?= programEscape($account['professional_name'] ?? $account['name']) ?></th>
                        <td><?= programEscape($account['specialty'] ?? '—') ?></td>
                        <td><?= $account['verified_at'] !== null ? 'Verified' : 'Pending verification' ?></td>
                        <td><?= $account['serving'] ? 'Active' : 'Inactive' ?></td>
                        <td><a href="?id=<?= (int) $account['id'] ?>"><?= $account['has_request'] ? 'Review pending update' : ($account['has_profile'] ? 'Edit profile' : 'Create profile') ?></a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php elseif ($error === ''): ?>
    <p>No doctors are listed. Assign a doctor in <a href="program_staff.php">Staff access</a> to get started.</p>
<?php endif; ?>
</main>
</body>
</html>

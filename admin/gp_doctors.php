<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/program_workflow.php';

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
$directory = [];
$error = '';
$values = [];
$verified = false;
$query = "SELECT u.id, u.name, u.email,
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
        if (!$isProgrammeAdmin || !$id ||
            !hash_equals($_SESSION['gp_doctor_token'], (string) filter_input(INPUT_POST, 'token'))) {
            http_response_code(403);
            exit('Administrator access and a valid form session are required.');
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
    } elseif ($isProgrammeAdmin) {
        $directory = $pdo->query($query . ' ORDER BY serving DESC, COALESCE(p.professional_name, u.name), u.id')
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        foreach ($fields as $key => $spec) {
            $values[$key] = trim((string) filter_input(INPUT_POST, $key));
        }
        $data = workflowFields($fields);
        if (!workflowDate($data['joined_on']) ||
            ($data['service_mode'] !== null && !in_array($data['service_mode'], $modes, true)) ||
            ($data['work_email'] !== null && !filter_var($data['work_email'], FILTER_VALIDATE_EMAIL))) {
            throw new InvalidArgumentException('Check the joining date, service mode and work email.');
        }

        $registration = $data['registration_number'];
        $identityChanged = $doctor['has_profile'] &&
            ($registration !== $doctor['registration_number'] ||
                $data['professional_name'] !== $doctor['professional_name']);
        $verify = filter_input(INPUT_POST, 'verified') === 'yes';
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
            <li>Send your confirmed registration number to the TMTH programme administrator so they can update your profile.</li>
        <?php endif; ?>
    </ol>
</details>
<?php if ($doctor): ?>
    <?php if ($isProgrammeAdmin): ?><p><a href="gp_doctors.php">Back to doctor directory</a></p><?php endif; ?>
    <h2><?= programEscape($doctor['professional_name'] ?? $doctor['name']) ?></h2>
    <p><?= $doctor['serving'] ? 'Active GP assignment' : 'Inactive GP assignment' ?> ·
       <?= $verified ? 'Registration verified' : 'Registration pending verification' ?></p>
    <?php if ($isProgrammeAdmin): ?>
        <form method="post" class="workflow-form">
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
            <label class="gp-create-id">
                <input type="checkbox" name="verified" value="yes" <?= $verified ? 'checked' : '' ?>>
                I have verified this name and registration number against BMDC records.
            </label>
            <button type="submit">Save doctor profile</button>
        </form>
    <?php else: ?>
        <dl>
            <?php foreach ($fields as $key => [$label]): ?>
                <dt><?= programEscape($label) ?></dt>
                <dd><?= programEscape($values[$key] ?? '—') ?></dd>
            <?php endforeach; ?>
        </dl>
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
                        <td><a href="?id=<?= (int) $account['id'] ?>"><?= $account['has_profile'] ? 'Edit profile' : 'Create profile' ?></a></td>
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

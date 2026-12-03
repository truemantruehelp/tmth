<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/program_workflow.php';
require_once __DIR__ . '/../includes/gp_clinical_safety.php';
require_once __DIR__ . '/../includes/gp_referral_directory.php';

$access = requireProgramAccess($pdo);
if ($access !== 'gp') {
    http_response_code(403);
    exit('Doctor access is required.');
}
$isProgrammeAdmin = false;
$pageTitle = 'Government hospital referrals';
$doctorId = (int) $_SESSION['user_id'];
$visitId = filter_input(INPUT_GET, 'visit', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$referralId = filter_input(INPUT_GET, 'referral', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$older = filter_input(INPUT_GET, 'before', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
$specialties = gpReferralSpecialties();
$facilities = gpReferralFacilities();
$priorities = ['routine' => 'Routine', 'time_sensitive' => 'Time-sensitive', 'immediate' => 'Immediate'];
$statuses = ['pending' => 'Pending follow-up', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
$fields = [
    'reason' => ['GP assessment and reason for referral', 4000, true, 'textarea'],
    'patient_instructions' => ['Next steps for the patient (Bangla or English)', 4000, true, 'textarea'],
    'follow_up_on' => ['Follow-up due date', 10, true, 'date'],
];
$_SESSION['gp_referral_token'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['gp_referral_token'];
$nonce = bin2hex(random_bytes(16));
$district = trim((string) filter_input(INPUT_GET, 'district'));
$specialty = (string) filter_input(INPUT_GET, 'specialty');
$priority = (string) filter_input(INPUT_GET, 'priority');
$visit = null;
$referral = null;
$values = [];
$error = '';

try {
    if ($visitId) {
        $lookup = $pdo->prepare('SELECT id, request_id, patient_name, doctor_name, assessment, follow_up
            FROM tmth_gp_encounters WHERE id = ? AND doctor_id = ?');
        $lookup->execute([$visitId, $doctorId]);
        $visit = $lookup->fetch(PDO::FETCH_ASSOC);
        if (!$visit) {
            http_response_code(404);
            exit('Consultation not found.');
        }
        $values = ['follow_up_on' => $visit['follow_up']];
        gpAudit($pdo, $doctorId, 'referral_consultation_view', (int) $visit['request_id'], $visitId);
    }

    if ($referralId) {
        $lookup = $pdo->prepare('SELECT r.*, e.request_id, e.patient_name, e.doctor_name
            FROM tmth_gp_government_referrals r JOIN tmth_gp_encounters e ON e.id = r.encounter_id
            WHERE r.id = ? AND e.doctor_id = ?');
        $lookup->execute([$referralId, $doctorId]);
        $referral = $lookup->fetch(PDO::FETCH_ASSOC);
        if (!$referral) {
            http_response_code(404);
            exit('Referral not found.');
        }
        gpAudit($pdo, $doctorId, 'referral_view', (int) $referral['request_id'], (int) $referral['encounter_id']);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($token, (string) filter_input(INPUT_POST, 'token'))) {
            http_response_code(403);
            exit('Refresh the page and try again.');
        }
        if ($referral) {
            $status = (string) filter_input(INPUT_POST, 'status');
            if (!in_array($status, ['completed', 'cancelled'], true)) {
                http_response_code(422);
                exit('Choose a valid referral status.');
            }
            $pdo->beginTransaction();
            $update = $pdo->prepare("UPDATE tmth_gp_government_referrals SET status = ?, closed_at = CURRENT_TIMESTAMP
                WHERE id = ? AND status = 'pending'");
            $update->execute([$status, $referralId]);
            if ($update->rowCount() === 1) {
                gpAudit($pdo, $doctorId, 'referral_' . $status, (int) $referral['request_id'], (int) $referral['encounter_id']);
            }
            $pdo->commit();
            header('Location: gp_referrals.php?referral=' . $referralId, true, 303);
            exit;
        }
        if (!$visit) {
            http_response_code(404);
            exit('Consultation not found.');
        }
        try {
            $nonce = (string) filter_input(INPUT_POST, 'nonce');
            if (!preg_match('/\A[a-f0-9]{32}\z/', $nonce)) {
                http_response_code(403);
                exit('Refresh the page and try again.');
            }
            foreach ($fields as $name => $field) {
                $values[$name] = (string) filter_input(INPUT_POST, $name);
            }
            $input = workflowFields($fields, $values);
            if (!workflowDate($input['follow_up_on']) || $input['follow_up_on'] < $today) {
                throw new InvalidArgumentException('Choose today or a future date for follow-up.');
            }
            if (!isset($specialties[$specialty], $priorities[$priority]) || !preg_match('/\A[^\x00-\x1f]{1,80}\z/u', $district)) {
                throw new InvalidArgumentException('Choose the specialty, priority and patient district.');
            }
            $facilityId = filter_input(INPUT_POST, 'facility_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
            if ($facilityId) {
                $matches = $priority === 'immediate' ? [] : gpReferralMatches($facilities, $specialty, $district);
                if (!isset($matches[$facilityId])) {
                    throw new InvalidArgumentException('Choose a listed facility for this search or enter one you verified.');
                }
                [$facilityName, $facilityDistrict] = $matches[$facilityId];
            } else {
                if (filter_input(INPUT_POST, 'facility_id') !== 'manual') {
                    throw new InvalidArgumentException('Select a facility.');
                }
                $manual = workflowFields([
                    'facility_name' => ['Government hospital name', 180, true, 'text'],
                    'facility_district' => ['Government hospital district', 80, true, 'text'],
                ]);
                $facilityName = $manual['facility_name'];
                $facilityDistrict = $manual['facility_district'];
            }
            if (filter_input(INPUT_POST, 'confirmed') !== 'yes') {
                throw new InvalidArgumentException('Confirm that you checked the receiving service and discussed the referral.');
            }

            $key = hash_hmac('sha256', $visitId . ':' . $nonce, $token);
            $pdo->beginTransaction();
            $insert = $pdo->prepare('INSERT INTO tmth_gp_government_referrals
                (encounter_id, submission_key, specialty, patient_district, facility_profile_id, facility_name,
                 facility_district, priority, reason, patient_instructions, follow_up_on)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
            $insert->execute([$visitId, $key, $specialty, $district, $facilityId, $facilityName,
                $facilityDistrict, $priority, $input['reason'], $input['patient_instructions'], $input['follow_up_on']]);
            $createdId = (int) $pdo->lastInsertId();
            if ($insert->rowCount() === 1) {
                gpAudit($pdo, $doctorId, 'referral_created', (int) $visit['request_id'], $visitId);
            }
            $pdo->commit();
            header('Location: gp_referrals.php?referral=' . $createdId, true, 303);
            exit;
        } catch (InvalidArgumentException $exception) {
            http_response_code(422);
            $error = $exception->getMessage();
        }
    }

    if (!$referral) {
        $list = $pdo->prepare('SELECT r.id, r.facility_name, r.status, r.follow_up_on, e.patient_name
            FROM tmth_gp_government_referrals r JOIN tmth_gp_encounters e ON e.id = r.encounter_id
            WHERE e.doctor_id = ? AND r.id < ?' . ($visit ? ' AND e.id = ?' : '') . ' ORDER BY r.id DESC LIMIT 51');
        $parameters = [$doctorId, $older ?: PHP_INT_MAX];
        if ($visit) {
            $parameters[] = $visitId;
        }
        $list->execute($parameters);
        $items = $list->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('TMTH GP referral workflow unavailable');
    http_response_code(503);
    exit('Referral services are temporarily unavailable.');
}

$filters = http_build_query(['visit' => $visitId, 'district' => $district, 'specialty' => $specialty, 'priority' => $priority]);
$ready = $visit && isset($specialties[$specialty], $priorities[$priority]) && preg_match('/\A[^\x00-\x1f]{1,80}\z/u', $district);
include __DIR__ . '/../includes/program_staff_header.php';
?>
<style media="print">.masthead, .skip-link { display: none; }</style>
<h1><?= $referral ? 'Government hospital referral' : 'Government hospital referrals' ?></h1>
<?php if ($referral): ?>
    <dl>
        <?php foreach ([
            'Patient / রোগী' => $referral['patient_name'], 'Referring GP' => $referral['doctor_name'],
            'Government hospital / সরকারি হাসপাতাল' => $referral['facility_name'],
            'Hospital district / জেলা' => $referral['facility_district'],
            'Specialty' => $specialties[$referral['specialty']],
            'Priority' => $priorities[$referral['priority']], 'Referral reason' => $referral['reason'],
            'Next steps / করণীয়' => $referral['patient_instructions'],
            'Follow-up / ফলোআপ' => $referral['follow_up_on'], 'Status' => $statuses[$referral['status']],
        ] as $label => $value): ?>
            <dt><?= programEscape($label) ?></dt><dd><?= nl2br(programEscape($value)) ?></dd>
        <?php endforeach; ?>
    </dl>
    <p>Referral #<?= (int) $referral['id'] ?> · <?= programEscape($referral['created_at']) ?></p>
    <p>This slip records the GP’s referral. Hospital appointment and acceptance are arranged separately.</p>
    <section class="screen-only">
        <?php if ($referral['status'] === 'pending'): ?>
            <form method="post">
                <input type="hidden" name="token" value="<?= programEscape($token) ?>">
                <button name="status" value="completed">Mark follow-up completed</button>
                <button name="status" value="cancelled">Cancel referral</button>
            </form>
        <?php endif; ?>
        <p>Use your browser’s Print command to print or save the referral slip.</p>
        <p><a href="gp_referrals.php">All my referrals</a> · <a href="program_case.php?id=<?= (int) $referral['request_id'] ?>">Consultation history</a></p>
    </section>
<?php else: ?>
    <?php if ($visit): ?>
        <p>Patient: <?= programEscape($visit['patient_name']) ?></p>
        <details>
            <summary>View saved GP assessment</summary>
            <p><?= nl2br(programEscape($visit['assessment'])) ?></p>
        </details>
        <p>Choose the specialty and urgency based on your assessment. Confirm that the receiving service is available for this patient.</p>
        <form method="get" class="filters">
            <input type="hidden" name="visit" value="<?= (int) $visitId ?>">
            <label>Patient district <input name="district" list="referral-districts" value="<?= programEscape($district) ?>" maxlength="80" required></label>
            <datalist id="referral-districts">
                <?php foreach (array_unique(array_column($facilities, 1)) as $location): ?>
                    <option value="<?= programEscape($location) ?>">
                <?php endforeach; ?>
            </datalist>
            <?php foreach (['specialty' => ['Specialty', $specialties, $specialty], 'priority' => ['GP-selected priority', $priorities, $priority]] as $key => [$label, $options, $current]): ?>
                <label><?= $label ?><select name="<?= $key ?>" required>
                    <option value="">Choose</option>
                    <?php foreach ($options as $value => $name): ?>
                        <option value="<?= $value ?>" <?= $current === $value ? 'selected' : '' ?>><?= programEscape($name) ?></option>
                    <?php endforeach; ?>
                </select></label>
            <?php endforeach; ?>
            <button type="submit">Find government facilities</button>
        </form>
        <?php if ($ready): ?>
            <?php $matches = $priority === 'immediate' ? [] : gpReferralMatches($facilities, $specialty, $district); ?>
            <?php if ($priority === 'immediate'): ?>
                <p class="notice">Immediate referral: arrange transfer through your emergency workflow. Use this form to document the confirmed destination and transfer plan.</p>
            <?php elseif (!$matches): ?>
                <p>No match in the starter directory. Check the DGHS registry and enter the facility you verify.</p>
            <?php endif; ?>
            <p><a href="<?= GP_DGHS_REGISTRY ?>" target="_blank" rel="noopener noreferrer">Search the official DGHS facility registry</a></p>
            <?php if ($error): ?><p class="notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
            <form method="post" action="?<?= programEscape($filters) ?>" class="workflow-form">
                <input type="hidden" name="token" value="<?= programEscape($token) ?>">
                <input type="hidden" name="nonce" value="<?= programEscape($nonce) ?>">
                <label>Receiving government facility
                    <select name="facility_id" required>
                        <option value="">Choose a facility</option>
                        <?php foreach ($matches as $id => [$name, $location, $service]): ?>
                            <option value="<?= $id ?>"><?= programEscape($name . ' · ' . $location . ' · ' . ($service === 'general' ? 'general facility, confirm department' : 'specialty match')) ?></option>
                        <?php endforeach; ?>
                        <option value="manual">Enter a government facility I verified</option>
                    </select>
                </label>
                <?php if ($matches): ?>
                    <ul>
                        <?php foreach ($matches as $id => [$name]): ?>
                            <li><a href="<?= GP_DGHS_REGISTRY ?>/facilities/<?= $id ?>/profile?tab=at-a-glance" target="_blank" rel="noopener noreferrer"><?= programEscape($name) ?> · DGHS profile</a></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <fieldset>
                    <legend>For a facility you verified outside the shortlist</legend>
                    <label>Government hospital name <input name="facility_name" maxlength="180"></label>
                    <label>Hospital district <input name="facility_district" maxlength="80"></label>
                </fieldset>
                <?php workflowFieldInputs($fields, $values); ?>
                <label class="gp-create-id">
                    <input type="checkbox" name="confirmed" value="yes" required>
                    I confirmed the receiving service and discussed the referral and next steps with the patient.
                </label>
                <button type="submit">Save referral and open printable slip</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
    <h2><?= $visit ? 'Referrals from this consultation' : 'My referral follow-ups' ?></h2>
    <?php if (!$items): ?><p>No referrals on this page.</p><?php endif; ?>
    <?php if ($items): ?>
        <div class="table-scroll">
            <table>
                <thead><tr><th>Patient</th><th>Facility</th><th>Follow-up due</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach (array_slice($items, 0, 50) as $item): ?>
                        <tr>
                            <td><a href="?referral=<?= (int) $item['id'] ?>"><?= programEscape($item['patient_name']) ?></a></td>
                            <td><?= programEscape($item['facility_name']) ?></td>
                            <td><?= programEscape($item['follow_up_on']) ?></td>
                            <td><?= $item['status'] === 'pending' && $item['follow_up_on'] < $today ? 'Overdue' : $statuses[$item['status']] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (count($items) > 50): ?>
            <p><a href="?<?= programEscape(http_build_query(['visit' => $visitId ?: null, 'before' => $items[49]['id']])) ?>">Older referrals</a></p>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>

<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/program_access.php';
require_once __DIR__ . '/../includes/program_workflow.php';
require_once __DIR__ . '/../includes/gp_clinical_safety.php';
require_once __DIR__ . '/../includes/gp_referral_directory.php';
require_once __DIR__ . '/../includes/gp_followup.php';
require_once __DIR__ . '/../includes/program_notifications.php';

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
    'patient_logistics' => ['What to bring, cost enquiry contact or backup hospital', 2000, false, 'textarea'],
];
$diagnosticFields = [
    'diagnostic_tests' => ['Exact test or tests requested by the GP', 1000, false, 'textarea'],
    'diagnostic_centre' => ['Diagnostic centre and branch', 180, false, 'text'],
    'diagnostic_district' => ['Diagnostic centre district', 80, false, 'text'],
    'diagnostic_quote_bdt' => ['Confirmed total for these tests (BDT)', 11, false, 'text'],
    'diagnostic_checked_on' => ['Date confirmed', 10, false, 'date'],
    'diagnostic_contact' => ['Centre phone for fees and opening times', 180, false, 'text'],
    'diagnostic_email' => ['Public branch email', 254, false, 'email'],
    'diagnostic_specialist' => ['Specialist name as listed by the centre', 150, false, 'text'],
    'diagnostic_profile' => ['Official specialist profile or staff roster URL', 512, false, 'url'],
    'diagnostic_verification' => ['Government facility record or private licence reference and quote source', 255, false, 'text'],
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
$letterError = '';
$letterCode = null;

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
        $lookup = $pdo->prepare('SELECT r.*, e.request_id, e.patient_name,
                issuer.professional_name, issuer.registration_number, issuer.qualifications,
                issuer.designation, issuer.specialty AS issuer_specialty, issuer.issued_at
            FROM tmth_gp_government_referrals r JOIN tmth_gp_encounters e ON e.id = r.encounter_id
            LEFT JOIN tmth_gp_referral_letter_issuers issuer ON issuer.referral_id = r.id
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
        $action = filter_input(INPUT_POST, 'action');
        if ($referral && $action === 'issue_letter') {
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT status FROM tmth_gp_government_referrals WHERE id = ? FOR UPDATE');
            $lock->execute([$referralId]);
            if ($lock->fetchColumn() !== 'cancelled'
                && gpSaveReferralIssuer($pdo, $referralId, $doctorId, (int) $referral['request_id'], (int) $referral['encounter_id'])) {
                $pdo->commit();
                header('Location: gp_referrals.php?referral=' . $referralId, true, 303);
                exit;
            }
            $pdo->rollBack();
            http_response_code(422);
            $letterError = 'A verified doctor profile is required to issue this letter. Cancelled referrals cannot be issued.';
        } elseif ($referral && $action === 'share_letter') {
            $email = trim((string) filter_input(INPUT_POST, 'email'));
            if ($referral['status'] === 'cancelled' || !$referral['issued_at']) {
                http_response_code(409);
                exit('Issue the letter with your verified profile before sending it.');
            }
            if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)
                || filter_input(INPUT_POST, 'consent') !== 'yes') {
                http_response_code(422);
                $letterError = 'Check the patient email address and confirm consent.';
            } else {
                $pdo->beginTransaction();
                $lock = $pdo->prepare('SELECT status FROM tmth_gp_government_referrals WHERE id = ? FOR UPDATE');
                $lock->execute([$referralId]);
                if ($lock->fetchColumn() === 'cancelled') {
                    $pdo->rollBack();
                    http_response_code(409);
                    exit('The referral has been cancelled.');
                }

                $shareToken = bin2hex(random_bytes(32));
                $code = strtoupper(bin2hex(random_bytes(6)));
                $share = $pdo->prepare('INSERT INTO tmth_gp_referral_letter_shares (referral_id, token_hash, code_hash)
                    VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE token_hash = VALUES(token_hash),
                    code_hash = VALUES(code_hash), sent_at = CURRENT_TIMESTAMP, attempts = 0, used_at = NULL');
                $share->execute([$referralId, hash('sha256', $shareToken), hash('sha256', $code)]);
                $link = 'https://tmth.online/gp-referral-letter.php?token=' . $shareToken;
                $sent = sendTmthEmail(tmthMailConfig(), $email, 'Your TMTH hospital referral letter',
                    "Open your private referral letter within 48 hours. Enter the access code your GP gave you separately.\n\n" . $link);
                if ($sent) {
                    gpAudit($pdo, $doctorId, 'referral_letter_sent', (int) $referral['request_id'], (int) $referral['encounter_id']);
                    $pdo->commit();
                    $_SESSION['gp_referral_letter_code'] = ['referral' => $referralId, 'code' => $code];
                    $_SESSION['gp_referral_token'] = bin2hex(random_bytes(32));
                    header('Location: gp_referrals.php?referral=' . $referralId . '#letter-delivery', true, 303);
                    exit;
                }
                $pdo->rollBack();
                $letterError = 'The mail server did not confirm sending. Check before trying again.';
            }
        } elseif ($referral) {
            $status = (string) filter_input(INPUT_POST, 'status');
            if ($status !== 'cancelled') {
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
        if (!$referral) {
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
                foreach ($fields + $diagnosticFields as $name => $field) {
                    $values[$name] = (string) filter_input(INPUT_POST, $name);
                }
                $input = workflowFields($fields, $values);
                $diagnostic = workflowFields($diagnosticFields, $values);
                if (array_filter($diagnostic, static fn (?string $value): bool => $value !== null)) {
                    if (!$diagnostic['diagnostic_tests'] || !$diagnostic['diagnostic_centre'] || !$diagnostic['diagnostic_district']
                        || !$diagnostic['diagnostic_checked_on'] || !$diagnostic['diagnostic_verification']
                        || !workflowDate($diagnostic['diagnostic_checked_on']) || $diagnostic['diagnostic_checked_on'] > $today) {
                        throw new InvalidArgumentException('For a diagnostic referral, record the GP-ordered tests, exact branch, district, verification reference and date.');
                    }
                    if ($diagnostic['diagnostic_email'] !== null && !filter_var($diagnostic['diagnostic_email'], FILTER_VALIDATE_EMAIL)) {
                        throw new InvalidArgumentException('Enter a valid public branch email address.');
                    }
                    $profileUrl = $diagnostic['diagnostic_profile'];
                    if ($profileUrl !== null && (!filter_var($profileUrl, FILTER_VALIDATE_URL)
                        || strtolower((string) parse_url($profileUrl, PHP_URL_SCHEME)) !== 'https'
                        || parse_url($profileUrl, PHP_URL_USER) !== null)) {
                        throw new InvalidArgumentException('Use an HTTPS address for the official profile or staff roster.');
                    }
                    $quote = $diagnostic['diagnostic_quote_bdt'];
                    if ($quote !== null && !preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/', $quote)) {
                        throw new InvalidArgumentException('Enter the confirmed amount in taka using digits and up to two decimal places.');
                    }
                }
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
                     facility_district, priority, reason, patient_instructions, follow_up_on, patient_logistics,
                     diagnostic_tests, diagnostic_centre, diagnostic_district, diagnostic_quote_bdt,
                     diagnostic_checked_on, diagnostic_contact, diagnostic_email, diagnostic_specialist, diagnostic_profile,
                     diagnostic_verification)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
                $insert->execute([$visitId, $key, $specialty, $district, $facilityId, $facilityName,
                    $facilityDistrict, $priority, $input['reason'], $input['patient_instructions'], $input['follow_up_on'], $input['patient_logistics'], ...array_values($diagnostic)]);
                $createdId = (int) $pdo->lastInsertId();
                if ($insert->rowCount() === 1) {
                    gpAudit($pdo, $doctorId, 'referral_created', (int) $visit['request_id'], $visitId);
                    gpCreateFollowup($pdo, $visitId, $createdId, $doctorId, $input['follow_up_on'], $diagnostic['diagnostic_tests']);
                    gpSaveReferralIssuer($pdo, $createdId, $doctorId, (int) $visit['request_id'], $visitId);
                }
                $pdo->commit();
                header('Location: gp_referrals.php?referral=' . $createdId, true, 303);
                exit;
            } catch (InvalidArgumentException $exception) {
                http_response_code(422);
                $error = $exception->getMessage();
            }
        }
    }

    $delivery = $_SESSION['gp_referral_letter_code'] ?? null;
    if ($referral && ($delivery['referral'] ?? null) === $referralId) {
        if ($referral['status'] !== 'cancelled') {
            $letterCode = $delivery['code'];
        }
        unset($_SESSION['gp_referral_letter_code']);
    }

    if (!$referral) {
        $list = $pdo->prepare('SELECT r.id, r.facility_name, r.status, COALESCE(f.due_on, r.follow_up_on) AS current_due_on, e.patient_name
            FROM tmth_gp_government_referrals r JOIN tmth_gp_encounters e ON e.id = r.encounter_id
            LEFT JOIN tmth_gp_followups f ON f.referral_id = r.id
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
<?php if (!$referral): ?><h1>Government hospital referrals</h1><?php endif; ?>
<?php if ($referral): ?>
    <?php if ($referral['issued_at']): ?>
        <?php require __DIR__ . '/../includes/gp_referral_letter.php'; ?>
    <?php else: ?>
        <h1>Referral to <?= programEscape($referral['facility_name']) ?></h1>
        <p><?= programEscape($referral['patient_name']) ?> · <?= programEscape($statuses[$referral['status']]) ?></p>
        <?php if ($letterError): ?><p class="notice error" role="alert"><?= programEscape($letterError) ?></p><?php endif; ?>
        <?php if ($referral['status'] !== 'cancelled'): ?>
            <p>Verify your <a href="gp_doctors.php">doctor profile</a> before issuing the printable letter.</p>
            <form method="post" class="screen-only">
                <input type="hidden" name="token" value="<?= programEscape($token) ?>">
                <button type="submit" name="action" value="issue_letter">Issue letter with my verified profile</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
    <?php if (!empty($referral['diagnostic_verification'])): ?>
        <div class="screen-only">
            <?php if ($referral['diagnostic_specialist']): ?>
                <p>Listed specialist: <?= programEscape($referral['diagnostic_specialist']) ?></p>
            <?php endif; ?>
            <?php if ($referral['diagnostic_profile']): ?>
                <p><a href="<?= programEscape($referral['diagnostic_profile']) ?>" target="_blank" rel="noopener noreferrer">Official specialist profile or staff roster</a></p>
            <?php endif; ?>
            <p>Verification reference: <?= programEscape($referral['diagnostic_verification']) ?></p>
        </div>
    <?php endif; ?>
    <section class="screen-only">
        <?php if ($referral['status'] === 'pending'): ?>
            <form method="post">
                <input type="hidden" name="token" value="<?= programEscape($token) ?>">
                <button name="status" value="cancelled">Cancel referral</button>
            </form>
        <?php endif; ?>
        <?php if ($referral['issued_at']): ?>
        <section id="letter-delivery">
            <h2>Give the patient this referral letter</h2>
            <p>Use your browser’s Print command to print the letter or save it as a PDF.</p>
            <?php if ($referral['status'] !== 'cancelled'): ?>
                <?php if ($letterError): ?><p class="notice error" role="alert"><?= programEscape($letterError) ?></p><?php endif; ?>
                <?php if ($letterCode): ?>
                    <p class="notice" role="status">The mail server accepted the link. Give the patient this access code separately, in person or by phone: <strong><?= programEscape($letterCode) ?></strong></p>
                <?php endif; ?>
                <form method="post" action="?referral=<?= (int) $referralId ?>#letter-delivery" class="workflow-form">
                    <input type="hidden" name="token" value="<?= programEscape($token) ?>">
                    <input type="hidden" name="action" value="share_letter">
                    <label>Patient email address <input name="email" type="email" maxlength="254" required></label>
                    <label class="gp-create-id">
                        <input name="consent" type="checkbox" value="yes" required>
                        I confirmed the address with the patient and obtained consent to share this letter.
                    </label>
                    <button type="submit">Email secure letter link</button>
                    <p>Each link works once and expires after 48 hours. Sending a new link replaces the old one.</p>
                </form>
            <?php endif; ?>
        </section>
        <?php endif; ?>
        <p><a href="gp_followups.php?referral=<?= (int) $referralId ?>">Open referral follow-up</a></p>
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

            <?php if ($error): ?><p class="notice error" role="alert"><?= programEscape($error) ?></p><?php endif; ?>
            <form method="post" action="?<?= programEscape($filters) ?>" class="workflow-form">
                <input type="hidden" name="token" value="<?= programEscape($token) ?>">
                <input type="hidden" name="nonce" value="<?= programEscape($nonce) ?>">
                <label>Select the hospital in TMTH
                    <select name="facility_id" required>
                        <option value="">Choose a facility</option>
                        <?php foreach ($matches as $id => [$name, $location, $service]): ?>
                            <option value="<?= $id ?>"><?= programEscape($name . ' · ' . $location . ' · ' . ($service === 'general' ? 'general facility, confirm department' : 'specialty match')) ?></option>
                        <?php endforeach; ?>
                        <option value="manual">Enter a government facility I verified</option>
                    </select>
                </label>
                <details>
                    <summary>Check official DGHS sources (opens in a new tab)</summary>
                    <ul>
                        <?php foreach ($matches as $id => [$name]): ?>
                            <li><a href="<?= GP_DGHS_REGISTRY ?>/facilities/<?= $id ?>/profile?tab=at-a-glance" target="_blank" rel="noopener noreferrer"><?= programEscape($name) ?> · DGHS profile</a></li>
                        <?php endforeach; ?>
                        <li><a href="<?= GP_DGHS_REGISTRY ?>" target="_blank" rel="noopener noreferrer">Search the official DGHS facility registry</a></li>
                    </ul>
                </details>
                <fieldset>
                    <legend>For a facility you verified outside the shortlist</legend>
                    <label>Government hospital name <input name="facility_name" maxlength="180"></label>
                    <label>Hospital district <input name="facility_district" maxlength="80"></label>
                </fieldset>
                <?php workflowFieldInputs($fields, $values); ?>
                <fieldset>
                    <legend>Diagnostic tests and cost (optional)</legend>
                    <p>Record only the tests you ordered. Check the exact centre and branch before giving the patient a price.</p>
                    <ul>
                        <li><a href="https://hospital.narayanganj.gov.bd/pages/static-pages/6995a67a35ce18e1c0791591" target="_blank" rel="noopener noreferrer">Narayanganj 300 Bed Hospital citizen charter</a></li>
                        <li><a href="<?= GP_DGHS_REGISTRY ?>/facilities/31/profile?tab=at-a-glance" target="_blank" rel="noopener noreferrer">Dhaka Medical College Hospital registry profile</a></li>
                        <li><a href="<?= GP_DGHS_REGISTRY ?>" target="_blank" rel="noopener noreferrer">Search other facilities in the official DGHS registry</a></li>
                    </ul>
                    <?php workflowFieldInputs($diagnosticFields, $values); ?>
                </fieldset>
                <label class="gp-create-id">
                    <input type="checkbox" name="confirmed" value="yes" required>
                    I confirmed the receiving service and discussed the referral and next steps with the patient.
                </label>
                <button type="submit">Save referral and open TMTH letter</button>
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
                            <td><?= programEscape($item['current_due_on']) ?></td>
                            <td><?= $item['status'] === 'pending' && $item['current_due_on'] < $today ? 'Overdue' : $statuses[$item['status']] ?></td>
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

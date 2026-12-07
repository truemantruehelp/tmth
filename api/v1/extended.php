<?php
/**
 * Role-protected APIs for TMTH staff and administrator workflows.
 * The mobile client cannot use a staff route unless its bearer account has the matching assignment.
 */
function tmthApiExtended(PDO $pdo, string $method, array $segments, array $body): void
{
    $user = null;
    $current = static function () use ($pdo, &$user): array {
        $user ??= tmthApiCurrentUser($pdo);
        return $user;
    };
    $admin = static function () use ($current): array {
        $account = $current();
        tmthApiRequireAdmin($account);
        return $account;
    };

    if ($segments === ['staff', 'capabilities'] && $method === 'GET') {
        $account = $current();
        $caps = [
            'admin' => ($account['role'] ?? '') === 'admin',
            'gp' => tmthApiHasProgram($pdo, $account, 'gp'),
            'training' => tmthApiHasProgram($pdo, $account, 'training'),
            'accounting' => ($account['role'] ?? '') === 'admin',
            'applicant_stories' => ($account['role'] ?? '') === 'admin',
        ];
        if (($account['role'] ?? '') !== 'admin') {
            $q = $pdo->prepare('SELECT 1 FROM tmth_accountants WHERE user_id = ?');
            $q->execute([(int) $account['id']]);
            $caps['accounting'] = (bool) $q->fetchColumn();
            $q = $pdo->prepare('SELECT 1 FROM tmth_applicant_story_staff WHERE user_id = ?');
            $q->execute([(int) $account['id']]);
            $caps['applicant_stories'] = (bool) $q->fetchColumn();
        }
        tmthApiOk(['user' => $account, 'capabilities' => $caps]);
    }

    if ($segments === ['me', 'profile'] && $method === 'PATCH') {
        $account = $current();
        $name = tmthApiString($body, 'name', 100, true);
        $phone = tmthApiString($body, 'phone', 20);
        $address = tmthApiString($body, 'address', 1000);
        if ($phone !== null && !preg_match('/\A01[3-9][0-9]{8}\z/', $phone)) {
            tmthApiError(422, 'validation_error', 'Enter a valid Bangladesh mobile number.', ['field' => 'phone']);
        }
        try {
            $save = $pdo->prepare('UPDATE users SET name = ?, phone = ?, address = ? WHERE id = ? AND status = ?');
            $save->execute([$name, $phone, $address, (int) $account['id'], 'active']);
        } catch (PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                tmthApiError(409, 'phone_in_use', 'That mobile number is already used by another account.');
            }
            throw $exception;
        }
        $account['name'] = $name;
        $account['phone'] = $phone;
        tmthApiOk($account);
    }

    if ($segments === ['impact'] && $method === 'GET') {
        require_once __DIR__ . '/../../includes/accounting.php';
        tmthApiOk(accountingImpact($pdo));
    }

    if ($segments === ['public-comments'] && $method === 'GET') {
        $limit = min(50, max(1, (int) ($_GET['limit'] ?? 20)));
        $q = $pdo->prepare("SELECT display_name, comment_text, published_at FROM tmth_public_comments
            WHERE status = 'published' ORDER BY published_at DESC, id DESC LIMIT ?");
        $q->bindValue(1, $limit, PDO::PARAM_INT);
        $q->execute();
        tmthApiOk(['items' => $q->fetchAll()]);
    }

    if ($segments === ['public-comments'] && $method === 'POST') {
        $name = tmthApiString($body, 'display_name', 80, true);
        $phone = tmthApiString($body, 'mobile', 16, true);
        $comment = tmthApiString($body, 'comment_text', 2000, true);
        if (!preg_match('/\A01[3-9][0-9]{8}\z/', $phone)) {
            tmthApiError(422, 'validation_error', 'Enter a valid Bangladesh mobile number.', ['field' => 'mobile']);
        }
        $q = $pdo->prepare("INSERT INTO tmth_public_comments
            (submission_key, display_name, mobile, comment_text, status) VALUES (?, ?, ?, ?, 'pending')");
        $q->execute([hash('sha256', random_bytes(32)), $name, $phone, $comment]);
        tmthApiOk(['status' => 'pending'], 201);
    }

    if ($segments === ['research-submissions'] && $method === 'POST') {
        $title = tmthApiString($body, 'title', 200, true);
        $author = tmthApiString($body, 'author_name', 125, true);
        $email = tmthApiString($body, 'author_email', 254, true);
        $affiliation = tmthApiString($body, 'affiliation', 160);
        $abstract = tmthApiString($body, 'abstract', 12000, true);
        $url = tmthApiString($body, 'manuscript_url', 500, true);
        $parts = parse_url($url);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            tmthApiError(422, 'validation_error', 'Enter a valid author email address.', ['field' => 'author_email']);
        }
        if (!filter_var($url, FILTER_VALIDATE_URL) || strtolower($parts['scheme'] ?? '') !== 'https' ||
            empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            tmthApiError(422, 'validation_error', 'Manuscript URL must be a public HTTPS link.', ['field' => 'manuscript_url']);
        }
        $q = $pdo->prepare('INSERT INTO tmth_research_submissions
            (submission_key, title, author_name, author_email, affiliation, abstract, manuscript_url)
            VALUES (?, ?, ?, ?, ?, ?, ?)');
        $q->execute([hash('sha256', random_bytes(32)), $title, $author, $email, $affiliation, $abstract, $url]);
        tmthApiOk(['status' => 'pending'], 201);
    }

    if ($segments === ['research-publications'] && $method === 'GET') {
        $limit = min(50, max(1, (int) ($_GET['limit'] ?? 20)));
        $q = $pdo->prepare("SELECT id, title, author_name, affiliation, abstract, manuscript_url, published_at
            FROM tmth_research_submissions WHERE status = 'published'
            ORDER BY published_at DESC, id DESC LIMIT ?");
        $q->bindValue(1, $limit, PDO::PARAM_INT);
        $q->execute();
        tmthApiOk(['items' => $q->fetchAll()]);
    }

    if (($segments[0] ?? '') === 'training-certificates' && isset($segments[1]) && count($segments) === 2 && $method === 'GET') {
        $q = $pdo->prepare('SELECT certificate_id, recipient_name, course_title, batch, completed_on, issued_at
            FROM tmth_training_certificates WHERE certificate_id = ? LIMIT 1');
        $q->execute([strtoupper($segments[1])]);
        $cert = $q->fetch();
        if (!$cert) tmthApiError(404, 'not_found', 'Training certificate not found.');
        tmthApiOk($cert);
    }

    if (($segments[0] ?? '') === 'doctor-service-certificates' && isset($segments[1]) && count($segments) === 2 && $method === 'GET') {
        $registration = strtoupper(trim($segments[1]));
        $q = $pdo->prepare('SELECT certificate_id, doctor_name, registration_number, service_role,
            served_from, served_until, issued_at FROM tmth_gp_service_certificates
            WHERE registration_number = ? ORDER BY served_from DESC, id DESC');
        $q->execute([$registration]);
        tmthApiOk(['items' => $q->fetchAll()]);
    }

    if ($segments === ['program-requests'] && $method === 'GET') {
        $account = $current();
        $allowed = [];
        foreach (['gp', 'training'] as $program) {
            if (tmthApiHasProgram($pdo, $account, $program)) $allowed[] = $program;
        }
        if (!$allowed) tmthApiError(403, 'forbidden', 'Your account is not assigned to programme requests.');
        $filter = (string) ($_GET['program'] ?? '');
        if ($filter !== '' && !in_array($filter, $allowed, true)) tmthApiError(403, 'forbidden', 'You cannot view that programme.');
        $status = (string) ($_GET['status'] ?? '');
        if ($status !== '' && !in_array($status, ['new', 'contacted', 'closed'], true)) {
            tmthApiError(422, 'validation_error', 'Invalid status filter.');
        }
        $programs = $filter !== '' ? [$filter] : $allowed;
        $where = ['program IN (' . implode(',', array_fill(0, count($programs), '?')) . ')'];
        $params = $programs;
        if ($status !== '') {
            $where[] = 'status = ?';
            $params[] = $status;
        }
        $before = max(0, (int) ($_GET['before'] ?? 0));
        if ($before) {
            $where[] = 'id < ?';
            $params[] = $before;
        }
        $limit = min(50, max(1, (int) ($_GET['limit'] ?? 20)));
        $q = $pdo->prepare('SELECT id, program, applicant_name, phone, status, created_at
            FROM tmth_program_requests WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT ?');
        foreach ($params as $i => $value) $q->bindValue($i + 1, $value);
        $q->bindValue(count($params) + 1, $limit, PDO::PARAM_INT);
        $q->execute();
        tmthApiOk(['items' => $q->fetchAll(), 'pagination' => ['limit' => $limit]]);
    }

    if (($segments[0] ?? '') === 'program-requests' && isset($segments[1]) && count($segments) === 2 && $method === 'PATCH') {
        $account = $current();
        $id = tmthApiInteger($segments[1], 'id', 1, PHP_INT_MAX);
        $status = tmthApiString($body, 'status', 16, true);
        if (!in_array($status, ['new', 'contacted', 'closed'], true)) tmthApiError(422, 'validation_error', 'Invalid status.');
        $q = $pdo->prepare('SELECT program FROM tmth_program_requests WHERE id = ?');
        $q->execute([$id]);
        $program = $q->fetchColumn();
        if (!$program) tmthApiError(404, 'not_found', 'Request not found.');
        tmthApiRequireProgram($pdo, $account, (string) $program);
        $pdo->prepare('UPDATE tmth_program_requests SET status = ? WHERE id = ?')->execute([$status, $id]);
        tmthApiOk(['request_id' => $id, 'status' => $status]);
    }

    if (($segments[0] ?? '') === 'gp' && ($segments[1] ?? '') === 'patients' && isset($segments[2]) && count($segments) === 3 && $method === 'GET') {
        $account = $current();
        tmthApiRequireProgram($pdo, $account, 'gp');
        require_once __DIR__ . '/../../includes/gp_patients.php';
        require_once __DIR__ . '/../../includes/gp_clinical_safety.php';
        $patientNumber = (string) $segments[2];
        if (!gpPatientNumber($patientNumber)) tmthApiError(404, 'not_found', 'Patient not found.');
        $q = $pdo->prepare('SELECT p.* FROM tmth_gp_patients p
            WHERE p.patient_number = ? AND EXISTS (
                SELECT 1 FROM tmth_gp_patient_requests link
                JOIN tmth_gp_encounters encounter ON encounter.request_id = link.request_id
                WHERE link.patient_id = p.id AND encounter.doctor_id = ?
            )');
        $q->execute([$patientNumber, (int) $account['id']]);
        $patient = $q->fetch();
        if (!$patient) tmthApiError(404, 'not_found', 'Patient not found.');
        $q = $pdo->prepare('SELECT e.id, e.request_id, e.doctor_name, e.patient_name, e.birth_date,
            e.history, e.assessment, e.recommendations, e.prescription, e.follow_up, e.created_at,
            safety.allergies, safety.current_medicines
            FROM tmth_gp_patient_requests link JOIN tmth_gp_encounters e ON e.request_id = link.request_id
            LEFT JOIN tmth_gp_encounter_safety safety ON safety.encounter_id = e.id
            WHERE link.patient_id = ? AND e.doctor_id = ? ORDER BY e.id DESC LIMIT 100');
        $q->execute([(int) $patient['id'], (int) $account['id']]);
        gpAudit($pdo, (int) $account['id'], 'patient_profile_view', null, null, (int) $patient['id']);
        tmthApiOk(['patient' => $patient, 'encounters' => $q->fetchAll()]);
    }

    if (($segments[0] ?? '') === 'program-requests' && isset($segments[1]) && count($segments) === 2 && $method === 'GET') {
        $account = $current();
        $id = tmthApiInteger($segments[1], 'id', 1, PHP_INT_MAX);
        $q = $pdo->prepare('SELECT id, program, applicant_name, phone, status, created_at
            FROM tmth_program_requests WHERE id = ?');
        $q->execute([$id]);
        $request = $q->fetch();
        if (!$request) tmthApiError(404, 'not_found', 'Request not found.');
        tmthApiRequireProgram($pdo, $account, (string) $request['program']);
        if ($request['program'] === 'training') {
            $extra = $pdo->prepare('SELECT email, locality, education, experience, availability, motivation
                FROM tmth_training_applications WHERE request_id = ?');
            $extra->execute([$id]);
            $request['training'] = $extra->fetch() ?: null;
            $reviews = $pdo->prepare('SELECT reviewer_id, decision, batch, notes, created_at
                FROM tmth_training_reviews WHERE request_id = ? ORDER BY id DESC');
            $reviews->execute([$id]);
            $request['reviews'] = $reviews->fetchAll();
        }
        tmthApiOk($request);
    }

    if ($segments === ['training', 'reviews'] && $method === 'POST') {
        $account = $current();
        tmthApiRequireProgram($pdo, $account, 'training');
        $requestId = tmthApiInteger($body['request_id'] ?? null, 'request_id', 1, PHP_INT_MAX);
        $decision = tmthApiString($body, 'decision', 20, true);
        $batch = tmthApiString($body, 'batch', 120);
        $notes = tmthApiString($body, 'notes', 4000);
        if (!in_array($decision, ['under_review', 'waitlisted', 'accepted', 'declined', 'completed'], true) ||
            (in_array($decision, ['accepted', 'completed'], true) && !$batch)) {
            tmthApiError(422, 'validation_error', 'Choose a valid decision and provide a batch when accepting or completing.');
        }
        $q = $pdo->prepare("SELECT id FROM tmth_program_requests WHERE id = ? AND program = 'training'");
        $q->execute([$requestId]);
        if (!$q->fetchColumn()) tmthApiError(404, 'not_found', 'Training application not found.');
        $key = tmthApiHeader('Idempotency-Key');
        if (!preg_match('/\A[A-Za-z0-9._:-]{16,128}\z/', $key)) {
            tmthApiError(400, 'idempotency_key_required', 'Provide an Idempotency-Key header of 16 to 128 safe characters.');
        }
        $submissionKey = hash('sha256', $key);
        $save = $pdo->prepare('INSERT INTO tmth_training_reviews
            (request_id, reviewer_id, decision, batch, notes, submission_key)
            VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
        $save->execute([$requestId, (int) $account['id'], $decision, $batch, $notes, $submissionKey]);
        tmthApiOk(['review_id' => (int) $pdo->lastInsertId(), 'request_id' => $requestId, 'decision' => $decision], 201);
    }

    if ($segments === ['gp', 'encounters'] && $method === 'POST') {
        $account = $current();
        tmthApiRequireProgram($pdo, $account, 'gp');
        $requestId = tmthApiInteger($body['request_id'] ?? null, 'request_id', 1, PHP_INT_MAX);
        if (!filter_var($body['identity_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN) ||
            !filter_var($body['consent_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            tmthApiError(422, 'consent_required', 'Confirm patient identity and consent before saving a consultation.');
        }
        $fields = [
            'patient_name' => tmthApiString($body, 'patient_name', 100, true),
            'birth_date' => tmthApiString($body, 'birth_date', 10),
            'history' => tmthApiString($body, 'history', 4000),
            'assessment' => tmthApiString($body, 'assessment', 4000, true),
            'recommendations' => tmthApiString($body, 'recommendations', 4000, true),
            'prescription' => tmthApiString($body, 'prescription', 4000),
            'follow_up' => tmthApiString($body, 'follow_up', 10),
        ];
        foreach (['birth_date', 'follow_up'] as $dateField) {
            $date = $fields[$dateField];
            if ($date !== null && (!preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $date) ||
                !DateTimeImmutable::createFromFormat('!Y-m-d', $date) ||
                DateTimeImmutable::createFromFormat('!Y-m-d', $date)->format('Y-m-d') !== $date)) {
                tmthApiError(422, 'validation_error', 'Use a valid YYYY-MM-DD date.', ['field' => $dateField]);
            }
        }
        $allergies = tmthApiString($body, 'allergies', 2000, true);
        $medicines = tmthApiString($body, 'current_medicines', 2000, true);
        $prescriptionReviewed = filter_var($body['prescription_reviewed'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($fields['prescription'] !== null && !$prescriptionReviewed) {
            tmthApiError(422, 'prescription_review_required', 'Confirm that the prescription was reviewed before saving.');
        }
        $key = tmthApiHeader('Idempotency-Key');
        if (!preg_match('/\A[A-Za-z0-9._:-]{16,128}\z/', $key)) {
            tmthApiError(400, 'idempotency_key_required', 'Provide an Idempotency-Key header of 16 to 128 safe characters.');
        }
        $submissionKey = hash('sha256', $key);
        require_once __DIR__ . '/../../includes/gp_patients.php';
        require_once __DIR__ . '/../../includes/gp_clinical_safety.php';
        $pdo->beginTransaction();
        try {
            $q = $pdo->prepare("SELECT applicant_name, phone FROM tmth_program_requests
                WHERE id = ? AND program = 'gp' FOR UPDATE");
            $q->execute([$requestId]);
            $request = $q->fetch();
            if (!$request) throw new DomainException('not_found');
            $prior = $pdo->prepare('SELECT id FROM tmth_gp_encounters WHERE submission_key = ?');
            $prior->execute([$submissionKey]);
            $existingId = $prior->fetchColumn();
            if ($existingId) {
                $pdo->commit();
                tmthApiOk(['encounter_id' => (int) $existingId, 'request_id' => $requestId, 'duplicate' => true]);
            }
            $profile = $pdo->prepare('SELECT professional_name, registration_number FROM tmth_gp_doctor_profiles
                WHERE user_id = ? AND verified_at IS NOT NULL LIMIT 1');
            $profile->execute([(int) $account['id']]);
            $doctorProfile = $profile->fetch() ?: null;
            if ($fields['prescription'] !== null && (!$doctorProfile || !$doctorProfile['registration_number'])) {
                throw new InvalidArgumentException('A verified doctor profile is required to issue a prescription.');
            }
            $patientData = ['patient_name' => $fields['patient_name'], 'birth_date' => $fields['birth_date']];
            $patientNumber = trim((string) ($body['patient_number'] ?? ''));
            $registerPatient = filter_var($body['register_patient'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $_SESSION['user_id'] = (int) $account['id'];
            gpLinkPatient($pdo, $requestId, $patientData, $patientNumber, $registerPatient,
                (string) $request['phone'], gpPatientForRequest($pdo, $requestId) !== null);
            $patient = gpPatientForRequest($pdo, $requestId);
            $doctorName = $doctorProfile['professional_name'] ?? $account['name'];
            $insert = $pdo->prepare('INSERT INTO tmth_gp_encounters
                (request_id, doctor_id, doctor_name, registration_number, patient_name, birth_date, history,
                 assessment, recommendations, prescription, follow_up, submission_key)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $insert->execute([$requestId, (int) $account['id'], $doctorName,
                $fields['prescription'] !== null ? $doctorProfile['registration_number'] : null,
                $fields['patient_name'], $fields['birth_date'], $fields['history'], $fields['assessment'],
                $fields['recommendations'], $fields['prescription'], $fields['follow_up'], $submissionKey]);
            $encounterId = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT INTO tmth_gp_encounter_safety
                (encounter_id, allergies, current_medicines, prescription_reviewed) VALUES (?, ?, ?, ?)')
                ->execute([$encounterId, $allergies, $medicines, (int) ($fields['prescription'] !== null)]);
            gpAudit($pdo, (int) $account['id'], 'consultation_saved', $requestId, $encounterId,
                isset($patient['id']) ? (int) $patient['id'] : null);
            $pdo->commit();
        } catch (DomainException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($exception->getMessage() === 'not_found') tmthApiError(404, 'not_found', 'GP request not found.');
            throw $exception;
        } catch (InvalidArgumentException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            tmthApiError(422, 'validation_error', $exception->getMessage());
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
        tmthApiOk(['encounter_id' => $encounterId, 'request_id' => $requestId, 'duplicate' => false], 201);
    }

    if ($segments === ['admin', 'dashboard'] && $method === 'GET') {
        $admin();
        tmthApiOk([
            'users' => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
            'campaigns' => (int) $pdo->query('SELECT COUNT(*) FROM campaigns')->fetchColumn(),
            'active_campaigns' => (int) $pdo->query("SELECT COUNT(*) FROM campaigns WHERE status = 'active'")->fetchColumn(),
            'applications_pending' => (int) $pdo->query("SELECT COUNT(*) FROM applications WHERE status = 'pending'")->fetchColumn(),
            'donations_pending' => (int) $pdo->query("SELECT COUNT(*) FROM donations WHERE status = 'pending'")->fetchColumn(),
        ]);
    }

    if ($segments === ['admin', 'applications'] && $method === 'GET') {
        $admin();
        $limit = min(100, max(1, (int) ($_GET['limit'] ?? 50)));
        $before = max(0, (int) ($_GET['before'] ?? 0));
        $q = $pdo->prepare('SELECT id, name, age, address, mobile, fund_purpose, story, urgent, status, notes, application_date, updated_at
            FROM applications' . ($before ? ' WHERE id < ?' : '') . ' ORDER BY id DESC LIMIT ?');
        $i = 1;
        if ($before) $q->bindValue($i++, $before, PDO::PARAM_INT);
        $q->bindValue($i, $limit, PDO::PARAM_INT);
        $q->execute();
        tmthApiOk(['items' => $q->fetchAll()]);
    }

    if (($segments[0] ?? '') === 'admin' && ($segments[1] ?? '') === 'applications' && isset($segments[2]) && count($segments) === 3 && $method === 'PATCH') {
        $admin();
        $id = tmthApiInteger($segments[2], 'id', 1, PHP_INT_MAX);
        $status = tmthApiString($body, 'status', 16, true);
        $notes = tmthApiString($body, 'notes', 5000) ?? '';
        if (!in_array($status, ['pending', 'approved', 'rejected'], true)) tmthApiError(422, 'validation_error', 'Invalid application status.');
        $q = $pdo->prepare('UPDATE applications SET status = ?, notes = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?');
        $q->execute([$status, $notes, $id]);
        if (!$q->rowCount()) {
            $check = $pdo->prepare('SELECT 1 FROM applications WHERE id = ?');
            $check->execute([$id]);
            if (!$check->fetchColumn()) tmthApiError(404, 'not_found', 'Application not found.');
        }
        tmthApiOk(['application_id' => $id, 'status' => $status]);
    }

    if ($segments === ['admin', 'donations'] && $method === 'GET') {
        $admin();
        $limit = min(100, max(1, (int) ($_GET['limit'] ?? 50)));
        $before = max(0, (int) ($_GET['before'] ?? 0));
        $q = $pdo->prepare('SELECT d.id, d.campaign_id, d.donor_id, d.donor_name, d.donor_email, d.donor_phone,
            d.amount, d.payment_method, d.transaction_id, d.status, d.is_anonymous, d.message, d.created_at,
            c.title AS campaign_title FROM donations d LEFT JOIN campaigns c ON c.id = d.campaign_id'
            . ($before ? ' WHERE d.id < ?' : '') . ' ORDER BY d.id DESC LIMIT ?');
        $i = 1;
        if ($before) $q->bindValue($i++, $before, PDO::PARAM_INT);
        $q->bindValue($i, $limit, PDO::PARAM_INT);
        $q->execute();
        tmthApiOk(['items' => $q->fetchAll()]);
    }

    if (($segments[0] ?? '') === 'admin' && ($segments[1] ?? '') === 'donations' && isset($segments[2]) && count($segments) === 3 && $method === 'PATCH') {
        $admin();
        $id = tmthApiInteger($segments[2], 'id', 1, PHP_INT_MAX);
        $status = tmthApiString($body, 'status', 16, true);
        if (!in_array($status, ['pending', 'completed', 'failed', 'refunded'], true)) tmthApiError(422, 'validation_error', 'Invalid donation status.');
        require_once __DIR__ . '/../../includes/accounting.php';
        $pdo->beginTransaction();
        try {
            requireUnreconciledDonation($pdo, $id);
            $q = $pdo->prepare('SELECT campaign_id, amount, status FROM donations WHERE id = ? FOR UPDATE');
            $q->execute([$id]);
            $donation = $q->fetch();
            if (!$donation) throw new InvalidArgumentException('Donation not found.');
            $delta = ($donation['status'] !== 'completed' && $status === 'completed') ? 1
                : (($donation['status'] === 'completed' && $status !== 'completed') ? -1 : 0);
            $pdo->prepare('UPDATE donations SET status = ? WHERE id = ?')->execute([$status, $id]);
            if ($delta && $donation['campaign_id']) {
                $movement = $delta > 0 ? $donation['amount'] : '-' . $donation['amount'];
                $pdo->prepare('UPDATE campaigns SET raised_amount = raised_amount + ? WHERE id = ?')
                    ->execute([$movement, $donation['campaign_id']]);
            }
            $pdo->commit();
        } catch (DomainException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            tmthApiError(409, 'reconciled_donation', 'Manage this donation through the accounting ledger.');
        } catch (InvalidArgumentException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            tmthApiError(404, 'not_found', 'Donation not found.');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
        tmthApiOk(['donation_id' => $id, 'status' => $status]);
    }

    if ($segments === ['admin', 'campaigns'] && $method === 'GET') {
        $admin();
        $q = $pdo->query('SELECT id, title, description, short_description, goal_amount, raised_amount,
            category_id, image, start_date, end_date, status, featured, created_at, updated_at FROM campaigns ORDER BY id DESC');
        tmthApiOk(['items' => $q->fetchAll()]);
    }

    if ($segments === ['admin', 'campaigns'] && $method === 'POST') {
        $account = $admin();
        $title = tmthApiString($body, 'title', 255, true);
        $description = tmthApiString($body, 'description', 20000, true);
        $short = tmthApiString($body, 'short_description', 500);
        $goal = $body['goal_amount'] ?? null;
        if (!is_numeric($goal) || (float) $goal < 0 || (float) $goal > 1000000000) tmthApiError(422, 'validation_error', 'Invalid campaign goal amount.');
        $category = isset($body['category_id']) && $body['category_id'] !== '' ? tmthApiInteger($body['category_id'], 'category_id', 1, PHP_INT_MAX) : null;
        $status = tmthApiString($body, 'status', 16) ?? 'active';
        if (!in_array($status, ['active', 'inactive', 'completed'], true)) tmthApiError(422, 'validation_error', 'Invalid campaign status.');
        $q = $pdo->prepare('INSERT INTO campaigns (title, description, short_description, goal_amount, category_id, status, featured, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $q->execute([$title, $description, $short, number_format((float) $goal, 2, '.', ''), $category, $status,
            filter_var($body['featured'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0, (int) $account['id']]);
        tmthApiOk(['campaign_id' => (int) $pdo->lastInsertId()], 201);
    }

    if (($segments[0] ?? '') === 'admin' && ($segments[1] ?? '') === 'campaigns' && isset($segments[2]) && count($segments) === 3 && $method === 'PATCH') {
        $admin();
        $id = tmthApiInteger($segments[2], 'id', 1, PHP_INT_MAX);
        $changes = [];
        foreach (['title' => 255, 'description' => 20000, 'short_description' => 500] as $key => $max) {
            if (array_key_exists($key, $body)) $changes[$key] = tmthApiString($body, $key, $max);
        }
        if (isset($body['status'])) {
            $status = tmthApiString($body, 'status', 16, true);
            if (!in_array($status, ['active', 'inactive', 'completed'], true)) tmthApiError(422, 'validation_error', 'Invalid status.');
            $changes['status'] = $status;
        }
        if (array_key_exists('featured', $body)) $changes['featured'] = filter_var($body['featured'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        if (array_key_exists('goal_amount', $body)) {
            if (!is_numeric($body['goal_amount']) || (float) $body['goal_amount'] < 0) tmthApiError(422, 'validation_error', 'Invalid goal amount.');
            $changes['goal_amount'] = number_format((float) $body['goal_amount'], 2, '.', '');
        }
        if (!$changes) tmthApiError(422, 'validation_error', 'No supported campaign fields were supplied.');
        $sets = implode(', ', array_map(static fn(string $field): string => $field . ' = ?', array_keys($changes)));
        $q = $pdo->prepare('UPDATE campaigns SET ' . $sets . ', updated_at = UTC_TIMESTAMP() WHERE id = ?');
        $q->execute([...array_values($changes), $id]);
        tmthApiOk(['campaign_id' => $id, 'updated' => true]);
    }

    if ($segments === ['admin', 'users'] && $method === 'GET') {
        $admin();
        $limit = min(100, max(1, (int) ($_GET['limit'] ?? 50)));
        $q = $pdo->prepare('SELECT id, name, email, phone, role, status, is_guest, created_at FROM users ORDER BY id DESC LIMIT ?');
        $q->bindValue(1, $limit, PDO::PARAM_INT);
        $q->execute();
        tmthApiOk(['items' => $q->fetchAll()]);
    }

    if ($segments === ['admin', 'program-staff'] && $method === 'GET') {
        $admin();
        $q = $pdo->query("SELECT u.id, u.name, u.email, u.status, s.program FROM tmth_program_staff s
            JOIN users u ON u.id = s.user_id
            UNION ALL
            SELECT u.id, u.name, u.email, u.status, 'applicant_stories' AS program
            FROM tmth_applicant_story_staff s JOIN users u ON u.id = s.user_id ORDER BY name");
        tmthApiOk(['items' => $q->fetchAll()]);
    }

    if ($segments === ['admin', 'program-staff'] && $method === 'POST') {
        $account = $admin();
        $userId = tmthApiInteger($body['user_id'] ?? null, 'user_id', 1, PHP_INT_MAX);
        $program = tmthApiString($body, 'program', 32, true);
        $password = tmthApiString($body, 'current_password', 128, true);
        $q = $pdo->prepare('SELECT password FROM users WHERE id = ?');
        $q->execute([(int) $account['id']]);
        if (!password_verify($password, (string) $q->fetchColumn())) tmthApiError(403, 'reauthentication_required', 'Confirm the administrator password before changing access.');
        $target = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'user' AND status = 'active' AND COALESCE(is_guest, 0) = 0");
        $target->execute([$userId]);
        if (!$target->fetchColumn()) tmthApiError(404, 'not_found', 'Active account not found.');
        if ($program === 'applicant_stories') {
            $q = $pdo->prepare('INSERT INTO tmth_applicant_story_staff (user_id, granted_by) VALUES (?, ?) ON DUPLICATE KEY UPDATE granted_by = VALUES(granted_by)');
            $q->execute([$userId, (int) $account['id']]);
        } elseif (in_array($program, ['gp', 'training'], true)) {
            $q = $pdo->prepare('INSERT INTO tmth_program_staff (user_id, program) VALUES (?, ?) ON DUPLICATE KEY UPDATE program = VALUES(program)');
            $q->execute([$userId, $program]);
        } else {
            tmthApiError(422, 'validation_error', 'Role must be gp, training or applicant_stories.');
        }
        tmthApiOk(['user_id' => $userId, 'program' => $program], 201);
    }

    if ($segments === ['admin', 'board-members'] && $method === 'GET') {
        $admin();
        $q = $pdo->query('SELECT id, full_name, position, appointed_on, ended_on, notes FROM tmth_board_members ORDER BY ended_on IS NULL DESC, position, full_name');
        tmthApiOk(['items' => $q->fetchAll()]);
    }

    if ($segments === ['admin', 'board-members'] && $method === 'POST') {
        $account = $admin();
        $name = tmthApiString($body, 'full_name', 150, true);
        $position = tmthApiString($body, 'position', 100, true);
        $appointed = tmthApiString($body, 'appointed_on', 10);
        $ended = tmthApiString($body, 'ended_on', 10);
        $notes = tmthApiString($body, 'notes', 2000);
        foreach ([$appointed, $ended] as $date) {
            if ($date !== null && !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $date)) tmthApiError(422, 'validation_error', 'Use YYYY-MM-DD for board dates.');
        }
        $q = $pdo->prepare('INSERT INTO tmth_board_members (full_name, position, appointed_on, ended_on, notes, created_by) VALUES (?, ?, ?, ?, ?, ?)');
        $q->execute([$name, $position, $appointed, $ended, $notes, (int) $account['id']]);
        tmthApiOk(['id' => (int) $pdo->lastInsertId()], 201);
    }

    if ($segments === ['admin', 'funding-opportunities'] && $method === 'GET') {
        $admin();
        $q = $pdo->query('SELECT * FROM tmth_funding_opportunities ORDER BY deadline IS NULL, deadline, id DESC');
        tmthApiOk(['items' => $q->fetchAll()]);
    }

    if ($segments === ['admin', 'public-comments'] && $method === 'GET') {
        $admin();
        $status = (string) ($_GET['status'] ?? 'pending');
        if (!in_array($status, ['pending', 'published', 'hidden'], true)) tmthApiError(422, 'validation_error', 'Invalid comment status.');
        $q = $pdo->prepare('SELECT id, display_name, mobile, comment_text, status, created_at FROM tmth_public_comments WHERE status = ? ORDER BY id DESC LIMIT 100');
        $q->execute([$status]);
        tmthApiOk(['items' => $q->fetchAll()]);
    }

    if (($segments[0] ?? '') === 'admin' && ($segments[1] ?? '') === 'public-comments' && isset($segments[2]) && count($segments) === 3 && $method === 'PATCH') {
        $account = $admin();
        $id = tmthApiInteger($segments[2], 'id', 1, PHP_INT_MAX);
        $status = tmthApiString($body, 'status', 16, true);
        if (!in_array($status, ['published', 'hidden', 'pending'], true)) tmthApiError(422, 'validation_error', 'Invalid comment status.');
        $q = $pdo->prepare('UPDATE tmth_public_comments SET status = ?, published_at = IF(? = "published", COALESCE(published_at, UTC_TIMESTAMP()), NULL), reviewed_by = ? WHERE id = ?');
        $q->execute([$status, $status, (int) $account['id'], $id]);
        tmthApiOk(['id' => $id, 'status' => $status]);
    }

    if ($segments === ['admin', 'research-submissions'] && $method === 'GET') {
        $admin();
        $status = (string) ($_GET['status'] ?? 'pending');
        if (!in_array($status, ['pending', 'published', 'declined'], true)) tmthApiError(422, 'validation_error', 'Invalid research status.');
        $q = $pdo->prepare('SELECT id, title, author_name, author_email, affiliation, abstract, manuscript_url, status, submitted_at FROM tmth_research_submissions WHERE status = ? ORDER BY id DESC LIMIT 100');
        $q->execute([$status]);
        tmthApiOk(['items' => $q->fetchAll()]);
    }

    if (($segments[0] ?? '') === 'admin' && ($segments[1] ?? '') === 'research-submissions' && isset($segments[2]) && count($segments) === 3 && $method === 'PATCH') {
        $account = $admin();
        $id = tmthApiInteger($segments[2], 'id', 1, PHP_INT_MAX);
        $status = tmthApiString($body, 'status', 16, true);
        if (!in_array($status, ['published', 'declined'], true)) tmthApiError(422, 'validation_error', 'Choose published or declined.');
        $q = $pdo->prepare('UPDATE tmth_research_submissions SET status = ?, reviewed_by = ?, published_at = IF(? = "published", UTC_TIMESTAMP(), NULL) WHERE id = ?');
        $q->execute([$status, (int) $account['id'], $status, $id]);
        tmthApiOk(['id' => $id, 'status' => $status]);
    }

    if ($segments === ['accounting', 'entries'] && $method === 'GET') {
        $account = $current();
        tmthApiRequireAccountant($pdo, $account);
        $limit = min(100, max(1, (int) ($_GET['limit'] ?? 50)));
        $q = $pdo->prepare('SELECT id, entry_date, kind, category, amount, payment_method, reference, notes,
            campaign_id, campaign_title, donor_id, donation_id, posted_at, reversal_at, reversal_reason, created_by
            FROM tmth_ledger ORDER BY id DESC LIMIT ?');
        $q->bindValue(1, $limit, PDO::PARAM_INT);
        $q->execute();
        tmthApiOk(['items' => $q->fetchAll()]);
    }

    if ($segments === ['accounting', 'entries'] && $method === 'POST') {
        $account = $current();
        tmthApiRequireAccountant($pdo, $account);
        require_once __DIR__ . '/../../includes/accounting.php';
        $providedKey = tmthApiHeader('Idempotency-Key');
        $submissionKey = preg_match('/\A[A-Za-z0-9._:-]{16,128}\z/', $providedKey)
            ? hash('sha256', $providedKey) : bin2hex(random_bytes(32));
        try {
            $pdo->beginTransaction();
            accountingSaveDraft($pdo, $body, (int) $account['id'], $submissionKey);
            $pdo->commit();
        } catch (InvalidArgumentException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            tmthApiError(422, 'validation_error', $exception->getMessage());
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
        tmthApiOk(['status' => 'draft_saved'], 201);
    }

    if (($segments[0] ?? '') === 'accounting' && ($segments[1] ?? '') === 'entries' && isset($segments[2]) && count($segments) === 3 && $method === 'PATCH') {
        $account = $current();
        tmthApiRequireAccountant($pdo, $account);
        require_once __DIR__ . '/../../includes/accounting.php';
        $id = tmthApiInteger($segments[2], 'id', 1, PHP_INT_MAX);
        $action = tmthApiString($body, 'action', 16, true);
        $reason = tmthApiString($body, 'reason', 500) ?? '';
        if (!in_array($action, ['post', 'reverse', 'discard'], true)) tmthApiError(422, 'validation_error', 'Invalid ledger action.');
        try {
            $pdo->beginTransaction();
            accountingUpdate($pdo, $action, $id, (int) $account['id'], $reason);
            $pdo->commit();
        } catch (InvalidArgumentException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            tmthApiError(422, 'invalid_action', $exception->getMessage());
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
        tmthApiOk(['id' => $id, 'action' => $action]);
    }

    if ($segments === ['doctor', 'notices'] && $method === 'GET') {
        $account = $current();
        tmthApiRequireProgram($pdo, $account, 'gp');
        $q = $pdo->prepare('SELECT id, admin_id, message, created_at FROM tmth_gp_doctor_notices WHERE user_id = ?
            UNION ALL SELECT id, admin_id, message, created_at FROM tmth_gp_doctor_broadcasts ORDER BY created_at DESC LIMIT 100');
        $q->execute([(int) $account['id']]);
        tmthApiOk(['items' => $q->fetchAll()]);
    }

    if ($segments === ['doctor', 'messages'] && $method === 'GET') {
        $account = $current();
        tmthApiRequireProgram($pdo, $account, 'gp');
        $q = $pdo->prepare('SELECT id, message, created_at, read_at FROM tmth_gp_doctor_admin_messages WHERE user_id = ? ORDER BY id DESC LIMIT 100');
        $q->execute([(int) $account['id']]);
        tmthApiOk(['items' => $q->fetchAll()]);
    }

    if ($segments === ['doctor', 'messages'] && $method === 'POST') {
        $account = $current();
        tmthApiRequireProgram($pdo, $account, 'gp');
        $message = tmthApiString($body, 'message', 1000, true);
        $q = $pdo->prepare('INSERT INTO tmth_gp_doctor_admin_messages (user_id, submission_key, message) VALUES (?, ?, ?)');
        $q->execute([(int) $account['id'], bin2hex(random_bytes(16)), $message]);
        tmthApiOk(['message_id' => (int) $pdo->lastInsertId(), 'status' => 'sent'], 201);
    }

    if ($segments === ['admin', 'doctor-messages'] && $method === 'GET') {
        $admin();
        $q = $pdo->query('SELECT m.id, m.user_id, u.name, u.email, m.message, m.created_at, m.read_at
            FROM tmth_gp_doctor_admin_messages m JOIN users u ON u.id = m.user_id ORDER BY m.id DESC LIMIT 200');
        tmthApiOk(['items' => $q->fetchAll()]);
    }

    if ($segments === ['admin', 'site-settings'] && $method === 'GET') {
        $admin();
        $q = $pdo->query("SELECT setting_key, setting_value FROM tmth_site_settings WHERE setting_key NOT LIKE '%api_key%'");
        tmthApiOk($q->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    if ($segments === ['admin', 'site-settings'] && $method === 'PATCH') {
        $admin();
        $allowedPages = ['index.php','campaigns.php','campaign.php','donate.php','application.php','programs.php',
            'new_applicants.php','gallery.php','international_research.php','research_publications.php',
            'free-ai-models.php','services_guide.php','gp-world-guide.php'];
        $values = [];
        foreach (['site_name' => 100, 'site_description' => 500] as $key => $max) {
            if (array_key_exists($key, $body)) $values[$key] = tmthApiString($body, $key, $max);
        }
        $pages = $body['pages'] ?? [];
        if (!is_array($pages)) tmthApiError(422, 'validation_error', 'Pages must be a JSON object.');
        foreach ($pages as $script => $fields) {
            if (!in_array($script, $allowedPages, true) || !is_array($fields)) tmthApiError(422, 'validation_error', 'Invalid page metadata key.');
            foreach (['title' => 150, 'description' => 500] as $field => $max) {
                if (array_key_exists($field, $fields)) {
                    $value = $fields[$field];
                    if (!is_string($value) || (function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value)) > $max) {
                        tmthApiError(422, 'validation_error', 'Page metadata value is too long.');
                    }
                    $values['page:' . $script . ':' . $field] = trim($value);
                }
            }
        }
        if (!$values) tmthApiError(422, 'validation_error', 'No metadata fields supplied.');
        $save = $pdo->prepare('INSERT INTO tmth_site_settings (setting_key, setting_value) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        foreach ($values as $key => $value) $save->execute([$key, $value]);
        tmthApiOk(['updated' => array_keys($values)]);
    }

    if ($segments === ['applicant-stories'] && $method === 'POST') {
        $account = $current();
        tmthApiRequireApplicantStaff($pdo, $account);
        $displayName = tmthApiString($body, 'display_name', 100) ?? 'TMTH applicant';
        $summary = tmthApiString($body, 'summary', 5000, true);
        $applicationId = isset($body['application_id']) && $body['application_id'] !== ''
            ? tmthApiInteger($body['application_id'], 'application_id', 1, PHP_INT_MAX) : null;
        if ($applicationId !== null) {
            $check = $pdo->prepare('SELECT id FROM applications WHERE id = ?');
            $check->execute([$applicationId]);
            if (!$check->fetchColumn()) tmthApiError(404, 'not_found', 'Assistance application not found.');
        }
        $q = $pdo->prepare("INSERT INTO tmth_applicant_stories
            (application_id, created_by, display_name, summary) VALUES (?, ?, ?, ?)");
        $q->execute([$applicationId, (int) $account['id'], $displayName, $summary]);
        $id = (int) $pdo->lastInsertId();
        require_once __DIR__ . '/../../includes/new_applicant_stories.php';
        tmthApplicantAudit($pdo, $id, (int) $account['id'], 'api_created');
        tmthApiOk(['story_id' => $id, 'status' => 'draft'], 201);
    }

    if (($segments[0] ?? '') === 'applicant-stories' && isset($segments[1]) && count($segments) === 2 && $method === 'PATCH') {
        $account = $current();
        tmthApiRequireApplicantStaff($pdo, $account);
        $id = tmthApiInteger($segments[1], 'id', 1, PHP_INT_MAX);
        $q = $pdo->prepare('SELECT * FROM tmth_applicant_stories WHERE id = ?');
        $q->execute([$id]);
        $story = $q->fetch();
        if (!$story || (($account['role'] ?? '') !== 'admin' && (int) $story['created_by'] !== (int) $account['id'])) {
            tmthApiError(404, 'not_found', 'Applicant story not found.');
        }
        if (!in_array($story['status'], ['draft', 'rejected'], true)) {
            tmthApiError(409, 'story_locked', 'Only draft or rejected stories can be edited. Ask an administrator to return this story to draft.');
        }
        $changes = [];
        foreach (['display_name' => 100, 'summary' => 5000] as $field => $limit) {
            if (array_key_exists($field, $body)) {
                $changes[$field] = tmthApiString($body, $field, $limit, true);
            }
        }
        if (array_key_exists('application_id', $body)) {
            $applicationId = $body['application_id'] === null || $body['application_id'] === ''
                ? null : tmthApiInteger($body['application_id'], 'application_id', 1, PHP_INT_MAX);
            if ($applicationId !== null) {
                $check = $pdo->prepare('SELECT id FROM applications WHERE id = ?');
                $check->execute([$applicationId]);
                if (!$check->fetchColumn()) tmthApiError(404, 'not_found', 'Assistance application not found.');
            }
            $changes['application_id'] = $applicationId;
        }
        if (array_key_exists('consent_recorded', $body)) {
            $recorded = filter_var($body['consent_recorded'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($recorded === null) tmthApiError(422, 'validation_error', 'consent_recorded must be true or false.');
            if ($recorded) {
                $consentMethod = tmthApiString($body, 'consent_method', 16, true);
                if (!in_array($consentMethod, ['verbal', 'written'], true)) {
                    tmthApiError(422, 'validation_error', 'Consent method must be verbal or written.');
                }
                $changes['consent_recorded'] = 1;
                $changes['consent_method'] = $consentMethod;
                $changes['consent_recorded_by'] = (int) $account['id'];
                $changes['consent_recorded_at'] = gmdate('Y-m-d H:i:s');
                foreach (['consent_summary_public', 'consent_photos_public', 'consent_video_public'] as $field) {
                    if (array_key_exists($field, $body)) {
                        $value = filter_var($body[$field], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                        if ($value === null) tmthApiError(422, 'validation_error', $field . ' must be true or false.');
                        $changes[$field] = $value ? 1 : 0;
                    }
                }
            } else {
                $changes += [
                    'consent_recorded' => 0,
                    'consent_method' => null,
                    'consent_recorded_by' => null,
                    'consent_recorded_at' => null,
                    'consent_summary_public' => 0,
                    'consent_photos_public' => 0,
                    'consent_video_public' => 0,
                    'status' => 'withdrawn',
                    'published_at' => null,
                    'withdrawn_by' => (int) $account['id'],
                    'withdrawn_at' => gmdate('Y-m-d H:i:s'),
                ];
            }
        } else {
            foreach (['consent_summary_public', 'consent_photos_public', 'consent_video_public'] as $field) {
                if (array_key_exists($field, $body)) {
                    $value = filter_var($body[$field], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($value === null) tmthApiError(422, 'validation_error', $field . ' must be true or false.');
                    $changes[$field] = $value ? 1 : 0;
                }
            }
        }
        if (!$changes) tmthApiError(422, 'validation_error', 'No editable story fields were supplied.');
        $sets = implode(', ', array_map(static fn(string $field): string => $field . ' = ?', array_keys($changes)));
        $pdo->prepare('UPDATE tmth_applicant_stories SET ' . $sets . ', updated_at = UTC_TIMESTAMP() WHERE id = ?')
            ->execute([...array_values($changes), $id]);
        require_once __DIR__ . '/../../includes/new_applicant_stories.php';
        tmthApplicantAudit($pdo, $id, (int) $account['id'], 'api_updated');
        tmthApiOk(['story_id' => $id, 'status' => $changes['status'] ?? $story['status']]);
    }

    if (($segments[0] ?? '') === 'applicant-stories' && isset($segments[1], $segments[2])
        && count($segments) === 3 && $segments[2] === 'media' && $method === 'POST') {
        $account = $current();
        tmthApiRequireApplicantStaff($pdo, $account);
        $id = tmthApiInteger($segments[1], 'id', 1, PHP_INT_MAX);
        $q = $pdo->prepare('SELECT created_by, status, consent_recorded FROM tmth_applicant_stories WHERE id = ?');
        $q->execute([$id]);
        $story = $q->fetch();
        if (!$story || (($account['role'] ?? '') !== 'admin' && (int) $story['created_by'] !== (int) $account['id'])) {
            tmthApiError(404, 'not_found', 'Applicant story not found.');
        }
        if (!in_array($story['status'], ['draft', 'rejected'], true) || !(int) $story['consent_recorded']) {
            tmthApiError(409, 'story_not_ready', 'Record interview/photo consent and keep the story in draft before adding media.');
        }
        $altText = trim((string) ($_POST['alt_text'] ?? ''));
        if (strlen($altText) < 5 || strlen($altText) > 500) {
            tmthApiError(422, 'validation_error', 'alt_text must contain 5 to 500 characters.');
        }
        $file = $_FILES['media'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
            empty($file['tmp_name']) || !is_uploaded_file((string) $file['tmp_name'])) {
            tmthApiError(422, 'validation_error', 'Upload one valid file using the media field.');
        }
        require_once __DIR__ . '/../../includes/new_applicant_stories.php';
        try {
            $mimeGuess = (string) (new finfo(FILEINFO_MIME_TYPE))->file((string) $file['tmp_name']);
            $stored = str_starts_with($mimeGuess, 'image/'))
                ? tmthApplicantStorePhoto($file) : tmthApplicantStoreVideo($file);
            $mediaType = str_starts_with($stored['mime_type'], 'image/') ? 'photo' : 'video';
            $count = $pdo->prepare('SELECT COUNT(*) FROM tmth_applicant_story_media WHERE story_id = ? AND media_type = ?');
            $count->execute([$id, $mediaType]);
            $max = $mediaType === 'photo' ? 5 : 1;
            if ((int) $count->fetchColumn() >= $max) {
                tmthApplicantRemoveFile($stored['storage_name']);
                tmthApiError(422, 'media_limit', $mediaType === 'photo' ? 'A story can contain up to five photos.' : 'A story can contain one video.');
            }
            $insert = $pdo->prepare('INSERT INTO tmth_applicant_story_media
                (story_id, media_type, storage_name, mime_type, alt_text, size_bytes, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?)');
            $insert->execute([$id, $mediaType, $stored['storage_name'], $stored['mime_type'], $altText, $stored['size_bytes'], (int) $account['id']]);
        } catch (InvalidArgumentException $exception) {
            tmthApiError(422, 'media_invalid', $exception->getMessage());
        } catch (Throwable $exception) {
            if (isset($stored['storage_name'])) tmthApplicantRemoveFile($stored['storage_name']);
            throw $exception;
        }
        tmthApplicantAudit($pdo, $id, (int) $account['id'], 'api_media_added');
        tmthApiOk(['media_id' => (int) $pdo->lastInsertId(), 'type' => $mediaType, 'mime_type' => $stored['mime_type']], 201);
    }

    if (($segments[0] ?? '') === 'applicant-stories' && isset($segments[1], $segments[2], $segments[3])
        && count($segments) === 4 && $segments[2] === 'media' && $method === 'DELETE') {
        $account = $current();
        tmthApiRequireApplicantStaff($pdo, $account);
        $id = tmthApiInteger($segments[1], 'id', 1, PHP_INT_MAX);
        $mediaId = tmthApiInteger($segments[3], 'media_id', 1, PHP_INT_MAX);
        $q = $pdo->prepare('SELECT s.created_by, s.status, m.storage_name FROM tmth_applicant_stories s
            JOIN tmth_applicant_story_media m ON m.story_id = s.id WHERE s.id = ? AND m.id = ?');
        $q->execute([$id, $mediaId]);
        $media = $q->fetch();
        if (!$media || (($account['role'] ?? '') !== 'admin' && (int) $media['created_by'] !== (int) $account['id'])) {
            tmthApiError(404, 'not_found', 'Applicant media not found.');
        }
        if (!in_array($media['status'], ['draft', 'rejected'], true)) {
            tmthApiError(409, 'story_locked', 'Media can only be removed while the story is a draft or rejected.');
        }
        $pdo->prepare('DELETE FROM tmth_applicant_story_media WHERE id = ? AND story_id = ?')->execute([$mediaId, $id]);
        require_once __DIR__ . '/../../includes/new_applicant_stories.php';
        tmthApplicantRemoveFile((string) $media['storage_name']);
        tmthApplicantAudit($pdo, $id, (int) $account['id'], 'api_media_removed');
        tmthApiOk(['story_id' => $id, 'media_id' => $mediaId, 'deleted' => true]);
    }

    if (($segments[0] ?? '') === 'applicant-stories' && isset($segments[1], $segments[2])
        && count($segments) === 3 && $segments[2] === 'submit' && $method === 'POST') {
        $account = $current();
        tmthApiRequireApplicantStaff($pdo, $account);
        $id = tmthApiInteger($segments[1], 'id', 1, PHP_INT_MAX);
        $q = $pdo->prepare('SELECT * FROM tmth_applicant_stories WHERE id = ?');
        $q->execute([$id]);
        $story = $q->fetch();
        if (!$story || (($account['role'] ?? '') !== 'admin' && (int) $story['created_by'] !== (int) $account['id'])) {
            tmthApiError(404, 'not_found', 'Applicant story not found.');
        }
        if (!in_array($story['status'], ['draft', 'rejected'], true) ||
            !(int) $story['consent_recorded'] || !(int) $story['consent_summary_public']) {
            tmthApiError(422, 'consent_required', 'Record consent for the summary and keep the story in draft before submitting.');
        }
        $q = $pdo->prepare('SELECT media_type, COUNT(*) AS total FROM tmth_applicant_story_media WHERE story_id = ? GROUP BY media_type');
        $q->execute([$id]);
        $types = $q->fetchAll(PDO::FETCH_KEY_PAIR);
        if (!$types || (!empty($types['photo']) && !(int) $story['consent_photos_public']) ||
            (!empty($types['video']) && !(int) $story['consent_video_public'])) {
            tmthApiError(422, 'media_consent_required', 'Add at least one media item and record matching public media consent.');
        }
        $pdo->prepare("UPDATE tmth_applicant_stories SET status = 'submitted', updated_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$id]);
        require_once __DIR__ . '/../../includes/new_applicant_stories.php';
        tmthApplicantAudit($pdo, $id, (int) $account['id'], 'api_submitted');
        tmthApiOk(['story_id' => $id, 'status' => 'submitted']);
    }

    if ($segments === ['applicant-stories'] && $method === 'GET') {
        $account = $current();
        tmthApiRequireApplicantStaff($pdo, $account);
        if (($account['role'] ?? '') === 'admin') {
            $q = $pdo->query('SELECT id, application_id, created_by, display_name, summary, status, consent_recorded,
                consent_method, consent_summary_public, consent_photos_public, consent_video_public,
                created_at, updated_at, published_at FROM tmth_applicant_stories ORDER BY updated_at DESC LIMIT 200');
        } else {
            $q = $pdo->prepare('SELECT id, application_id, created_by, display_name, summary, status, consent_recorded,
                consent_method, consent_summary_public, consent_photos_public, consent_video_public,
                created_at, updated_at, published_at FROM tmth_applicant_stories
                WHERE created_by = ? ORDER BY updated_at DESC LIMIT 100');
            $q->execute([(int) $account['id']]);
        }
        tmthApiOk(['items' => $q->fetchAll()]);
    }

    if ($segments === ['admin', 'applicant-stories'] && $method === 'PATCH') {
        $account = $admin();
        $id = tmthApiInteger($body['id'] ?? null, 'id', 1, PHP_INT_MAX);
        $action = tmthApiString($body, 'action', 16, true);
        if (!in_array($action, ['approve', 'reject', 'archive', 'unpublish', 'withdraw'], true)) {
            tmthApiError(422, 'validation_error', 'Invalid applicant story review action.');
        }
        $pdo->beginTransaction();
        try {
            $q = $pdo->prepare('SELECT consent_recorded, consent_summary_public, consent_photos_public,
                consent_video_public, status FROM tmth_applicant_stories WHERE id = ? FOR UPDATE');
            $q->execute([$id]);
            $story = $q->fetch();
            if (!$story) {
                $pdo->rollBack();
                tmthApiError(404, 'not_found', 'Applicant story not found.');
            }
            if ($action === 'approve') {
                if ($story['status'] !== 'submitted') {
                    throw new InvalidArgumentException('Only a submitted story can be approved.');
                }
                if (!(int) $story['consent_recorded'] || !(int) $story['consent_summary_public']) {
                    throw new InvalidArgumentException('Recorded consent for the public summary is required.');
                }
                $media = $pdo->prepare('SELECT media_type, COUNT(*) AS total FROM tmth_applicant_story_media WHERE story_id = ? GROUP BY media_type');
                $media->execute([$id]);
                $types = $media->fetchAll(PDO::FETCH_KEY_PAIR);
                if (!$types || (!empty($types['photo']) && !(int) $story['consent_photos_public']) ||
                    (!empty($types['video']) && !(int) $story['consent_video_public'])) {
                    throw new InvalidArgumentException('Approved media and matching publication consent are required.');
                }
                $pdo->prepare("UPDATE tmth_applicant_stories SET status='approved', approved_by=?, approved_at=UTC_TIMESTAMP(),
                    privacy_reviewed_by=?, privacy_reviewed_at=UTC_TIMESTAMP(), published_at=UTC_TIMESTAMP() WHERE id=?")
                    ->execute([(int) $account['id'], (int) $account['id'], $id]);
            } elseif ($action === 'reject') {
                $note = tmthApiString($body, 'note', 1000, true);
                $pdo->prepare("UPDATE tmth_applicant_stories SET status='rejected', rejection_note=?, published_at=NULL WHERE id=?")
                    ->execute([$note, $id]);
            } elseif ($action === 'archive') {
                $pdo->prepare("UPDATE tmth_applicant_stories SET status='archived', published_at=NULL WHERE id=?")->execute([$id]);
            } elseif ($action === 'withdraw') {
                $pdo->prepare("UPDATE tmth_applicant_stories SET status='withdrawn', published_at=NULL,
                    consent_recorded=0, consent_method=NULL, consent_recorded_by=NULL, consent_recorded_at=NULL,
                    consent_summary_public=0, consent_photos_public=0, consent_video_public=0,
                    withdrawn_by=?, withdrawn_at=UTC_TIMESTAMP() WHERE id=?")
                    ->execute([(int) $account['id'], $id]);
            } else {
                $pdo->prepare('UPDATE tmth_applicant_stories SET published_at=NULL WHERE id=?')->execute([$id]);
            }
            $pdo->commit();
        } catch (InvalidArgumentException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            tmthApiError(422, 'validation_error', $exception->getMessage());
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
        require_once __DIR__ . '/../../includes/new_applicant_stories.php';
        tmthApplicantAudit($pdo, $id, (int) $account['id'], 'api_' . $action);
        tmthApiOk(['story_id' => $id, 'action' => $action]);
    }
}

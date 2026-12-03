<?php

function gpPatientNumber(string $number): bool
{
    return preg_match('/\A[1-9][0-9]{11}\z/', $number) === 1;
}

function gpPatientForRequest(PDO $pdo, int $requestId): ?array
{
    $statement = $pdo->prepare('SELECT p.* FROM tmth_gp_patient_requests r
        JOIN tmth_gp_patients p ON p.id = r.patient_id WHERE r.request_id = ?');
    $statement->execute([$requestId]);
    return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
}

function gpFindPatient(PDO $pdo, string $number): ?array
{
    $statement = $pdo->prepare('SELECT * FROM tmth_gp_patients WHERE patient_number = ?');
    $statement->execute([$number]);
    return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
}

function gpLinkPatient(PDO $pdo, int $requestId, array $data, string $number, bool $register, string $phone, bool $knownPatient): void
{
    // Caller holds the request lock and saves the consultation in the same transaction.
    $patient = gpPatientForRequest($pdo, $requestId);
    if ($patient) {
        if ($register || ((!$knownPatient || $number !== '') && $patient['patient_number'] !== $number)
            || !hash_equals(trim($patient['full_name']), trim($data['patient_name']))
            || ($patient['birth_date'] && $patient['birth_date'] !== $data['birth_date'])) {
            throw new InvalidArgumentException('Enter the linked Patient ID and confirm the patient name and recorded date of birth.');
        }
        return;
    }

    if ($register && $number === '') {
        $statement = $pdo->prepare('INSERT INTO tmth_gp_patients
            (patient_number, full_name, birth_date, contact_phone, created_by) VALUES (?, ?, ?, ?, ?)');
        $statement->execute([(string) random_int(100000000000, 999999999999), $data['patient_name'],
            $data['birth_date'], $phone, $_SESSION['user_id']]);
        $patientId = $pdo->lastInsertId();
    } elseif (!$register && gpPatientNumber($number) && ($existing = gpFindPatient($pdo, $number))) {
        if (!hash_equals(trim($existing['full_name']), trim($data['patient_name']))
            || ($existing['birth_date'] && $existing['birth_date'] !== $data['birth_date'])) {
            throw new InvalidArgumentException('Patient name and recorded birth date must match the existing profile. Confirm the ID and identity.');
        }
        $patientId = $existing['id'];
    } else {
        throw new InvalidArgumentException('Enter an existing Patient ID or confirm this is a new patient.');
    }

    $statement = $pdo->prepare('INSERT INTO tmth_gp_patient_requests (request_id, patient_id, linked_by) VALUES (?, ?, ?)');
    $statement->execute([$requestId, $patientId, $_SESSION['user_id']]);
}

function gpBarcode(string $number): string
{
    if (!gpPatientNumber($number)) {
        throw new InvalidArgumentException('Invalid Patient ID.');
    }

    // Code 39 widths. Each symbol has nine alternating bars/spaces and three wide elements.
    $patterns = [0x034, 0x121, 0x061, 0x160, 0x031, 0x130, 0x070, 0x025, 0x124, 0x064];
    $x = 12;
    $bars = '';
    foreach (str_split('*' . $number . '*') as $symbol) {
        $pattern = $symbol === '*' ? 0x094 : $patterns[(int) $symbol];
        for ($i = 8; $i >= 0; --$i) {
            $width = ($pattern & (1 << $i)) ? 3 : 1;
            if ($i % 2 === 0) {
                $bars .= '<rect x="' . $x . '" width="' . $width . '" height="48"/>';
            }
            $x += $width;
        }
        ++$x;
    }
    $viewWidth = $x + 12;
    return '<svg xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Patient ID barcode" width="'
        . $viewWidth . '" height="48" viewBox="0 0 ' . $viewWidth . ' 48" style="max-width:100%;background:white">'
        . $bars . '</svg>';
}

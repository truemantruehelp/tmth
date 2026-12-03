<?php

function gpAudit(PDO $pdo, int $doctorId, string $action, ?int $requestId = null,
    ?int $encounterId = null, ?int $patientId = null): void
{
    $statement = $pdo->prepare('INSERT INTO tmth_gp_clinical_audit
        (doctor_id, action, request_id, encounter_id, patient_id) VALUES (?, ?, ?, ?, ?)');
    $statement->execute([$doctorId, $action, $requestId, $encounterId, $patientId]);
}

function gpSaveReferralIssuer(PDO $pdo, int $referralId, int $doctorId, int $requestId, int $encounterId): bool
{
    $existing = $pdo->prepare('SELECT 1 FROM tmth_gp_referral_letter_issuers WHERE referral_id = ?');
    $existing->execute([$referralId]);
    if ($existing->fetchColumn()) {
        return true;
    }
    $profile = $pdo->prepare("SELECT professional_name, registration_number, qualifications, designation, specialty
        FROM tmth_gp_doctor_profiles
        WHERE user_id = ? AND verified_at IS NOT NULL AND TRIM(registration_number) <> '' FOR UPDATE");
    $profile->execute([$doctorId]);
    $doctor = $profile->fetch(PDO::FETCH_NUM);
    if (!$doctor) {
        return false;
    }
    $issuer = $pdo->prepare('INSERT INTO tmth_gp_referral_letter_issuers
        (referral_id, professional_name, registration_number, qualifications, designation, specialty)
        VALUES (?, ?, ?, ?, ?, ?)');
    $issuer->execute([$referralId, ...$doctor]);
    gpAudit($pdo, $doctorId, 'referral_letter_issued', $requestId, $encounterId);
    return true;
}

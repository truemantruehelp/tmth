<?php

function gpAudit(PDO $pdo, int $doctorId, string $action, ?int $requestId = null,
    ?int $encounterId = null, ?int $patientId = null): void
{
    $statement = $pdo->prepare('INSERT INTO tmth_gp_clinical_audit
        (doctor_id, action, request_id, encounter_id, patient_id) VALUES (?, ?, ?, ?, ?)');
    $statement->execute([$doctorId, $action, $requestId, $encounterId, $patientId]);
}

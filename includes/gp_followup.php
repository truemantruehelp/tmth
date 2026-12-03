<?php

function gpCreateFollowup(PDO $pdo, int $encounterId, ?int $referralId, int $ownerId, string $dueOn, ?string $tests): int
{
    $key = $referralId === null ? 'visit:' . $encounterId : 'referral:' . $referralId;
    $statement = $pdo->prepare('INSERT INTO tmth_gp_followups
        (task_key, encounter_id, referral_id, owner_id, due_on, ordered_tests)
        VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
    $statement->execute([$key, $encounterId, $referralId, $ownerId, $dueOn, $tests]);
    return (int) $pdo->lastInsertId();
}

function gpFollowupEvent(PDO $pdo, int $taskId, int $actorId, string $action, string $details): void
{
    $statement = $pdo->prepare('INSERT INTO tmth_gp_followup_events (followup_id, actor_id, action, details)
        VALUES (?, ?, ?, ?)');
    $statement->execute([$taskId, $actorId, $action, $details]);
}

function gpFollowupAccessCondition(): string
{
    return '(f.owner_id = ? OR (f.delegate_id = ? AND f.delegate_until > CURRENT_TIMESTAMP AND EXISTS (
        SELECT 1 FROM tmth_gp_doctor_profiles verified
        WHERE verified.user_id = f.delegate_id AND verified.verified_at IS NOT NULL
          AND TRIM(verified.registration_number) <> \'\'
    )))';
}

function gpFollowupOutcomes(): array
{
    return [
        'awaiting_contact' => 'Awaiting contact',
        'arranged' => 'Visit or test arranged',
        'attended' => 'Patient attended',
        'could_not_afford' => 'Could not afford care or tests',
        'no_appointment' => 'Could not get an appointment',
        'went_elsewhere' => 'Went to another facility',
        'unreachable' => 'Could not reach patient',
        'awaiting_results' => 'Awaiting test results',
        'reviewed_next_steps' => 'Results or outcome reviewed',
    ];
}

function gpFollowupCanClose(string $outcome, bool $patientInformed, int $reports, int $reviewed,
    bool $hasOrderedTests, bool $testsResolved, bool $testAlternative): bool
{
    return $outcome === 'reviewed_next_steps' && $patientInformed && $reports === $reviewed
        && (!$hasOrderedTests || $testAlternative || ($testsResolved && $reviewed > 0));
}

<?php
require_once __DIR__ . '/program_workflow.php';

function boardSections(): array
{
    // Label, field type, TMTH baseline, eligible for the standard printout.
    return [
        'Professional profile' => [
            'local_name' => ['Name in local script', 'text', false, true],
            'occupation' => ['Occupation and organization', 'text', true, true],
            'education' => ['Education and qualifications', 'textarea', true, true],
            'experience' => ['Relevant experience and expertise', 'textarea', true, true],
            'duties' => ['Board responsibilities and committees', 'textarea', true, true],
        ],
        'Private contact and identity' => [
            'email' => ['Email address', 'email', true, false],
            'phone' => ['Phone with country code', 'tel', true, false],
            'address' => ['Correspondence address', 'textarea', false, false],
            'nationality' => ['Nationality if requested', 'text', false, false],
            'birth_date' => ['Birth date if requested', 'date', false, false],
            'identity' => ['Identity verification record reference', 'text', false, false],
        ],
        'Governance and evidence' => [
            'appointment' => ['Election or appointment resolution reference', 'text', true, false],
            'term' => ['Term length and renewal rules', 'text', true, true],
            'affiliations' => ['Other directorships and affiliations or none', 'textarea', true, false],
            'interests' => ['Conflict of interest declaration and management measures or none', 'textarea', true, false],
            'declaration_date' => ['Declaration signed on', 'date', true, false],
            'declaration' => ['Signed declaration reference', 'text', true, false],
            'acceptance' => ['Signed consent to serve reference', 'text', true, false],
            'cv' => ['Current CV reference', 'text', true, false],
            'policy' => ['Code of conduct and safeguarding acknowledgments', 'text', false, false],
            'review' => ['Next review due', 'date', true, false],
        ],
        'Application requirements' => [
            'authority' => ['Certificate and issuing authority', 'text', false, false],
            'requirements' => ['Additional required fields and supporting document references', 'textarea', false, false],
            'pending' => ['Outstanding items (clear when resolved)', 'textarea', false, false],
        ],
    ];
}

function boardProfileData(array $input, string $today): array
{
    $specs = [];
    foreach (boardSections() as $fields) {
        foreach ($fields as $key => [$label, $type]) {
            $specs[$key] = [$label, $type === 'textarea' ? 1000 : 250, false, $type];
        }
    }
    $data = workflowFields($specs, $input);
    foreach ($specs as $key => [$label, , , $type]) {
        $value = $data[$key];
        if ($value === null) continue;
        if (($type === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL))
            || ($type === 'tel' && !preg_match('/^\+[1-9][0-9 ()-]{5,28}[0-9]$/D', $value))
            || ($type === 'date' && (!workflowDate($value) || ($key !== 'review' && $value > $today)))) {
            throw new InvalidArgumentException($label);
        }
    }
    return $data;
}

function boardIssues(array $member, array $data, string $today): array
{
    $issues = [];
    if (!$member['appointed_on']) $issues[] = 'Appointment date';
    elseif ($member['appointed_on'] > $today) $issues[] = 'Appointment has not started';
    if ($member['ended_on'] && $member['ended_on'] <= $today) $issues[] = 'Appointment ended';
    foreach (boardSections() as $fields) {
        foreach ($fields as $key => [$label, , $baseline]) {
            if ($baseline && ($data[$key] ?? '') === '') $issues[] = $label;
        }
    }
    if (!empty($data['review']) && $data['review'] <= $today) $issues[] = 'Review due';
    if (($data['pending'] ?? '') !== '') $issues[] = 'Outstanding application items';
    return $issues;
}

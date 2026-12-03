<?php

const GP_DGHS_REGISTRY = 'https://hris.mohfw.gov.bd/public/facility-registry';

function gpReferralSpecialties(): array
{
    return [
        'general' => 'General hospital assessment',
        'cardiology' => 'Cardiology',
        'respiratory' => 'Respiratory medicine',
        'kidney' => 'Nephrology / urology',
        'cancer' => 'Oncology',
        'neurology' => 'Neurology / neurosurgery',
        'eye' => 'Ophthalmology',
        'orthopaedics' => 'Orthopaedics',
        'mental_health' => 'Mental health',
        'other' => 'Other specialty',
    ];
}

function gpReferralFacilities(): array
{
    // Registry profile IDs, which are distinct from DGHS facility codes.
    return [
        420 => ['Narayanganj 300 Bed Hospital', 'Narayanganj', 'general'],
        31 => ['Dhaka Medical College Hospital', 'Dhaka', 'general'],
        751 => ['Chattogram Medical College Hospital', 'Chattogram', 'general'],
        1554 => ['Rajshahi Medical College Hospital', 'Rajshahi', 'general'],
        1612 => ['Rangpur Medical College Hospital', 'Rangpur', 'general'],
        2186 => ['Sylhet MAG Osmani Medical College Hospital', 'Sylhet', 'general'],
        7 => ['National Institute of Cardiovascular Disease (NICVD)', 'Dhaka', 'cardiology'],
        8 => ['National Institute of Diseases of the Chest and Hospital', 'Dhaka', 'respiratory'],
        9 => ['National Institute of Kidney Disease and Urology', 'Dhaka', 'kidney'],
        6 => ['National Institute of Cancer Research and Hospital', 'Dhaka', 'cancer'],
        16775 => ['National Institute of Neurosciences and Hospital', 'Dhaka', 'neurology'],
        11 => ['National Institute of Ophthalmology (NIO)', 'Dhaka', 'eye'],
        13 => ['National Institute of Traumatology and Orthopaedic Rehabilitation', 'Dhaka', 'orthopaedics'],
        10 => ['National Institute of Mental Health', 'Dhaka', 'mental_health'],
    ];
}

function gpReferralMatches(array $facilities, string $specialty, string $district): array
{
    $matches = [];
    foreach ($facilities as $id => [$name, $location, $service]) {
        if ($service === $specialty || ($service === 'general' && strcasecmp($location, $district) === 0)) {
            $matches[$id] = [$name, $location, $service];
        }
    }
    uasort($matches, static function (array $first, array $second) use ($district, $specialty): int {
        $rank = static fn (array $entry): int =>
            (strcasecmp($entry[1], $district) === 0 ? 0 : 2) + ($entry[2] === $specialty ? 0 : 1);
        return $rank($first) <=> $rank($second) ?: strcasecmp($first[0], $second[0]);
    });
    return $matches;
}

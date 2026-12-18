#!/usr/bin/env bash
set -euo pipefail
repo=$(cd "$(dirname "$0")/.." && pwd)
web="$HOME/public_html"
files=(assets/css/gp-rx.css assets/js/gp-entry.js assets/js/gp-patient.js includes/gp_patients.php includes/program_staff_header.php admin/program_prescription.php admin/program_case.php admin/program_requests.php admin/gp_patient.php admin/gp_dashboard.php)
for path in includes/config.php includes/program_notifications.php includes/gp_prescription_pdf.php includes/gp_medicine_fields.php includes/gp_document.php vendor/autoload.php; do
    [[ -r "$web/$path" ]] || { echo "Missing dependency: $path"; exit 1; }
done
for path in "${files[@]}"; do
    test -s "$repo/$path"
    test -d "$web/$(dirname "$path")"
    if [[ $path == *.php ]]; then php -l "$repo/$path"; fi
done
(
    cd "$web/includes"
    php <<'PHP'
<?php
require 'config.php';
require_once 'program_access.php';
require_once 'gp_prescription_pdf.php';
if (!gpPdfReady()) {fwrite(fopen('php://stderr','w'), "Missing existing PDF runtime. No files installed.\n"); exit(1);}
try {
    foreach ([
        'tmth_program_requests' => 'program,applicant_name,phone,submission_key',
        'tmth_gp_patients' => 'patient_number,full_name,birth_date',
        'tmth_gp_patient_requests' => 'request_id,patient_id',
        'tmth_gp_doctor_profiles' => 'user_id,registration_number,verified_at',
        'tmth_gp_encounters' => 'request_id,doctor_id,prescription,submission_key',
        'tmth_gp_encounter_safety' => 'encounter_id,prescription_reviewed',
        'tmth_gp_prescription_templates' => 'doctor_id,name,content',
        'tmth_gp_doctor_medicines' => 'doctor_id,medicine',
        'tmth_gp_clinical_audit' => 'action,encounter_id',
        'tmth_gp_prescription_shares' => 'encounter_id,token_hash,code_hash,sent_at,used_at,attempts'
    ] as $table=>$columns) {
        if (!$pdo->query("SELECT $columns FROM $table LIMIT 0")) throw new RuntimeException();
    }
} catch (Throwable $e) {
    echo "Check database access and schema for $table. No files installed.\n";
    exit(1);
}
$pdf = gpPrescriptionPdf(['doctor_name'=>'Test doctor','patient_name'=>'Sample patient','created_at'=>'2026-01-01',
    'registration_number'=>'TEST','prescription'=>'Document test only','prescription_reviewed'=>1], 1);
if (!str_starts_with($pdf,'%PDF-')) exit(1);
echo "Database columns and sample PDF checked. No email sent.\n";
PHP
)
backup=$(mktemp -d "$HOME/tmth-visit-backup-XXXXXXXX")
echo "Backup: $backup"
for path in "${files[@]}"; do
    mkdir -p "$backup/$(dirname "$path")"
    if [[ -f "$web/$path" ]]; then cp -p "$web/$path" "$backup/$path"; fi
done
changed=()
rollback() {
    trap - ERR INT TERM
    set +e
    for path in "${changed[@]}"; do
        if [[ -f "$backup/$path" ]]; then cp -p "$backup/$path" "$web/$path"; else rm -f "$web/$path"; fi
    done
    echo "Installation interrupted. Check restored files against $backup."
    exit 1
}
trap rollback ERR INT TERM
for path in "${files[@]}"; do
    if cmp -s "$repo/$path" "$web/$path"; then continue; fi
    tmp=$(mktemp "$web/$(dirname "$path")/.rx-XXXXXXXX")
    install -m 644 "$repo/$path" "$tmp"
    cmp "$repo/$path" "$tmp"
    changed+=("$path")
    mv -f "$tmp" "$web/$path"
done
trap - ERR INT TERM
echo 'SUCCESS: Prescription workflow installed. Email settings unchanged.'

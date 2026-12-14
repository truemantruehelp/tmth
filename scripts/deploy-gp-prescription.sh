#!/usr/bin/env bash
set -euo pipefail
repo=${1:?Repository path required}
rev=${2:?Release commit required}
web="$HOME/public_html"
pdf="$HOME/tmth-rx-pdf"
files=(includes/program_notifications.php includes/gp_prescription_pdf.php includes/gp_symptom_fields.php includes/gp_medicine_fields.php assets/css/program-staff.css assets/js/gp-entry.js assets/js/gp-prescription-tools.js includes/program_staff_header.php admin/program_case.php admin/program_prescription.php)
test -f "$web/admin/program_case.php"
test -r "$HOME/tmth-mail.ini"
test -r "$web/vendor/autoload.php"
stage=$(mktemp -d "$HOME/tmth-rx-stage-XXXXXXXX")
trap 'rm -rf "$stage"' EXIT
git -C "$repo" archive "$rev" -- "${files[@]}" | tar -x -C "$stage"
for file in "${files[@]}"; do
    if [[ $file == *.php ]]; then php -l "$stage/$file"; fi
done
mail=includes/program_notifications.php
if ! cmp -s "$web/$mail" "$stage/$mail" && ! git -C "$repo" show "f0bdd83d153deae4ecdda32b539c123e5926589d:$mail" | cmp -s - "$web/$mail"; then
    echo 'Local mail helper differs from the verified release. Stopping before deployment.'
    exit 1
fi
mkdir -p -m 700 "$pdf" "$pdf/cache"
cd "$pdf"
if [[ ! -f composer.json ]]; then
    echo '{"require":{"mpdf/mpdf":"^8.2"}}' >composer.json
fi
/usr/local/bin/composer install --no-dev --no-interaction --no-scripts --no-plugins --prefer-dist
cd "$stage"
php -r 'require getenv("HOME")."/public_html/includes/program_access.php"; require "includes/gp_prescription_pdf.php"; require getenv("HOME")."/public_html/vendor/autoload.php"; if(!class_exists("PHPMailer\\PHPMailer\\PHPMailer")) exit(1); $bytes=gpPrescriptionPdf(["patient_name"=>"Demo","prescription"=>"Test only — পরীক্ষা"],1); if(strlen($bytes)<500) exit(1); echo "Test PDF generated. PHPMailer available.\n";'
backup=$(mktemp -d "$HOME/tmth-rx-backup-XXXXXXXX")
echo "Backup: $backup"
for file in "${files[@]}"; do
    mkdir -p "$backup/$(dirname "$file")"
    if [[ -f $web/$file ]]; then cp -p "$web/$file" "$backup/$file"; fi
done
rollback() {
    for file in "${files[@]}"; do
        if [[ -f $backup/$file ]]; then cp -p "$backup/$file" "$web/$file"; fi
    done
    echo 'Previous files restored.'
}
trap rollback ERR
for file in "${files[@]}"; do
    install -m 644 "$stage/$file" "$web/$file"
    cmp "$stage/$file" "$web/$file"
done
trap - ERR
echo 'Prescription module installed. SMTP settings and website vendor directory preserved.'

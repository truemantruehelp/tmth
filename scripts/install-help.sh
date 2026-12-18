#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
web="$HOME/public_html"
files=(assets/guides/{patient,doctor,admin}.pdf assets/guides/gp.json how-to-use.php includes/site_nav.php includes/program_staff_header.php admin/header.php)
for helper in services_guide program_notifications program_access config header footer; do
    [[ -r "$web/includes/$helper.php" ]] || { echo "Missing dependency: includes/$helper.php"; exit 1; }
done
grep -q 'function claimServicesGuideRequest' "$web/includes/services_guide.php" || { echo 'Existing guide helper needs review.'; exit 1; }
for f in "${files[@]}"; do
    test -s "$f"
    if [[ "$f" == *.php ]]; then php -l "$f"; fi
done
php -r 'json_decode(file_get_contents("assets/guides/gp.json"),true,32,JSON_THROW_ON_ERROR);'
backup=$(mktemp -d "$HOME/tmth-help-backup-XXXXXXXX")
echo "Backup: $backup"
mkdir -p "$web/assets/guides"
for f in "${files[@]}"; do
    mkdir -p "$backup/$(dirname "$f")"
    if [[ -f "$web/$f" ]]; then cp -p "$web/$f" "$backup/$f"; fi
done
changed=()
rollback() {
    trap - ERR INT TERM
    set +e
    for f in "${changed[@]}"; do
        if [[ -f "$backup/$f" ]]; then cp -p "$backup/$f" "$web/$f"; else rm -f "$web/$f"; fi
    done
    echo "Update interrupted. Check the restored files against $backup."
    exit 1
}
trap rollback ERR INT TERM
for f in "${files[@]}"; do
    if cmp -s "$f" "$web/$f"; then continue; fi
    temp=$(mktemp "$web/$(dirname "$f")/.help-XXXXXXXX")
    install -m 644 "$f" "$temp"
    cmp "$f" "$temp"
    changed+=("$f")
    mv -f "$temp" "$web/$f"
done
trap - ERR INT TERM
echo 'How to use TMTH installed. No email sent. Mail settings preserved.'

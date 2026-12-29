#!/usr/bin/env bash
set -euo pipefail
# Run from the existing web root. Back up the site and database separately first.
git rev-parse --is-inside-work-tree >/dev/null
[[ "$(git branch --show-current)" == main ]] || { echo 'Switch to main first.' >&2; exit 1; }
git fetch origin main
git merge-base --is-ancestor HEAD origin/main || { echo 'Local main diverged; review before deployment.' >&2; exit 1; }
git diff --quiet HEAD origin/main -- includes/config.php includes/program_notifications.php composer.json || {
  echo 'Upstream also changes protected configuration or mail dependencies; review manually.' >&2; exit 1;
}
# Verify that the merge will not overwrite tracked local changes.
# cPanel restricted shells may not provide /dev/fd for process substitution.
incoming=$(mktemp)
trap 'rm -f -- "$incoming"' EXIT
git diff --name-only -z HEAD origin/main > "$incoming"
while IFS= read -r -d '' path; do
  if ! git diff --quiet HEAD -- "$path" || { [[ -e "$path" ]] && ! git ls-files --error-unmatch "$path" >/dev/null 2>&1; }; then
    echo "Local change conflicts with incoming file: $path" >&2; exit 1
  fi
done < "$incoming"
for migration in sql/operations.sql sql/multi_role.sql; do
  result=$(git show "origin/main:$migration" | php -r '
    require "includes/config.php";
    $sql=stream_get_contents(STDIN);
    if (!$sql || !isset($pdo)) exit(1);
    $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    foreach(explode(";", $sql) as $q) if(trim($q)!=="") $pdo->exec($q);
    echo "MIGRATION_OK";
  ')
  [[ "$result" == *MIGRATION_OK ]] || { echo "Migration failed: $migration" >&2; exit 1; }
done
result=$(php -r '
  require "includes/config.php";
  foreach(["tmth_ops_hr","tmth_ops_records","tmth_ops_events","tmth_ops_mfa","tmth_role_overrides","tmth_role_audit","tmth_accountants","tmth_program_staff","tmth_applicant_story_staff"] as $table)
    $pdo->query("SELECT 1 FROM ".$table." LIMIT 0");
  echo "TABLES_OK";
')
[[ "$result" == *TABLES_OK ]] || { echo "Required tables unavailable. Do not deploy." >&2; exit 1; }
git merge --ff-only origin/main
git log -1 --oneline
echo 'Role migration and code update complete. Verify administrator and regular-user login in separate sessions.'

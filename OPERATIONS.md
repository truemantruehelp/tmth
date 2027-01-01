# TMTH Operations and HR

## Deployment order

**For the current multi-role release, follow [MULTI-ROLE.md](MULTI-ROLE.md) instead of the older deployment command below.**

Back up the database and site. Test on staging with a separate admin session.
The administrator password check now reads the MFA table and writes verification
events. **Apply sql/operations.sql before switching the live PHP files.** Administrator
login fails closed if these tables or required permissions are missing. Do not
deploy a partial set of PHP files. The existing Accounting migration is required
for budget comparisons, reconciliation and annual reports.

For a Git checkout on main, after this change is merged, run from the web root.

```bash
git fetch origin main &&
git show origin/main:sql/operations.sql | php -r 'require "includes/config.php"; $sql=stream_get_contents(STDIN); if (!$sql) exit(1); $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION); foreach (explode(";",$sql) as $q) if(trim($q)!=="") $pdo->exec($q); foreach(["tmth_ops_hr","tmth_ops_records","tmth_ops_events","tmth_ops_mfa"] as $t) $pdo->query("SELECT 1 FROM ".$t." LIMIT 0"); echo "Operations tables ready\n";' &&
git merge --ff-only origin/main
```

Keep the existing admin session open. Check a second admin login and open Admin →
Operations & HR. No email settings, existing ledger entries or user roles are changed.
The CLI workflow tests use a temporary SQLite database. Run php scripts/test_operations.php
with PHP 8.1+, PDO SQLite and Sodium. Use HTTPS and disable public PHP error output.

## Privileges and security

Active HR Managers and administrators with an additional HR assignment can handle hiring,
employment, pay, leave, attendance and staff reviews. Verify the numeric ID in
Admin → Users. Use Administrator → Users → Roles to grant HR Manager. The database example below is retained for historical recovery purposes.
Replace 123 with the verified ID. Use two distinct HR admins for payroll.

```sql
INSERT INTO tmth_ops_hr(user_id)
SELECT id FROM users WHERE id=123 AND role='admin'
AND status='active' AND COALESCE(is_guest,0)=0;
```

Revoke with DELETE FROM tmth_ops_hr WHERE user_id=123. Remove assignments when
changing duties. Other administrators can manage the community, finance, board
and grant registers and view the aggregate annual report. No file uploads or
third-party AI calls are needed. HR records and CV text are stored in the database,
without field encryption. Protect backups and enforce access, retention, correction
and deletion procedures. Set rate limits for public submissions at the web server.

Optional TOTP needs PHP Sodium and a private 32-byte key encoded as 64 lowercase
hex digits. Supply TMTH_MFA_KEY to PHP or create the key once outside public_html.
Confirm this directory is private and the web process can read it. Example for cPanel
with public_html as the web root, only on the first installation, before enrollment.

```bash
(umask 077; set -C; php -r 'echo bin2hex(random_bytes(32)),PHP_EOL;' > "$HOME/tmth-mfa.key")
```

Keep an independent secure backup of the key. Never replace a key after enrollment.
In Account security enter the displayed setup key in a trusted authenticator app
using SHA-1, 6 digits and 30 seconds. Confirm the password and code. Test a new code
in a separate browser before signing out. Five failed challenges pause verification
for five minutes. Existing sessions are unaffected. If a device is lost the database
owner must verify identity independently, revoke sessions, remove the individual
tmth_ops_mfa row and supervise immediate re-enrollment. Record this separately.
The audit logs cover these modules, successful admin password/MFA checks, failed
authenticator challenges and HR detail views. Ledger review reads the original
posting and reversal records. The audit is not a comprehensive site-wide access log.

## Working with people

1. Open Vacancies. Save a draft, check salary, terms and objective requirements
   (one per line), then choose Open. Public applications appear under Explore →
   Careers, volunteering & membership. The deadline is inclusive in Bangladesh.
2. Filter Candidates by vacancy and stage. The local TF-IDF assistant compares
   job requirements with sentences in the pasted CV using token overlap. It
   cannot verify qualifications or interpret negation reliably. It does not rank,
   reject, select or contact people. Review every application against consistent
   job-related criteria. Record your decision and a brief, relevant reason.
3. Advance through Shortlisted, Interview, Offered and Hired. Arrange interviews
   and obtain acceptance externally. Record feedback, terms, a signed acceptance
   reference and start date. Hiring creates an onboarding record in the same
   transaction. Declined, Withdrawn and Hired are final. Enter existing staff
   directly under Employees. Employee IDs are the record numbers.
4. For employee self-service, first verify the person controls an active, non-guest
   regular TMTH account with their employee email. Link the numeric user ID and
   confirm. Never grant admin access to enable self-service. Signed-in employees
   open Explore → Employee portal for their own attendance, paid slips and leave.
   Exited staff lose portal access. Remove other system permissions separately.
5. Record attendance, decisions on leave, performance reviews and training.
   To hire a volunteer, an administrator with HR access can open the volunteer
   record and choose Create employee from volunteer. Verify their contact details,
   complete the employment terms, enter monthly base pay in BDT and select Active.
   This preserves volunteer history. Update volunteer status separately if needed.
   Leave salary empty for unpaid staff.

   Open Operations → Payroll and select a month. Prepare salary copies the
   employee's current rate. Check historical rates, partial months and leave
   manually. Adjust base, allowances and deductions before saving a Draft.
   A different HR-authorized administrator must approve it. Pay externally
   and then record Paid with date, method and a unique transaction or voucher
   reference. Never enter account numbers. No taxes or transfers are automated.

   Paid posts net pay to Salaries on the payment date and publishes a printable
   employee payslip. Do not add a second expense. Earlier paid slips are not
   backfilled. Check prior manual postings before cutover. If an expense was
   posted in error, an administrator can reverse it in Accounting. This returns
   the slip to Draft, removes it from the employee portal and requires fresh
   approval. A reversal does not recover funds. Reconcile before paying again.
   Use the existing operations.sql and accounting_impact.sql tables.
6. Process volunteer and membership requests in Community. Record assignments,
   dues and renewals. Verified service entries support printable certificates.
   Handle background checks and identity verification separately.

## Governance, finance and reporting

Record meeting agendas, attendees, minutes and votes, then link resolutions to
a meeting. Track responsible people and deadlines. Maintain partner due diligence,
MoU dates, grants, restrictions and reports. Invitations and reminders are manual.
Budgets are per expense category and calendar year. Use the Accounting category
spelling. Enter bank lines individually with unique references. Reconciliation
checks signed amounts, prevents reusing a ledger event, and separates reversals.
Verify the bank date, reference and completeness manually. This is one-to-one
matching only. Ledger review shows movement history including unlinked movements.
Generate the annual summary for a selected calendar year, review and print to PDF.
It is a working report. Publication and independent financial audit remain separate.

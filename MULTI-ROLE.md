# TMTH multi-role workspaces

## Deployment

Use staging first and back up the site and database. Existing user IDs, passwords,
account assignments, donations and records are not rewritten by the migration.
No configuration, SMTP settings or mail dependencies are changed.

**Apply the additive SQL migrations before updating the PHP files.** The new
role resolver requires the new tables. Operations and Accounting/GP migrations
from prior releases must be present. The deployment script applies the Operations
and multi-role migrations idempotently, verifies the tables, and fast-forwards
main without resetting local files.

From the existing cPanel web root checkout:

```bash
git fetch origin main &&
git show origin/main:scripts/deploy-multi-role.sh | bash
```

Then open a second session and test both an administrator and a regular account.
If required, roll back the application to the preceding known-good commit using
your normal release procedure. Keep both new tables (including audit history).
Do not drop them or roll back role grants without explicitly reviewing prior
assignments; legacy grants made through the new screen also persist in their
existing tables. Keep a separate database backup for recovery.

## Usage

Administrator → Users → Roles, or the account menu → Role administration & audit.
Grant/revoke one role at a time; changes do not overwrite the other roles.
New users are created as regular accounts; manage extra roles after saving.

| Role | Dashboard / scope |
|---|---|
| Administrator | Existing administration, permissions and audit log |
| Chairman | Read-only annual executive metrics |
| Board Member | Read-only aggregate governance metrics |
| HR Manager | Recruitment, employees, attendance, leave, reviews and payroll draft records |
| Accountant | Existing accounting workspace and its established draft/review restrictions |
| Employee | Verified employee's own leave, attendance and paid slips |
| Volunteer | Administrator-entered assignment and public project/impact links |
| Donor | Own donation history and statement |
| Doctor, Trainer, Applicant story staff | Existing restricted specialist dashboards |

The selected role is checked against the current database assignment on every
protected request. User role switching is POST-only, CSRF-protected, and regenerates
the session ID. Revocation does not silently select a different role. A newly
promoted administrator (including revoke/regrant) must authenticate again; optional
administrator MFA is still checked. Guest and inactive accounts cannot switch to
staff roles. Self-revocation of the administrator role is blocked.

Legacy administrator, accounting, HR and programme assignments remain the
authoritative sources. Registered users retain the default donor role unless
revoked. Employee access still requires a verified HR account link, and HR can
grant/revoke independently without changing the person's login. The legacy doctor
and trainer assignments remain mutually exclusive, and cannot be combined with
administrator because their existing account recovery workflow is separate.
All eight requested organization roles may coexist on an eligible account.

Chairman and Board Member are intentionally read-only; governance approval
delegation was not specified. Payroll approvals and finalization still require an
administrator with HR access and the existing separation-of-duties checks.
Volunteer assignments are private text, not a new task-tracking workflow.

Role grants, revocations and switches are logged. Authenticated request activity
is logged best-effort (actor ID, role, method, script and HTTP status only);
no passwords, clinical/financial payloads, or query strings. The role manager
shows recent audit records; existing module-specific audits remain in place.
Protect the database and periodically review audit retention and storage.

## Tests

```bash
php scripts/test_multi_role.php
php scripts/test_operations.php
```

The first test uses an in-memory SQLite database by default; optionally set
TMTH_ROLE_TEST_DSN to an **empty disposable** MySQL/MariaDB database named
tmth_roles_test, with TMTH_ROLE_TEST_USER and TMTH_ROLE_TEST_PASSWORD as needed.
Never run this test against production. It tests the actual SQL migration on
MySQL/MariaDB, legacy roles, isolated role switching, direct permission checks,
guest/inactive denial, MFA-safe promotion, revocation, and transactional auditing.

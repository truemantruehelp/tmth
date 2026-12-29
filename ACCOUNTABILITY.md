# TMTH accountability centre

## Install

Back up the site and database. Deploy the PHP, CSS and JavaScript files in their
original folders. Apply sql/accountability.sql to the TMTH MySQL database once.
The impact page depends on the existing sql/accounting_impact.sql migration.
The admin checks use the existing active non-guest user accounts.

Run the isolated test with PHP CLI and PDO SQLite.

    php scripts/test_accountability.php

## Assign reviewers before enabling concern intake

Agree on confidential handling, monitoring hours, what to do if a reviewer is
implicated, safe referrals and response deadlines. Arrange an independent reporting
route outside this site. Restrict database and backup access. Set retention and
deletion procedures. Serve over HTTPS and disable request body logging, analytics
and caching for these pages. Apply server-side abuse limits. The built-in one-minute
cooldown per form and session alone cannot prevent automated submissions.

Intake starts paused. A database administrator can run the following in phpMyAdmin,
replacing 123 with the designated active administrator's numeric ID from Users.
Verify the identity first. Every designated reviewer sees the entire concern inbox.

    INSERT INTO tmth_concern_reviewers (user_id)
    SELECT id FROM users WHERE id=123 AND role='admin' AND status='active'
        AND COALESCE(is_guest,0)=0;

Remove access when responsibilities change.

    DELETE FROM tmth_concern_reviewers WHERE user_id=123;

Removing the last eligible reviewer pauses new concerns. Prior records remain.
No email or external escalation is performed. Reviewers must check Admin →
Accountability → Private concerns regularly. Status and notes record follow-up only.
The receipt reference does not provide public access to records. Contact is optional
for concerns. No account ID or IP address is saved in the submission table, but
hosting logs or session metadata can still identify visitors. Data is stored as
plain text in the database. There is no automated deletion or field encryption.

## Operate

* Admin → Accountability → Publications and policies. Create a plain-text draft.
  A different administrator must approve the exact text before its review date.
  Only publish redacted, authorized content. To correct a draft, archive it and
  create a new version. Archive superseded releases manually. Review dates flag
  published items in the admin area and do not remove them. No file attachments.
* Partnership proposals are visible to all admins. Record status and internal
  action notes. Acceptance in this tool does not enter TMTH into an agreement.
* Explore → Transparency & impact. The dashboard uses current aggregate accounting
  and campaign records. Refresh for changes. No project notes or case files are
  included. Activity totals are not beneficiary outcomes.
* Before launch, use synthetic data to check reviewer access, independent publishing,
  archival, mobile forms and figures against a known posted and reversed donation.
  Verify the MySQL migration on staging before using live submissions.

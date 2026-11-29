"# tmth" 

## GP and Skill Development Training

Before releasing the PHP files, apply `sql/gp_training.sql` followed by
`sql/gp_training_staff.sql` to the existing TMTH database. Both scripts can
be applied again and preserve existing requests. Use HTTPS for the public
intake and staff workspaces.

1. The doctor or trainer registers a regular TMTH account.
2. An administrator signs in and opens **GP and training requests → Staff access**.
   Confirm the member of staff owns the account before assigning access.
   Enter the account email and choose **Doctor** or **Trainer**. Each account
   can hold one programme assignment.
3. Staff sign in with their regular credentials and go straight to their
   queue. The public programme page also links to the staff workspace.
4. Workers see only requests belonging to their programme. They can call the
   applicant and mark the request **New**, **Contacted** or **Closed**.
   An administrator can remove access from the Staff access page. Role changes
   are checked again on each workspace request.

The public form collects the applicant's name, mobile number and programme.
TMTH staff arrange appointments and training places by phone. Status changes
are recorded in `tmth_program_status_history`.

### Consultation and application workflows

Apply `sql/gp_training_workflows.sql` after the two migrations above and
before releasing the updated PHP. Existing requests remain available. Older
training requests display the contact details collected at the time.

- Doctors open **Patient consultations** from a GP request to record an
  assessment, recommendations, follow-up and an optional prescription. Print
  the prescription from consultation history and sign it before issuing it.
  Every saved consultation stays in the request history. Each history belongs
  to its request. Admin staff retain access to the GP intake queue.
- Applicants select **Skill Development Training** to open the full application
  form. Trainers and admins open **Open application** to view the application,
  record a decision, and enter a batch reference for acceptance or completion.
  Applicants receive the outcome by phone.

## Accounting and public impact

Back up the live site and database and apply `sql/accounting_impact.sql` to the
existing TMTH database before uploading the PHP update. The migration is additive
and can be rerun. Preserve the host's `includes/config.php` and uploaded assets.
For an installation missing GP and training, apply that module's migrations in
their documented order first. Do not import the development database dump.

Administrators open **Accounting** from the admin dashboard. In **Accountant
access**, grant an active regular user access using the ID from **Users**. The
accountant signs in with their existing password. Accountants prepare drafts,
view the ledger and export posted movements. Administrators verify the payment
or supporting document and post the draft. They can discard an incorrect draft
or reverse a posted entry with a reason. A reversal is recorded on the current
Bangladesh date and retains the posting. Reports use both transaction dates and
reversal dates.

Reconcile historical website donations individually using the source donation
ID and the actual payment receipt. Treat website status as intake status for
historical records because some methods were previously marked complete on
submission. Use the same verified donor account ID across receipts when a
donor has multiple website accounts. A source donation ID and a payment receipt
within a payment method can each be posted only once. Use the same provider
receipt when recording any offline contribution that could also have been
submitted online. Legacy donation administration remains available for records
that have not been linked to the ledger. Reverse a linked donation from
**Accounting** only after confirming the real-world refund or correction.

The homepage counts net posted donations and distinct donor accounts with active,
verified donations. Administrators record completed deliveries, services and
events in **Record a completed activity** using a unique evidence reference.
Completed projects come from campaigns with an explicit Completed status.
The homepage displays the earliest recorded dates where available. Missing
historical records require manual reconciliation before they contribute.

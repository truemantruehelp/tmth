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


## Financial help application tracking

Apply `sql/application_tracking.sql` to the existing TMTH database before
releasing this feature. New financial help applications receive a private,
one-time tracking code after submission. The applicant must save the code;
only its SHA-256 hash is stored by the website. Applicants can enter the code
on `track_application.php` to see an administrator-managed public status.
The lookup does not display names, phone numbers, addresses, application
documents, private case details, or staff notes. Existing applications do not
receive tracking codes automatically.

Administrators update the applicant-facing status from the Applications page.
Use only the predefined status choices; never put personal or case details in
public status labels. Lost codes cannot be recovered; applicants should contact
TMTH for assistance.

## New Applicants story workflow

Back up the production database and site before releasing this feature. Apply
`sql/new_applicant_stories.sql` to the existing TMTH database **before** copying
the new PHP files. The migration is additive and creates the story, media,
staff-permission and action-audit tables. Do not import a development database
dump. Preserve the hosting account's `includes/config.php` and existing uploads.

Administrators manage access from **Admin → Programme staff access**. Assign
**Applicant story staff** only to individually authorized, active TMTH accounts;
it is a separate permission from GP and training. Assigned story staff can
create and edit their own private drafts. Administrators review all stories,
approve or return them, complete the privacy review, and publish approved
stories with the applicant's separately recorded consent for the summary and
each selected media type. A withdrawal action unpublishes immediately and
disables public media delivery. Public pages show only approved, published
content.

### Hosting and media requirements

- Use PHP 8.0 or later, PDO MySQL, the PHP Fileinfo extension, and PHP GD.
  HTTPS is required for browser camera access.
- The default private media directory is
  `/home/tmthstor/tmth-applicant-media`, outside `public_html`. PHP must be
  able to create and write that directory. If the account's home path differs,
  set `TMTH_APPLICANT_MEDIA_DIR` to a writable directory outside the document
  root through the hosting PHP environment. Never place this folder under a
  public web directory.
- Set PHP upload limits to at least `upload_max_filesize=25M`,
  `post_max_size=64M`, `max_file_uploads=6`, `memory_limit=256M`, and
  `max_execution_time=120`. The application enforces 10 MB per photo, 25 MB
  per uploaded video, five photos per story, 24 megapixels per input image,
  1,600 pixels on the longest processed image edge, an 8 MB processed-video
  ceiling, and a 45-second maximum video duration.
- When an executable FFmpeg is available at a detected path, or configured
  with `TMTH_FFMPEG_BIN`, the server re-encodes clips to MP4/H.264/AAC, caps
  output at 8 MB, and rejects failed output. Without FFmpeg, an executable
  FFprobe (detected automatically or configured with `TMTH_FFPROBE_BIN`) and
  PHP `exec` are required to verify video duration and dimensions. In this
  fallback, only MP4/WebM clips up to 8 MB and 45 seconds at 640 × 640 or
  smaller are accepted; the server does not claim to have re-encoded them.
  Without either tool, use photos or ask the host to enable FFmpeg/FFprobe.
- The public media endpoint reads only safe generated filenames from the
  private directory, checks publication state on each request, sends
  `nosniff`, and disables caching so a withdrawal is reflected promptly.
  Images are resized and re-encoded as JPEG, which removes EXIF/GPS metadata.
- cPanel shared hosting may disable FFmpeg, PHP `exec`, custom PHP environment
  variables, or large request bodies. Check **MultiPHP INI Editor** for upload
  and memory settings. If the default home-directory path is not writable, ask
  the hosting provider for a private writable directory outside the document
  root. Do not work around this by making private media publicly accessible.

### Release steps

1. Back up the current site and database.
2. Import `sql/new_applicant_stories.sql` in cPanel **phpMyAdmin** against the
   existing TMTH database.
3. Pull the reviewed release into the existing document root and install the
   locked PHP dependencies if required:
   ```sh
   cd /home/tmthstor/public_html
   git pull --ff-only origin main
   composer install --no-dev --prefer-dist --optimize-autoloader
   ```
4. Confirm the private media directory is outside the document root and
   writable by PHP. Check the hosting PHP limits and test photo processing.
   If FFmpeg is installed, configure `TMTH_FFMPEG_BIN` when it is not at a
   detected path.
5. In the admin area, assign the new permission to approved staff. Create a
   private test draft and review the public page and withdrawal behavior before
   using real applicant media.

Applying the migration and updating the repository does not by itself deploy
files to the live website. Review and schedule the live release separately.


## Donor project spending and recipient reports

Apply `sql/donor_project_reports.sql` after `sql/accounting_impact.sql` has been applied. This additive migration adds administrator-curated public expense summaries and recipient consent records; it does not expose the private ledger notes or application record.

Donors sign in and open **Donation history → View spending report** for a project where their donation has been posted to the accounting ledger and has not been reversed. The report shows their verified donation total, project income and spending, administrator-published expense notes, and a proportional estimate of spending allocated to their donation. Project funds are pooled, so the allocated amount is an estimate rather than tracing of individual cash.

Administrators open **Donor audit reports** to publish or withdraw a summary for a posted project expense and to publish a recipient-approved profile. Record explicit consent for the profile and, separately, for sharing the recipient's full mobile number with donors. The full number is displayed unmasked only when that separate phone consent method and timestamp are recorded. Withdrawing consent removes the profile and number from donor reports. Never publish NID, address, payment references, private medical details, or private case notes.

Before release, back up the database, apply the migration in phpMyAdmin, and deploy the reviewed PHP files. This feature does not deploy itself or change live data until the migration and code are installed.

### Monthly donor ledger

Apply sql/monthly_statements.sql after sql/accounting_impact.sql. Configure the existing
TMTH SMTP service and PHPMailer. Administrators and accountants can open Accounting →
TMTH Accounts Statement for a private statement over any date range.

After reconciling a completed Bangladesh calendar month, an administrator opens
Accounting → Send monthly ledger to donors, reviews the preview and approves delivery.
Repeat once per month. The approved copy is frozen. It includes all posted movements
and reversals, numbered within the month, with no private ledger descriptions or IDs.
Balances reflect entries recorded in the ledger, which may differ from bank balances.

The recipient list includes active registered users with a valid email and at least
one unreversed posted donation across all months. Each distinct email gets a separate
message. Keep the browser open with JavaScript enabled. Resume queued deliveries from
the same month. Changed addresses and ineligible accounts are skipped. Check SMTP logs
before retrying failures. Interrupted requests marked sending require manual review
against SMTP logs to avoid duplicate delivery. Sent means accepted by the mailer.

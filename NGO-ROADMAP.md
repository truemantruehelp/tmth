# NGO Roadmap

Back up the site and database. Deploy the PHP files in their original folders and apply
sql/ngo_roadmap.sql to TMTH's MySQL database. PHP needs Fileinfo. Check upload_max_filesize
(2 MiB or higher), post_max_size (above 2 MiB), and MySQL max_allowed_packet (at least
8 MiB recommended). Run php scripts/test_ngo_roadmap.php.

Open Admin → NGO Roadmap. Begin with the current Narayanganj checklist. For each
item give the document a descriptive title, attach one redacted file, record the next
action, set a review date if needed and save. Repeat for more files. Reviewed requires
evidence. Not applicable needs a reason. Due dates reopen items on the dashboard
using Bangladesh time. No messages are sent and no applications are submitted.

All administrators can see every attachment. Files accumulate in the database and
its backups. There is no automatic deletion, malware scanning or application-level
encryption. Use trusted redacted documents only, restrict database access, protect
backups and arrange removal with your database administrator under your retention
policy. No documents are stored in public web folders.

After installation test with a redacted sample, verify the download, and confirm
that an unauthenticated browser cannot open the document link.

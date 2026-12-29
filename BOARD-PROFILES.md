# TMTH board profiles

Back up the database and site. Deploy the PHP files in their existing folders.
Run sql/board_committee.sql if the register is missing, then sql/board_profiles.sql
in the TMTH database. Both migrations create tables only if missing.
Run php scripts/test_board_profiles.php from the site root.

Sign in as an administrator. In Board Committee add or select a member and open
Personal profile. Use the legal name and actual appointment dates in the register.
Save partial profiles and review the checklist. Compare each application with
the issuing authority’s latest requirements. Record additional evidence and
unresolved items in Application requirements. Saving does not verify evidence.

Use Prepare a printable profile, choose authorized fields, then review the preview
before printing or saving a PDF. Inspect free text for confidential information.
Printouts include the name, role and dates even with all boxes cleared.
No public listing, automatic sharing or email changes are included.

All administrators can read these records. The database stores profile text
without application-level encryption. Restrict admin and database access,
protect backups, and clear personal fields when no longer needed. Keep original
documents in restricted storage and enter only internal file references.

# TMTH Mobile API v1

The API lives separately under `/api` in the TMTH repository and reuses the website's MySQL database, accounts, permissions, and workflow tables. It is intended to be the backend for future Android/iOS apps. Existing website pages continue to run independently. Base URL: `https://tmth.online/api/v1`.

## Deployment requirements

- PHP 8.1+ with PDO MySQL; HTTPS is required.
- Apply `api/sql/mobile_api.sql` to the same database used by the TMTH website.
- The API loads the website's `includes/config.php`; deploy it with the existing production configuration.
- Set `TMTH_API_RATE_SALT` to a long random value. Set `TMTH_API_ALLOWED_ORIGINS` to an exact comma-separated origin allowlist only if a browser client needs CORS. Native apps do not need CORS.
- Applicant-story uploads also require the existing private media directory, GD for photos, and FFmpeg/FFprobe if video compression is required.
- Do not put database passwords, SMTP credentials, chatbot provider keys, or other server secrets in a mobile app.
- Do not mark a donation as paid from the app. Submitted bKash/bank-transfer donations remain pending until staff verifies them.

## Authentication and permissions

Register/sign in using `POST /auth/register` and `POST /auth/login`. The API returns a random bearer token once; only its SHA-256 hash is stored. Send `Authorization: Bearer <token>`. Tokens expire after 30 days and `POST /auth/logout` revokes the current token. Login uses existing TMTH password hashes.

Staff routes check the same active account and programme/story/accounting assignments as the website. Administrator routes require the admin role. Clinical records are restricted to the assigned doctor and audited. Never treat a hidden mobile-app control as authorization; all access checks happen server-side.

## Endpoint inventory

All paths are relative to `/api/v1`. Mutating JSON routes accept `application/json`, except story media upload which accepts `multipart/form-data`.

### Public and account

| Method | Path | Access | Purpose |
|---|---|---|---|
| GET | `/health` | Public | API/database readiness |
| GET | `/site` | Public | Site name and description |
| GET | `/categories` | Public | Active categories |
| GET | `/campaigns`, `/campaigns/{id}` | Public | Active campaigns and details |
| GET | `/impact` | Public | Public impact totals |
| GET | `/doctors` | Public | Verified doctor directory |
| GET | `/new-applicants` | Public | Approved stories and public media |
| GET/POST | `/public-comments` | Public | Published comments; submit a comment for review |
| GET | `/research-publications` | Public | Published research |
| POST | `/research-submissions` | Public | Submit research for review |
| GET | `/training-certificates/{id}` | Public | Verify a training certificate |
| GET | `/doctor-service-certificates/{registration}` | Public | Verify doctor service certificates |
| POST | `/auth/register`, `/auth/login` | Public | Create a normal account or sign in |
| GET | `/auth/me`, `/staff/capabilities` | Bearer token | Current account and assigned capabilities |
| POST | `/auth/logout` | Bearer token | Revoke current token |
| PATCH | `/me/profile` | Bearer token | Update name, phone, and address |
| POST | `/applications` | Public | Submit financial assistance application |
| POST | `/program-requests` | Public | Submit GP or training request |
| POST | `/donations` | Public or signed-in | Record pending bKash/bank-transfer donation |
| GET | `/me/donations` | Bearer token | Own donation history |
| POST | `/chat/ask` | Public | Ask about public TMTH information |

### Doctor, trainer, story staff, and accountant

| Method | Path | Access | Purpose |
|---|---|---|---|
| GET/PATCH | `/program-requests`, `/program-requests/{id}` | Assigned GP/training staff | List, read, and update assigned programme requests |
| POST | `/gp/encounters` | Assigned GP staff | Save an identity-confirmed, consented consultation with safety details |
| GET | `/gp/patients/{patient_number}` | Assigned GP staff | View only the doctor’s own linked patient records |
| POST | `/training/reviews` | Assigned training staff | Save an idempotent application review |
| GET/POST | `/doctor/notices`, `/doctor/messages` | Assigned GP staff | Read notices and send a message to administrators |
| GET/POST | `/accounting/entries` | Accountant or admin | Read ledger and save a draft entry |
| PATCH | `/accounting/entries/{id}` | Accountant or admin | Post, reverse, or discard a draft through ledger rules |
| GET/POST | `/applicant-stories` | Story staff or admin | List permitted stories or create a private draft |
| PATCH | `/applicant-stories/{id}` | Owner story staff or admin | Edit draft and record/update consent |
| POST | `/applicant-stories/{id}/media` | Owner story staff or admin | Add a consented photo/video using multipart field `media` and `alt_text` |
| DELETE | `/applicant-stories/{id}/media/{media_id}` | Owner story staff or admin | Remove draft media |
| POST | `/applicant-stories/{id}/submit` | Owner story staff or admin | Submit a consented story for administrator review |

For media upload, use one file per request. The existing server-side processors resize/strip metadata from photos and validate/compress supported videos. Photos are limited to five per story and one video; existing private storage rules apply. Drafts and originals remain outside public pages.

### Administrator

| Method | Path | Purpose |
|---|---|---|
| GET | `/admin/dashboard` | Summary counts |
| GET/PATCH | `/admin/applications`, `/admin/applications/{id}` | Review assistance applications |
| GET/PATCH | `/admin/donations`, `/admin/donations/{id}` | Review payments, respecting reconciled ledger entries |
| GET/POST/PATCH | `/admin/campaigns`, `/admin/campaigns/{id}` | Manage campaign details |
| GET | `/admin/users` | List accounts |
| GET/POST | `/admin/program-staff` | List or grant GP, trainer, and applicant-story staff assignment |
| GET/POST | `/admin/board-members` | Read or add board members |
| GET | `/admin/funding-opportunities` | Read funding opportunities |
| GET/PATCH | `/admin/public-comments`, `/admin/public-comments/{id}` | Moderate comments |
| GET/PATCH | `/admin/research-submissions`, `/admin/research-submissions/{id}` | Review research |
| GET/PATCH | `/admin/site-settings` | Read/update site title and page SEO title/description |
| GET | `/admin/doctor-messages` | Read doctor messages |
| PATCH | `/admin/applicant-stories` | Approve, reject, archive, unpublish, or withdraw consent |

Staff assignment changes require the administrator's current password. Approval publishes only a submitted applicant story with recorded consent for its summary and every included public media type.

## Request examples

Register:
```json
{"name":"Example Person","email":"person@example.com","phone":"01712345678","password":"use-a-long-unique-password"}
```

Financial application:
```json
{"mobile":"01712345678","name":"Applicant name","age":35,"address":"District only","fund_purpose":"medical","story":"Describe the assistance requested.","urgent":false}
```

Donation:
```json
{"campaign_id":12,"amount":500,"donor_name":"Example Person","donor_email":"person@example.com","payment_method":"bikash","transaction_id":"TXN123"}
```

Applicant consent is explicit, never assumed. Example `PATCH /applicant-stories/{id}`:
```json
{"display_name":"TMTH applicant","summary":"Applicant-approved factual summary.","consent_recorded":true,"consent_method":"written","consent_summary_public":true,"consent_photos_public":true,"consent_video_public":false}
```

Each endpoint returns either `{"success":true,"data":{...}}` or `{"success":false,"error":{"code":"...","message":"..."}}`. Rate limits apply to protect the website and database.

## Coverage boundaries

This API is a separate mobile backend, not a rewrite of every legacy website screen. The current v1 does not yet expose OTP-based doctor enrollment/status, patient referral/certificate issuance, campaign image uploads, chatbot knowledge/provider-secret administration, user deletion, or all historical accounting/admin screens. Those flows must be added with their matching website validations and privacy rules before a mobile app can replace those pages. Financial-assistance document attachments are not accepted by the API; use the existing website form for documents.

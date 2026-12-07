# TMTH Mobile API v1

This is a separate PHP API project inside the TMTH repository. It uses the existing TMTH database and account table; the website pages continue to work unchanged. All routes return JSON under `/api/v1`.

## Deployment requirements

- PHP 8.1+ with PDO MySQL and HTTPS.
- Apply `api/sql/mobile_api.sql` to the same database used by TMTH.
- Configure `TMTH_API_ALLOWED_ORIGINS` as a comma-separated exact-origin allowlist only if a browser-based client needs cross-origin calls. Native Android/iOS clients do not require CORS.
- Configure a random `TMTH_API_RATE_SALT` value in the hosting environment.
- Do not expose database credentials, bearer tokens, application data, or provider keys in a mobile app.
- Do not configure a card/mobile-money payment as completed from the app. API-created donations stay pending until TMTH staff verifies the payment.

The API loads the site's existing `includes/config.php`; deploy the same production configuration already used by the website.

## Authentication

Register or sign in to receive a 256-bit bearer token. The raw token is returned once and only its SHA-256 hash is saved in the database. Send it as `Authorization: Bearer <token>`. Tokens expire after 30 days. Logout revokes the current token. Passwords are verified with the same `password_hash` values used by the website.

## Routes

| Method | Path | Access | Purpose |
|---|---|---|---|
| GET | `/health` | Public | API and database readiness |
| GET | `/site` | Public | Public site name and description |
| GET | `/categories` | Public | Active categories |
| GET | `/campaigns` | Public | Active campaigns; accepts `limit` and `offset` |
| GET | `/campaigns/{id}` | Public | Active or completed campaign |
| GET | `/doctors` | Public | Verified public doctor directory fields |
| GET | `/new-applicants` | Public | Approved stories and approved media URLs |
| POST | `/auth/register` | Public | Create a normal user account |
| POST | `/auth/login` | Public | Sign in by email or phone |
| GET | `/auth/me` | Bearer token | Current account profile |
| POST | `/auth/logout` | Bearer token | Revoke current bearer token |
| POST | `/applications` | Public | Submit a financial assistance application |
| POST | `/program-requests` | Public | Submit a GP or training application |
| POST | `/donations` | Public or bearer token | Record a pending bKash/bank transfer donation |
| GET | `/me/donations` | Bearer token | View only the signed-in account's donation history |
| POST | `/chat/ask` | Public | Ask a public-information question |

## JSON examples

Register:
```json
{"name":"Example Person","email":"person@example.com","phone":"01712345678","password":"use-a-long-unique-password"}
```

Login:
```json
{"login":"person@example.com","password":"use-a-long-unique-password","device_name":"TMTH Android"}
```

Financial application:
```json
{"mobile":"01712345678","name":"Applicant name","age":35,"address":"District only","fund_purpose":"medical","story":"Describe the assistance requested.","urgent":false}
```

Training request:
```json
{"program":"training","applicant_name":"Example Person","phone":"01712345678","email":"person@example.com","locality":"Narayanganj","education":"HSC","experience":"beginner","availability":"Weekends","motivation":"I want to learn a trade."}
```

Donation:
```json
{"campaign_id":12,"amount":500,"donor_name":"Example Person","donor_email":"person@example.com","payment_method":"bikash","transaction_id":"TXN123"}
```

All mutating endpoints accept JSON only and are rate limited. Financial help attachments are not accepted by this first API version; the existing website form remains available for applicants who need to attach documents. Do not send NID numbers, private medical details, or bank credentials to chatbot endpoints.

## Response format

Success: `{"success":true,"data":{...}}`

Error: `{"success":false,"error":{"code":"...","message":"..."}}`

This API intentionally does not include staff/admin mutation routes or doctor/patient medical-record routes in v1. Those require a separate role and privacy review before the mobile app can use them.

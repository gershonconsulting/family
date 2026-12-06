# Installation and operations — attia.net

For the hosting operator. The owner should not need to use a terminal or move files.

## Architecture

Browser → HTTPS/Apache → `public/index.php` → private PHP modules → MySQL.
Google OAuth handles verified identity; People API reads contacts only on request. A private cron process drains an email outbox through Resend. No Node server, paid VPS or frontend build is required on the host.

PHP 8.2+ requires PDO MySQL, mbstring, curl, iconv and sessions. Local tests additionally use PDO SQLite. Enable Apache rewrite rules. Configure secure session storage outside the document root. Use one mail worker host; its file lock does not coordinate multiple servers.

## Provision

1. Confirm the existing account/provider and domain ownership. The older HostPapa/Hostinger and redirect notes are unverified history. Preserve existing MX/TXT records.
2. Use a private staging database first. Create a least-privilege MySQL user. Point the virtual host document root to `<application>/public`, never `<application>`. Put `app/` and `bin/` beside `public/`, not inside it. The included deny files are defense in depth.
3. Put configuration in `<application>/.env`, readable only by the account. Use `.env.example` as the key list; keep the real file and all private CSVs outside version control and the web root. `APP_ENV=production`, canonical HTTPS `APP_URL`, a MySQL DSN, credentials and a private writable `PRIVATE_DIR` are mandatory in production. Process environment values take precedence over the file.
4. Run `php bin/setup.php` as the hosting operator to create the initial schema. This is an additive first-install schema, not a versioned upgrade system; snapshot the database before future schema changes.
5. Review the original MyHeritage columns privately. For an initial empty database, reserve the owner by setting `BOOTSTRAP_ADMIN_EMAIL` and running `php bin/provision-admin.php /private/family.csv PERSON_ID`. This imports the reviewed full tree and reserves the administrator email. The first Google sign-in with that verified address binds its Google identity. The bootstrap refuses any database with existing members.
6. For later additions, an administrator can use Import family: upload, preview and confirm. Imports reject duplicate IDs, missing references, ancestry cycles and invalid dates. Duplicate names remain separate after explicit acknowledgement. They do not silently merge records.

## Google setup

Create or select the owner's Google Cloud project. Enable People API. Configure OAuth branding, authorized domain, privacy policy/support information and test users or production verification as required by Google. Contacts read access is optional and may require Google's verification; do not assume it works for all external users before that process is complete.

Create a Web application OAuth client. Set the exact authorized redirect URI to `https://attia.net/auth/callback` (use a distinct URI/client for staging). Store `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` outside the web root. The implementation requests `openid email profile`; optional Contacts consent additionally requests `https://www.googleapis.com/auth/contacts.readonly`. Server-side code exchange uses state, a ten-minute deadline and PKCE. Access tokens are kept only in server sessions, not in browser storage or database records.

Existing members sign in directly. New members require a valid invitation and the exact verified Google email that was invited. The fragment token is submitted by the page and removed from browser history. It is never written into normal URL access logs. Acceptance is single-use and transactional. Decline suppresses future invitations to that email.

## Email setup

Verify a sender domain in the owner's Resend account; configure SPF and DKIM and review DMARC with the operator. Set `MAIL_TRANSPORT=resend`, `RESEND_API_KEY` and a verified `MAIL_FROM`. Use the provider's test recipient facilities before inviting real relatives. The application sends only individually reviewed family invitations, not campaigns.

Schedule `php /absolute/application/bin/send-mail.php` every minute in the hosting control panel. The worker locks a private file, handles at most 20 messages, spaces provider calls, uses one stable idempotency key per job, retries transient errors at increasing intervals and stops after six attempts or a 20-hour window. Provider acceptance is recorded as `sent`; it does not claim delivery to an inbox. The UI displays `failed` when the worker has permanently failed. Monitor provider bounce/complaint reports and add affected emails to the private `suppressions` table. Automated delivery webhooks are future work. Do not launch a large batch before this manual monitoring is assigned.

Review expired/failed invitations with the family owner. There is no public resend endpoint. Reissue requires an operator to invalidate the old invitation and queue a new one with a new token and outbox identity; do not retry a different payload with an old idempotency key.

## Deployment

The existing workflow remains manual. It packages only `public/`, `app/` and `bin/`; `.env`, private data and docs are excluded. `FTP_REMOTE_DIR` must point to the application directory **above** its `public/` document root. Check this carefully when migrating from the old scaffold, which uploaded only `public/`.

Use the four existing GitHub deployment secrets (`FTP_HOST`, `FTP_USER`, `FTP_PASSWORD`, `FTP_REMOTE_DIR`) through the host/GitHub settings. Prefer FTPS if supported and verify the account's transport settings. Do not run the deployment workflow until the target directory, document root and secrets are verified. Public code may be stored in GitHub; actual family records never belong there. Keep the requested repository private before attaching any sensitive artifacts.

## Validation and rollback

Before publication: run the application's CI checks, then validate MySQL on staging. Exercise two Google accounts, optional Contacts permission and refusal, contact ambiguity, a real invitation/acceptance, mismatched email, decline, profile permissions, simultaneous edits, CSV preview and an actual provider failure. Verify `https://attia.net/health`; it reports application version, not database or email readiness. Check that `.env`, `app/`, `bin/`, private CSVs and backups cannot be retrieved over HTTP.

Configure encrypted nightly database backups outside the web root, with retention chosen by the owner. Test restoration into an isolated database before the first real import. Include relationships, members, invitations, outbox, suppression and audit tables. Backups contain personal records and bearer tokens in unsent outbox payloads; protect them accordingly. Restore from backup, then replay queued email only after checking provider idempotency and sent state. Roll back code by deploying a previous reviewed revision; do not roll back the database over newer family edits without operator review.

## Local review (operator only)

With PHP available, set `APP_ENV=demo`, use a private SQLite DSN, initialize with `php bin/setup.php --demo`, then serve `public/` through `public/index.php`. The demo login is available only in explicit demo mode and from loopback. It uses fictional people and blocks email sending and CSV import. Never set demo mode on production. Tests run through `php tests/run.php` and `node tests/api.mjs`; the latter starts an isolated loopback server and disposable SQLite database.

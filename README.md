Current hosted status: [familytree.attia.net](https://familytree.attia.net/) has email/password login and administrator-approved family membership. See [hosting status](docs/HOSTED_REVIEW.md) for verification and first-account setup. Earlier PHP and deployment notes below are historical.

# attia.net · Our family, connected

A private collaborative genealogy **web application**, with a clean white-and-blue desktop interface. Relatives are invited by email to an existing place in the tree; they sign in with Google and help complete their branch.

## What works

- Interactive tree: pan, zoom, person selection, details and family connections.
- Directory and search, profile editing, new relatives and attributed changes.
- Server-enforced permissions for self, siblings and own descendants; access requests for other profiles.
- Google OAuth and optional Google Contacts matching, with review before sending.
- Personalized email invitations, one-time acceptance, expiry, decline and suppression.
- Persistent email queue, provider idempotency and bounded retry worker.
- CSV validation/preview/import and first-administrator provisioning.

## Actual status

Update 2026-12-07: a private hosted review release is published at [the temporary Family Tree URL](https://family-tree-olivier-attia.gershon-cons-3891.chatgpt.site). The requested `familytree.attia.net` hostname is attached and awaits DNS validation. See [hosted review status](docs/HOSTED_REVIEW.md) for exact access, functionality and verification limits. The older deployment notes below describe the earlier PHP/local build.

Update 2026-12-07: the separate family-source collection has been located and prepared for the application. See [the consolidated archive](docs/SOURCED_ARCHIVE.md) for sourced records, original PDFs, review screens and the optional private database connection. The older missing-data notes below describe the December 5 build, before that newer collection was located.

Application code is implemented and locally tested. **It is not deployed to attia.net.** Google credentials, email service, hosting configuration and the actual family CSV are still required for real onboarding. A live service integration is not claimed merely because its code exists.

The repository was public when inspected. No private family records, real addresses or credentials have been added. The local demonstration contains twelve entirely fictional relatives. The earlier conversation's claimed 350-person CSV and complete design files were not attached to this task and were not found by the focused Drive search.

## Architecture

PHP 8.2+ / PDO / MySQL on the established shared-hosting route; plain browser JavaScript and CSS, no frontend build step. SQLite is available for isolated tests and local review. There are no Composer or npm dependencies. Google and Resend are called server-side through HTTPS.

```
public/             Apache document root and browser assets
app/                private PHP modules and initial schema
bin/                private setup, admin bootstrap and mail worker
tests/              domain and HTTP integration checks
docs/               implementation details and operator installation guide
```

Only `public/` is web-accessible. Configuration, CSVs, databases and backups stay outside the web root and out of Git. The existing manual deployment workflow now packages the private modules beside `public/`; its target must be the application directory above the web document root.

## Review and install

See [implementation and verification](docs/IMPLEMENTATION.md), [installation and operations](docs/INSTALLATION.md), and [deployment runbook](docs/RUNBOOK_attia-net.md). The [historical feature list](docs/PHASE-1-SPEC.md) retains tentative items; implementation status is recorded separately.

Operators can run `php tests/run.php` and `node tests/api.mjs`. The latter starts its own disposable local database and server. Local demo mode requires explicit `APP_ENV=demo`, initialization through `bin/setup.php --demo`, and a loopback PHP server serving `public/` through its front controller. Real invitation sending is disabled in demo mode.

**Validation:** 23 domain checks and 17 HTTP checks passed, plus PHP/JavaScript syntax checks and browser verification of the desktop tree, profile save and contact review. MySQL execution, Google authorization and actual email delivery require staging verification before launch.

Photos, GEDCOM, DNA, chat, documents and native mobile apps remain deferred. Google sign-in is the selected authentication method; the earlier email-code alternative is not simultaneously implemented.

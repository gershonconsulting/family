# Consolidated family archive

## Working model

The PHP application can now present the separate source-based database already created for the family. It keeps identities, assertions, source documents and contributor attribution separate. A person or relationship can have several supporting documents; importing a second document does not overwrite an earlier assertion.

The initial prepared collection contains 66 distinct source-derived people, 543 proposed assertions and four original PDFs. Two vector ancestor charts were extracted and checked against their visible layout, including 12 shared identities and 76 source-specific parent assertions. The two broader charts remain preserved originals with explicit extraction/reconciliation notices. This is not a claim that every person in all four PDFs has been transcribed. Imported assertions are **proposed**, not certified family facts.

Actual family records, PDF files, extracted text, snapshots, private configuration and access tokens are all under the ignored `data/` directory or the owner's private database. They must never be committed to this public repository.

## Application routes

- `Sources`: document metadata, contributor, original PDF and sourced people.
- `Review evidence`: source discrepancies and person-by-person proposed assertions.
- `View facts & sources`: each assertion, original wording, page reference, alternatives and review state.
- Tree scope: close family around the selected person, or the whole consolidated collection; fit-to-view support.
- Sourced edit: creates a new assertion with an explicit source, preserves older assertions, and checks the profile revision before saving.
- Review actions: confirm or mark disputed. A review is attributed and recorded separately. Disputed parent assertions are excluded from the projected graph.

The review application intentionally does not send invitations, sync contacts, import arbitrary CSVs or grant branch permissions from unverified pedigree data. Those features in the earlier demonstration remain separate until real account provisioning is completed. No invitation email has been sent.

## Private local review

The local owner review uses `APP_ENV=review`, `FAMILY_ARCHIVE=1`, a separate private SQLite session/member database and a random owner review link. Owner access is allowed only on loopback and only when its link token matches private configuration. Browser sessions still use CSRF protection, HttpOnly cookies, no-store responses and authenticated PDF routes. The configuration file is selected by `FAMILY_CONFIG_FILE`; demo and test databases are separate.

Without a private database connection, the application uses an explicit read-only snapshot and disables edits/reviews. The original PDFs are served only after owner sign-in and only through an allowlisted source ID with canonical path validation; the private directory is never served statically.

## Live database connection

`supabase/family-bridge/` contains the optional server-to-server adapter and database checks. It is not a public anonymous data API. Platform JWT verification stays enabled, and an additional randomly generated, hashed, expiring and revocable application token is required. Source access is scoped to one tree. The private key must stay on the PHP server, never in browser JavaScript or Git.

Deploying the backend and creating its persistent private connection require explicit owner authorization. The owner approved importing the records into the connected Family Tree project; approval for the live application credential and backend deployment is a separate gate. Until granted, no credential or deployed backend should be claimed as working.

Configuration keys: `FAMILY_ARCHIVE`, `FAMILY_BRIDGE_URL`, `FAMILY_BRIDGE_KEY`, `FAMILY_PLATFORM_JWT`, `FAMILY_OWNER_PERSON_ID`, `PRIVATE_DIR`, `LOCAL_REVIEW_TOKEN`. The local review configuration belongs in a private file, not `.env.example` with real values. The scoped credential should be rotated or revoked when the local review ends. The platform's legacy JWT compatibility also needs review before the end of 2026; do not expose a service-role key to the PHP browser client.

## Validation

23 existing domain checks, 17 original HTTP checks and 12 archive projection checks pass locally. Nine additional checks against the private prepared collection verify owner sign-in, data counts, sources, authenticated PDFs, evidence, review state, private-file exclusion and disabled invitations. UI automation was unavailable during the new archive verification because the browser-control runtime could not initialize; no new visual browser validation is claimed.

External launch, real family accounts, invitation sending, full transcription of the wider charts and final resolution of conflicting sources remain separate work.

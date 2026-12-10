# Hosted Family Tree

Live address: https://familytree.attia.net/

The login page is reachable without ChatGPT sign-in, as explicitly authorized
by the owner. Family records are protected by Supabase email/password accounts,
verified email ownership, membership linked to an existing tree person, and
administrator approval. Unknown, pending, denied and revoked accounts cannot
read family data. Administrator decisions are audited. User metadata never
grants membership or an administrator role.

The registered owner must create a password and confirm the email before first
sign-in. After sign-in, Family access provides email registration, pending
requests, approval, decline and revocation. Only the owner's address has been
registered. Contact matching with Google Contacts is the next requested feature;
it is not implemented or used to grant access automatically.

The tree, directory, sources and evidence remain read-only. Original PDFs remain
in the private local archive. Source records and credentials are not bundled in
this repository or the Worker build.

Account reads use the visitor's Supabase JWT and database row-level policies.
The earlier missing Sites connector is no longer needed. The optional separate
family-read backend uses a tree-scoped, revocable 30-day secret for server-only
connection diagnostics. Password-account access does not depend on that grant.

Production settings: FAMILY_SUPABASE_PROJECT, FAMILY_TREE_ID,
FAMILY_OWNER_PERSON_ID, FAMILY_PUBLISHABLE_KEY, FAMILY_PASSWORD_AUTH=true.
FAMILY_READ_TOKEN is a server secret. Never enable the historical private-only
FAMILY_PASSWORD_AUTH=false compatibility mode on a public login page.

Build: node scripts/build.mjs. Checks: node tests/worker.test.mjs and
node tests/accounts.test.mjs. The main repository also runs
tests/read-backend.mjs. PostgreSQL authorization tests were run transactionally
on the live project with all fixture users and changes rolled back.

Verified: real database reads through the deployed custom domain, unauthorized
API denials, email-confirmation requirement, and membership approval/revocation
at the database layer. The first real account confirmation and interactive
browser rendering are not claimed tested. Browser control could not initialize.

# Private read-only connection

Prepared to repair the published Site's missing request-scoped connector binding.
Activation requires the owner's approval for the separate read credential.
No credential has been created as part of preparing these files.

The function accepts only POST with an empty JSON object and a random 256-bit
bearer credential. PostgreSQL stores only its SHA-256 hash, the authorized tree,
expiry (at most 30 days), and optional revocation. Invalid, expired and revoked
credentials cannot read. The fixed RPC returns one collection and has no writes.
It omits contributor contact details. Anonymous and ordinary authenticated roles
cannot read the credential table or execute the RPC.

Supabase's internal database key remains inside the Edge Function environment.
Only the narrower read credential is stored as FAMILY_READ_TOKEN in the Site's
server secrets. It never belongs in source, browser assets, logs, shell arguments
or local configuration files. Existing Sites owner-only access, visitor identity,
same-origin checks, CSRF, and no-store responses remain in place.

After approval: apply schema.sql, deploy index.ts and handler.mjs as family-read
with gateway JWT verification disabled (the handler validates its own credential),
create one 30-day grant, set the Site secret and publish its matching source build.
Verify unauthorized reads, a real authorized database read and the published
credential-protected /api/connection-check. That diagnostic returns counts only.
Interactive sign-in and rendering must be reported separately from this test.

Revoke immediately by setting revoked_at on the specific grant. Renewal requires
a new credential and Site secret update before expiry. This is an interim repair;
individual family email/password accounts remain separate unfinished work.

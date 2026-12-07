# Hosted Family Tree review — 2026-12-07

The existing Family Tree Sites project now has its first published application.

- Temporary URL: https://family-tree-olivier-attia.gershon-cons-3891.chatgpt.site
- Requested hostname: familytree.attia.net
- Access: the existing custom owner-only audience is preserved. No external users were added.
- State: source-aware review only. Individual family email/password accounts, editing, invitations and hosted original PDF downloads are not enabled by this publication.

The application reuses the earlier tree/directory/evidence UI. `hosting/sites/`
contains a hosting-compatible Worker implementation; the separate PHP version
remains available for conventional hosting. The live build was published from
the Site's own source repository and contains no family records, private PDFs,
database snapshots or long-lived credentials.

Live reads use the current visitor's declared Supabase connector and consent,
through a fixed server-owned SELECT against the configured family collection.
Authentication comes from the preserved Sites audience. Missing identity,
cross-origin requests, missing CSRF token, connector errors and mutations fail
closed. Results are private/no-store. A fixture test validates these boundaries;
the owner must complete any hosted connection consent before real reads can
be verified. Local fixtures and publication do not prove hosted provider access.

Nineteen hosted Worker checks pass. The publication tool confirmed success and
the Site readback confirmed the owner-only audience. Browser-control tooling
could not initialize in this chat, so no new interactive visual verification or
hosted Supabase read is claimed. The source archive remains available privately
on the local computer and in the already approved Supabase collection.

## Domain activation

The custom hostname has been attached to this Site. Native hosting returned a
CNAME target and two TXT ownership/validation records. These have been supplied
to the owner for Cloudflare entry; DNS and certificate activation remain pending
until the records are visible and refresh_custom_domain_status reports active.
Keep existing main-domain redirect and mail records intact. Use a fresh public
resolver for validation: the computer's default resolver temporarily retained
the old Tierra nameservers after public delegation had moved to Cloudflare.

## Maintaining the source

The Site's source checkout and archive are ignored task artifacts under
`hosted-family/` and `data/`. The copy in `hosting/sites/` is the reviewable GitHub
source. Make future hosted changes through the retained Site source project and
the documented Sites save/build/deploy workflow; synchronize this GitHub copy.

Runtime settings: FAMILY_SUPABASE_PROJECT, FAMILY_TREE_ID,
FAMILY_OWNER_PERSON_ID. Connector authorization is per-request, never supplied
from browser headers or a copied provider service key.

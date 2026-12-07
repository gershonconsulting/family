# Family Tree · private hosted review

Hosting-compatible version of the source-aware family application in
https://github.com/gershonconsulting/family.

The existing Sites owner-only audience is preserved. Data is read live through
the signed-in owner's connected Supabase account, with request-scoped consent.
No service-role key, long-lived database credential, family snapshot or private
PDF is bundled into this source or deployment. No mutations are implemented.

Current release supports the tree, directory/search, sources, assertion evidence
and discrepancy review. Original PDFs remain in the local private archive.
The individual family email/password account flow and attributed editing remain
to be completed before inviting relatives. Sites sign-in protects this first
owner-only release; it is not described as the requested family password flow.

Environment keys: FAMILY_SUPABASE_PROJECT, FAMILY_TREE_ID,
FAMILY_OWNER_PERSON_ID. Values select the existing private family collection;
the runtime supplies per-request connector authorization.

Build: `node scripts/build.mjs`. Test: `node tests/worker.test.mjs`.

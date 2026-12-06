# RUNBOOK — attia.net

The current operator guide is [INSTALLATION.md](INSTALLATION.md). It covers architecture, hosting configuration, first administrator, Google consent, email queue, deployment, backup, restore and validation.

## Current state — 2026-12-05

- Application replaces the placeholder; code and isolated tests are implemented.
- Repository visibility was observed as **public**. Keep personal records and credentials out of Git.
- No actual genealogy CSV was supplied or found in the focused Drive search. Example people are fictional.
- No hosting, DNS or credentials have been configured by this change. Production is not launched.
- The previous handoff mentions both a Hostinger default and an attia.net redirect issue. These are historical notes, not current verified domain/hosting facts. The owner's pasted history also mentions HostPapa. Confirm the actual account before deploying.
- Existing deployment stays manual until secrets and the application directory are verified. It must now deploy `app/`, `bin/` and `public/` together, with the web root pointing only to `public/`.

## Incident starting points

| Symptom | Check |
| --- | --- |
| No sign-in | Exact Google redirect URI, OAuth status, server session storage and client configuration |
| Profile edit refused | Actual sibling/descendant relationship or explicit grant; do not bypass the server rule |
| Conflicting edit | Refresh the profile, review the newer change, then save deliberately |
| Invite never arrives | Outbox status, cron worker, private lock permissions, provider acceptance and sender DNS |
| Contact permission refused | Reconnect the same Google account; manual email invitations remain available |
| Import rejected | Source IDs, parent IDs, date format, duplicate IDs and ancestry cycles |
| Server error | Private PHP log; the browser intentionally receives no database/credential details |

Before touching production data, restore the backup into staging and document the outcome. See [implementation limits](IMPLEMENTATION.md) for work that is intentionally not claimed as complete.

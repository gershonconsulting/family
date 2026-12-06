# Attia Family — implementation handoff

## Delivered

This replaces the placeholder with an operational PHP application, without a JavaScript build step or Composer dependencies. The established PHP/MySQL hosting route is retained. SQLite is supported for isolated tests and a fictional local demonstration.

- Private, invitation-only Google sign-in. A verified Google email must match the invitation; a name match never creates an identity or permission.
- Optional, separate Google Contacts consent; paginated People API import; name and birth-surname suggestions; explicit review before invitations. Unmatched contacts are not stored. Access tokens remain in the server session for at most an hour; no refresh token is stored.
- Personal email invitations with HTML and plain text, a 30-day expiry, single-use acceptance, decline and suppression. A durable outbox and cron worker send through Resend with idempotency keys, bounded retries and no secrets in logs.
- Interactive desktop tree with pan, zoom, selection, profile sidebar, family directory and search by names, dates and places. Narrow windows retain a stacked profile panel.
- Create a child, sibling or partner; edit names, Hebrew/birth surnames, dates, places and notes. Attribution and optimistic concurrency prevent silent overwrites.
- Server-enforced editing of self, actual siblings and own descendants. Partnership or being in the same generation does not grant editing. Other profiles are read-only. Individual edit requests are approved by administrators; ordinary edit grants cannot delegate themselves.
- Invitation status, request status, recent changes, administrator member list and CSV preview/transactional import.
- CLI initialization, private CSV bootstrap for the first administrator, mail queue worker, CI checks and updated deployment package.

## Deliberate limits

The initial source CSV and the prior claimed mockups/specifications were not supplied with this task. Only the pasted conversation was attached. The tree currently demonstrated is entirely fictional; it is not the owner's family tree. No real contact information has been collected and no email has been sent.

No deployment, DNS changes or Google/Resend setup have been performed. These require the host and application credentials. Repository visibility was observed as public; code contains no actual family records. Domain and hosting claims in older handoffs are historical and require verification.

The actual MyHeritage headers must be checked against `parseCsv` before the first import. Some People List exports contain names but no parent identifiers; relationships cannot be inferred from those names. Such an export needs a relationship-enriched CSV. Ambiguous dates are rejected rather than guessed. Import flags duplicate names without merging them. Existing IDs are never overwritten.

Email invitations require a Google account for the exact invited address. Passwordless email codes are an earlier alternative, not implemented alongside the subsequently selected Google flow. Accepted and declined invitations are tracked; email opens are intentionally not tracked. Failed deliveries remain visible in outbox; provider delivery, bounce and complaint webhook automation is not implemented. Administrators must review provider logs and maintain suppression records before broad invitation campaigns. The invitation queue supports initial sends; expired/failed invitations currently need operator reissue after review, not an end-user resend button.

No photo library, documents, GEDCOM, DNA, chat, payments, native mobile app, or branch-wide delegated management is included. Existing scaffold's speculative source citations, computed cousin degrees and duplicate merge were not silently added to the approved core scope. Profile deletion and reparenting are deferred to an audited administration flow, to avoid destructive changes to genealogy.

## Files

`public/`: front controller, document shell and assets. `app/`: configuration, PDO access, permissions, OAuth, import, invitations and schema. `bin/`: private CLI operations. `tests/`: in-memory domain tests and isolated HTTP integration tests. `docs/`: deployment and handoff.

## Verification

PHP syntax and JavaScript syntax checked. 23 domain checks and 17 HTTP integration checks passed using PHP 8.4.28 and Node 24 on Windows. CI additionally targets PHP 8.2 on Linux. Browser checks: sign-in to fictional demo, desktop tree/profile, profile save and suggested contacts. Google OAuth, real People API calls, Resend delivery, MySQL execution and hosting have not been exercised without configured accounts/services.

## Official integration references

- [Google OAuth server flow](https://developers.google.com/identity/protocols/oauth2/web-server)
- [Google People connections and pagination](https://developers.google.com/people/api/rest/v1/people.connections/list)
- [Resend send email API](https://resend.com/docs/api-reference/emails/send-email)

## Acceptance before real launch

Verify a private host document root, HTTPS, Google consent configuration, People API permission and exact redirect URI. Import the actual CSV in a staging database. Test each family identity and branch rule with the owner, especially blended families. Exercise two real test accounts, invitation decline, provider failure and restore from backup. Ensure emails are linked to the right individuals before enabling wider invitations.

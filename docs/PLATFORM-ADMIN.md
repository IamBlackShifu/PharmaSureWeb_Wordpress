# Platform administration

Sign in with the existing WordPress network super-admin account, then open:

https://pharmasure.wasmer.app/wp-admin/network/admin.php?page=pharmasure-admin

The shared navigation includes Overview, Tenants, Licensing and Provision pharmacy. Licensing shows the tenant, plan, effective status, expiry, grace deadline and active membership count. Dates are UTC.

## Business operations

Overview prioritises licence access failures, renewals due within 30 days, incomplete onboarding, missing operational setup and 14 days without recorded operational activity. Review links open the relevant pharmacy or licence controls. Signals clear when their underlying condition is resolved; this release does not send emails or offer task assignment.

The tenant directory supports search by pharmacy, URL, owner or plan, and a health filter. It shows assigned accounts, distinct operational audit actors in the last 30 days, last recorded successful operational audit activity, and onboarding milestones (owner assigned, stock received, first sale). These are aggregate adoption signals, not a service uptime monitor or login tracker. Missing tables are flagged as unavailable rather than interpreted as zero usage.

## Licence changes

Enterprise terms are available under **Move / renew Enterprise term**: monthly (1 calendar month), quarterly (3), half-yearly (6) and yearly (12). This action is preselected for trial and recognised paid Enterprise licences. Trials graduate from today in UTC, with the pharmacy status moving from trial to active. Paid renewals start after the current unexpired term; expired licences start today. Calendar anniversaries clamp to the final day of short months, with coverage ending at 23:59:59 UTC on the day before the next anniversary. The preview shows exact dates. Existing modules and limits are retained.

The selected paid plan is added to the pharmacy's catalogue only when confirmed. The plan, licence, pharmacy lifecycle and audit commit together. No trial is automatically converted. Plan terms do not create prices, invoices or payment collections.

A manually renewed licence still using the Enterprise trial catalogue plan also uses graduation dates from today. Only recognised paid Enterprise catalogue plans carry unused paid time into the next term.

Choose a pharmacy under Licensing, then issue its first licence, renew, change its plan/modules/quotas, suspend, or reactivate. Package changes require an active plan on that pharmacy site and explicit selection of modules and all nine limits. Renewals preserve the package. Suspended, revoked and cancelled licences require explicit reactivation.

Every change requires a business reason, preview and confirmation. Confirmation is tied to the administrator, pharmacy, current licence/package and proposed values for 15 minutes. Concurrent changes and modified proposals require another preview. Changes take effect immediately; expiry uses the end of the selected YYYY-MM-DD date in UTC. Licensing does not record invoices or payments.

The licence and before/after audit record commit in one transaction. Failure to save the audit rolls back the licence and its grants. Changes lock the tenant and licence rows, clear the pharmacy's online licence cache and restore site context. History shows the last 20 changes with actor, UTC date and reason. A suspended or otherwise inactive newest licence cannot fall back to an older active licence. Previously issued offline tokens remain subject to their existing signed expiry.

Production verification reads live data using a database-enforced read-only session; it does not renew, suspend or otherwise change customer licences. Write paths are exercised with isolated transaction-boundary fixtures in `scripts/test-platform-operations.php`.

Platform views aggregate pharmacy tables across the current network. Tenant IDs are scoped by site, and the pharmacy's operational records take precedence over its root directory copy. This ensures Greenwood's active site and licence are shown consistently with its workspace.

The root `/app/` entry and default login destination send super-admins to platform administration. Explicit pharmacy URLs retain their tenant context. The pharmacy workspace includes a Platform admin link for network super-admins. Pharmacy owners and other staff do not receive network administration access.

Verification uses the packaged WordPress runtime and existing live accounts with a database-enforced read-only connection. Run `node scripts/verify-wasmer-workspaces.cjs --platform --save`; sanitized evidence is in `artifacts/platform-admin-verification.json`. It checks all four page registrations and rendered views, licence/grace data, login routing, explicit tenant scope and owner access denial. Credentials are held in memory and never written to the artifacts.

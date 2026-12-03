# Operations and data pass – plan

Goal: run every write operation in the app (345 POST/PUT/PATCH/DELETE routes, plus scheduled jobs and Stripe events) as each role that might try it. For every run, record exactly which database tables it adds to, changes or removes from, and check that this is right.

## How each operation is tested

- PHPUnit HTTP tests against the isolated database `resisquare_qa_suite`, never the dev database. Each test is rolled back afterwards.
- `tests/Concerns/RecordsDataChanges.php` snapshots every table before and after the operation and reports `+N` added, `~N` changed and `-N` removed, per table. Time is frozen for each operation, so only rows written by that operation count.
- Each operation is run by the role that should be allowed to do it, and by roles that should be refused. A refused operation must change nothing.
- Once a data change has been checked, the test pins it exactly. A later code change that touches an extra table, or stops touching one, then fails the test.
- Raw results go to `storage/logs/ops-data/partN.jsonl`, and each part has a written report in `docs/qa/ops-data-partN-*.md`.

## Roles

Guest · landlord owner · landlord team member (staff / property manager) · agent · tenant · contractor · Super Admin.

## Parts

| Part | Area | Main routes | Status |
|---|---|---|---|
| 1 | Sign-up, sign-in, password reset, landlord onboarding, account switching, public form, system routes | `register*`, `login`, `logout`, `password/*`, `admin/onboarding/*`, `admin/switch-account`, `admin/leave-account-login`, `form/*`, `migrate`, `admin/env_key_update`, `admin/test/smtp` | Done |
| 2 | Properties, owners and owner groups, documents, notes, uploads | `admin/properties`, `admin/owner-groups`, `admin/documents`, `admin/notes`, `aiz-uploader`, `admin/upload-note-image` | Done |
| 3 | Tenancies, offers, portal access, tenant portal | `admin/tenancies`, `admin/offers`, `admin/portal`, `admin/portal-access`, tenant routes | Done |
| 4 | Rent and money: rent invoices, sale invoices, payments, bank details | `admin/finance`, `admin/invoices`, `admin/bank_details`, rent Stripe webhook, card and bank payments | Done |
| 5 | Repairs, compliance, work orders, quotes, visits | `admin/property-repairs`, `admin/compliance`, `admin/work-orders`, `repair-quotes`, `repair-visits` | Done |
| 6 | Contractors: registrations, marketplace, jobs, compliance jobs, profile, messages | `admin/registrations`, `contractor/*` | Done |
| 7 | SaaS billing: plans, add-ons, subscriptions, Super Admin account actions, Stripe events, scheduled jobs | `admin/saas`, `admin/billing`, `stripe/*`, every scheduled command | Done |
| 8 | Team and settings: users, staff, roles, branches, calendar, messaging, notifications, templates, settings, reference lists | `admin/users`, `admin/staffs`, `admin/roles`, `admin/branches`, `admin/calendar`, `admin/messages`, `admin/notifications`, templates, types and categories | Done |
| 9 | Accounting (Super Admin only) | `admin/accounting`, `admin/transactions`, `admin/purchase_invoices`, credit and debit notes | Done |

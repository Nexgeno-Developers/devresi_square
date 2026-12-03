# Operations and data pass – Part 7: SaaS billing, Stripe and scheduled jobs

Run on 3 Dec 2026 on local `coming-soon`, against the isolated database `resisquare_qa_suite`. Plan and method: [ops-data-plan.md](ops-data-plan.md).

Test: `tests/Feature/Operations/Part7BillingStripeScheduledJobsTest.php` (4 tests, 73 operations). Every data change below is pinned in the test.

Roles used: Super Admin, the landlord owner, a view-only co-owner, a property manager and a tenant invited through the portal, Stripe (signed webhook events) and the scheduler.

**How Stripe was handled.** No Stripe API key was set, so nothing reached Stripe. The webhook events are real HTTP posts to `/stripe/webhook`, signed with a test webhook secret the same way Stripe signs them. Checkout, the billing portal, add-on purchase and Stripe cancellation were stubbed to return a Stripe URL (or to fail), because they only call Stripe. Real Stripe test-mode checks on staging are still open (go-live item S4).

## Result

| | |
|---|---|
| Operations run | 73 |
| Wrote data, checked and pinned | 25 |
| Refused or no-op, nothing written | 48 |
| Bugs fixed | 2 (one high), plus one hardening |

## Bugs

### 1. Property managers invited to one property could manage the landlord's billing (high, fixed)

A property manager invited through the portal to a single property could open the **Stripe billing portal** for the landlord's whole account. There they could change the card, switch plan or cancel the subscription. They could also start plan checkout and buy add-ons.

**Cause.** The billing check (`AuthorizesBillingAccess::canAccessBilling`) listed the `property_manager` member type as allowed on landlord accounts. Property managers are added per property and count as portal users, not as the landlord's team.

**Fix.** Property managers get 403 and never reach Stripe. Owner, staff and landlord contacts keep billing. An earlier test (`JourneyOnePortfolioHttpTest`) gives landlord contacts the same access as the owner, so they were left alone (see the notes). View-only co-owners and tenants were already refused.

### 2. A late "payment failed" from Stripe reopened a cancelled account (high, fixed)

When a subscription ended, Stripe could still deliver the final `invoice.payment_failed` afterwards (Stripe doesn't guarantee event order). The webhook then set the subscription and account to **past due**, writing `account_subscriptions` ~1, `accounts` ~1 and a payment-failed notice. Past-due accounts aren't blocked, so a cancelled customer got their workspace back without paying.

**Fix.** Invoice events are ignored, and logged, once the local subscription is cancelled or expired. (`StripeWebhookService::handleInvoicePaymentFailed`)

**Hardening, same place.** `invoice.payment_succeeded` normally re-reads the subscription from Stripe. If Stripe can't be reached it falls back to marking the subscription active, and that fallback no longer restarts an ended subscription. A real renewal after cancellation still comes through `customer.subscription.created/updated`, which handles buying again.

**On staging and production:** neither fix needs a migration.

## Operations and the data they change

`+N` rows added, `~N` rows changed, `-N` rows removed. Commands that act on every account in the database (`crm-notifications:send-due`, `messaging:sync`, `accounts:monthly-summary`) changed hundreds of seeded rows. The counts below are from the QA database, and the test pins those three as "changed, any amount". It does the same for `rent-invoices:generate-recurring`, because other tests can leave due lets behind; the test still checks that its own let gets exactly one invoice. Every other command is pinned exactly.

### Plans and add-ons

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Landlord creates a plan | landlord | 403 | nothing |
| Landlord creates an add-on | landlord | 403 | nothing |
| Landlord changes the price of their own plan | landlord | 403 | nothing |
| Super Admin creates a plan | super admin | 302 | `plans` +1 |
| Super Admin creates a plan with a code already used | super admin | 302 | nothing |
| Super Admin sets a malformed Stripe price ID | super admin | 302 | nothing |
| Super Admin sets the final monthly price (£24) | super admin | 302 | `plans` ~1 |
| Super Admin deletes a plan that has subscriptions | super admin | 302 | nothing |
| Super Admin deletes an unused plan | super admin | 302 | `plans` -1 |
| Super Admin creates an add-on | super admin | 302 | `addons` +1 |
| Super Admin deactivates the add-on | super admin | 302 | `addons` ~1 |
| Super Admin deletes the unused add-on | super admin | 302 | `addons` -1 |

### Owner billing and Stripe events

| Operation | Role | Result | Data changed |
|---|---|---|---|
| View-only co-owner opens the Stripe billing portal | portal co-owner (view) | 403 | nothing |
| Portal property manager opens the Stripe billing portal | portal property manager | 403 | nothing |
| Portal property manager starts plan checkout | portal property manager | 403 | nothing |
| Tenant opens the Stripe billing portal | tenant | 403 | nothing |
| Owner starts plan checkout during the trial | landlord | 302 | nothing |
| Owner buys an add-on before the plan is paid | landlord | 302 | nothing |
| Stripe event with a wrong signature | stripe | 400 | nothing |
| Stripe: checkout completed, subscription active | stripe | 200 | `account_subscriptions` ~1, `accounts` ~1 |
| Stripe sends the same event again | stripe | 200 | nothing |
| Stripe event whose metadata names another account's subscription | stripe | 200 | nothing |
| Owner starts plan checkout when already paying | landlord | 302 | nothing |
| Owner opens the Stripe billing portal | landlord | 302 | nothing |
| Owner buys an add-on (Stripe call stubbed) | landlord | 302 | nothing |
| Stripe: subscription updated with the add-on | stripe | 200 | `account_subscription_addons` +1, `account_subscriptions` ~1 |
| Stripe: renewal payment failed | stripe | 200 | `account_subscriptions` ~1, `accounts` ~1, `notification_logs` +2, `notifications` +1 |
| Stripe: retried payment succeeded | stripe | 200 | `account_subscriptions` ~1, `accounts` ~1 |
| Stripe: owner schedules cancellation in the portal | stripe | 200 | `account_subscriptions` ~1 |
| Stripe: subscription ended | stripe | 200 | `account_subscription_addons` ~1, `account_subscriptions` ~1, `accounts` ~1 |
| Stripe: a late payment-failed event after the subscription ended | stripe | 200 | nothing |
| Stripe: a late payment-succeeded event after the subscription ended | stripe | 200 | nothing |
| Stripe: an abandoned checkout expires on a trial | stripe | 200 | nothing |
| Rent webhook with a wrong signature | stripe | 400 | nothing |

### Super Admin account and subscription actions

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Landlord suspends their own account through the admin route | landlord | 403 | nothing |
| Landlord extends their own trial through the admin route | landlord | 403 | nothing |
| Super Admin suspends without a proper reason | super admin | 302 | nothing |
| Super Admin suspends a trialing account | super admin | 302 | `accounts` ~1, `audit_events` +1 |
| Super Admin suspends it again | super admin | 302 | nothing |
| Super Admin reactivates the account (trial still running) | super admin | 302 | `accounts` ~1, `audit_events` +1 |
| Super Admin extends the trial by 14 days | super admin | 302 | `account_subscriptions` ~1, `accounts` ~1, `audit_events` +1 |
| Super Admin extends the trial past two years | super admin | 302 | nothing |
| Super Admin logs in as the account owner | super admin | 302 | `users` ~1 |
| Super Admin cancels a trial account (no Stripe billing) | super admin | 302 | `account_subscriptions` ~1, `accounts` ~1, `audit_events` +1 |
| Super Admin cancels it again | super admin | 302 | nothing |
| Super Admin reactivates a cancelled account | super admin | 302 | nothing |
| Super Admin extends the trial of a cancelled subscription | super admin | 302 | nothing |
| Super Admin cancels a paying account while Stripe is down | super admin | 302 | nothing |
| Super Admin cancels a paying account | super admin | 302 | `account_subscriptions` ~1, `accounts` ~1, `audit_events` +1 |

### Scheduled commands (each run twice)

| Operation | Role | Result | Data changed |
|---|---|---|---|
| accounts:trial-expiry-warning (one trial ends tomorrow) | scheduler | ran | `notification_logs` +2, `notifications` +1 |
| accounts:trial-expiry-warning, second run the same day | scheduler | ran | nothing |
| accounts:expire-trials (one local trial ended, one Stripe trial ended) | scheduler | ran | `accounts` ~1, `audit_events` +1 |
| accounts:expire-trials, second run | scheduler | ran | nothing |
| rent-invoices:generate-recurring | scheduler | ran | `notification_logs` +2, `notifications` +1, `rent_invoices` +1, `tenancies` ~1 |
| rent-invoices:generate-recurring, second run | scheduler | ran | nothing |
| sale-invoices:generate-recurring | scheduler | ran | nothing |
| sale-invoices:generate-recurring, second run | scheduler | ran | nothing |
| sale-invoices:apply-penalties | scheduler | ran | nothing |
| sale-invoices:apply-penalties, second run | scheduler | ran | nothing |
| crm-notifications:send-due | scheduler | ran | `notification_logs` +602, `notifications` +301 |
| crm-notifications:send-due, second run | scheduler | ran | nothing |
| notifications:retry | scheduler | ran | nothing |
| notifications:retry, second run | scheduler | ran | nothing |
| events:send-reminders | scheduler | ran | nothing |
| events:send-reminders, second run | scheduler | ran | nothing |
| contractors:sweep | scheduler | ran | `contractor_documents` ~3, `contractor_profiles` ~1, `contractor_review_events` +4, `notifications` +1 |
| contractors:sweep, second run | scheduler | ran | nothing |
| rent:reconcile-checkouts | scheduler | ran | nothing |
| rent:reconcile-checkouts, second run | scheduler | ran | nothing |
| messaging:sync | scheduler | ran | `conversation_participants` +4, `conversations` +4 ~8, `messages` +8 |
| messaging:sync, second run | scheduler | ran | nothing |
| accounts:monthly-summary | scheduler | ran | `notification_logs` +675, `notifications` +675 |
| accounts:monthly-summary, second run | scheduler | ran | nothing |

## What the scheduled commands were given

Each command was run twice in a row; the second run must write nothing. The every-minute jobs (CRM notifications, event reminders, notification retries, rent checkout reconciliation) ran the second time at the first run's minute, because a later minute can legitimately make a new reminder due.

- **Trials:** one trial ending tomorrow, one local trial that ended yesterday, and one ended trial with a Stripe subscription. The warning went to the first only. Expiry suspended only the local one, because Stripe ends its own trials. A second run the same day sent and changed nothing.
- **Rent:** an active let with automatic invoices due today. One rent invoice was issued and the tenant told. The let's next period moved on, so a second run issued nothing.
- **Contractors:** one approved contractor whose insurance ran out two days ago was paused and told. A contractor removed 400 days ago had their documents purged. Running it again did nothing.
- **Nothing due** (first run wrote nothing): recurring sale invoices, late penalties, notification retries, event reminders, rent checkout reconciliation. The sale-invoice commands belong to the accounting module (Part 9). Reconciliation needs Stripe, so it's left to the staging checks.

## Notes (not changed)

- **Staff and landlord contacts can manage billing.** Owner, staff and "landlord contact" members can open the Stripe portal, so they can change the card or cancel the plan. Existing tests set this rule (`SaasBillingAndLimitsHttpTest`, `JourneyOnePortfolioHttpTest`), so it was kept. Decision needed: should billing be owner-only?
- **Plan prices don't change existing subscriptions.** A subscription keeps the price it signed up at (`price_at_signup_minor`) until Stripe moves it, so entering the final prices affects new sign-ups only.
- **The monthly summary** writes one email log and one in-app notice per account each month. It ran once on the QA data and was silent on a second run.
- **Login-as** only stores which account the Super Admin is in (`users` ~1). Everything else lives in the session.
- **Add-on rows are created by the webhook,** not by the purchase request. The `customer.subscription.updated` event adds the `account_subscription_addons` row, and the deletion event cancels it.

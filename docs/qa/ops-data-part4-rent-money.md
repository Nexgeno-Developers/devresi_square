# Operations and data pass – Part 4: rent invoices, payments, bank details, card payment, rent webhook

Run on 27 Nov 2026 on local `resi/head`, against the isolated database `resisquare_qa_suite`. Plan and method: [ops-data-plan.md](ops-data-plan.md).

Test: `tests/Feature/Operations/Part4RentMoneyTest.php` (4 tests, 29 operations). Every data change below is pinned in the test.

Roles used: the landlord, a second landlord, a co-owner with view-only access, the tenant, a second tenant, Stripe (rent webhook) and the scheduler.

## Result

| | |
|---|---|
| Operations run | 29 |
| Correct first time | 24 |
| Fixed | 5, all from one access gap, plus a safeguard on where rent is paid |
| Refused as expected, no data changed | 17 |

## The bug: view-only co-owners could bill tenants and redirect rent (critical, fixed)

A co-owner invited with **view-only** access could:

- issue rent invoices to the tenant;
- record payments, marking rent paid that never arrived, and void invoices;
- **replace the bank details tenants are told to pay rent into with their own account.** In the test, after the co-owner saved "Co-owner Own Account", that was the account the app showed tenants.

**Cause.** As in Parts 2 and 3, the finance rules counted owner contacts as workspace managers and never asked whether the person only had portal access.

**Fixes:**
1. **Issuing invoices, recording payments, voiding and setting the rent bank details are now for the workspace team only.** Portal users (co-owners, contacts, property managers) are refused. Whether they can *see* finance is unchanged. (`FinancePolicy::create` and `update`)
2. **Only the workspace team can change someone else's bank details.** Portal users can only change their own. Before, a co-owner could overwrite the landlord's bank details. (`BankDetailController`)
3. **Tenants are only ever shown bank details that belong to the workspace team** (account owner, admins, staff). Before, the newest "primary" bank record of *anyone* in the account was used. That could be a co-owner's account, or a tenant's own refund account saved by the landlord. (`RentFinanceService::rentPayBankDetails`)

**On staging and production:** fix 3 applies straight away, with no migration. If any account had a non-team primary bank record, tenants now see the landlord's details again. It's worth checking whether any tenant was shown, and paid into, an account that wasn't the landlord's.

## Operations and the data they change

`+N` rows added, `~N` rows changed, `-N` rows removed. "Tenant told" means an email log plus an in-app notice (`notification_logs` +2, `notifications` +1). "Both told" means the tenant and the landlord each get one (`notification_logs` +4, `notifications` +2).

### Invoices and payments

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Issue a rent invoice | landlord | 302 | `rent_invoices` +1, tenant told |
| Issue an invoice to someone not on the tenancy | landlord | 302 with error | nothing |
| Another landlord issues an invoice on this tenancy | other landlord | 302 with error | nothing |
| View-only co-owner issues a rent invoice | co-owner (view) | 403 (**was 302 and billed the tenant, fixed**) | nothing |
| Record a part payment (bank transfer) | landlord | 302 | `rent_payments` +1, `rent_invoices` ~1 (balance £600), `audit_events` +1, both told |
| Record more than the balance | landlord | 302 with error | nothing |
| Another landlord records a payment | other landlord | 403 | nothing |
| View-only co-owner records a payment | co-owner (view) | 403 (**fixed**) | nothing |
| Tenant records a cash payment on their own invoice | tenant | 403 | nothing |
| Void a part-paid invoice | landlord | 302 with error | nothing |
| Record the rest (cash) | landlord | 302 | `rent_payments` +1, `rent_invoices` ~1 (paid), `audit_events` +1, both told |
| Record a payment on a paid invoice | landlord | 302 with error | nothing |
| View-only co-owner voids an invoice | co-owner (view) | 403 (**fixed**) | nothing |
| Void an unpaid invoice | landlord | 302 | `rent_invoices` ~1 (void, balance 0), `audit_events` +1, both told |

### Where rent is paid

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Save the bank details tenants pay into | landlord | 302 | `bank_details` +1 |
| View-only co-owner replaces the rent bank details | co-owner (view) | 403 (**was 302 and became the payee, fixed**) | nothing |
| Tenant replaces the rent bank details | tenant | 403 | nothing |
| Landlord saves a tenant's own bank details (for a refund) as primary | landlord | 200 | `bank_details` +1. Tenants are still shown the landlord's details (**fixed**). |
| View-only co-owner changes the landlord's bank details | co-owner (view) | 403 (**fixed**) | nothing |
| Delete the tenant's bank details | landlord | 200 | `bank_details` -1 |

### Card payment and Stripe

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Tenant starts a card payment | tenant | 302 to Stripe Checkout | nothing (nothing changes until Stripe confirms) |
| Another tenant pays this tenant's invoice | other tenant | refused | nothing |
| Rent webhook with a bad signature | Stripe | 400 | nothing |
| Rent webhook: Checkout paid | Stripe | 200 | `rent_payments` +1, `rent_invoices` ~1 (paid), `audit_events` +1, both told |
| Rent webhook: same event again | Stripe | 200 | nothing (no second payment) |
| Rent webhook naming a tenant who doesn't own the invoice | Stripe | refused | nothing, invoice stays unpaid |

### Scheduled job

| Operation | Role | Result | Data changed |
|---|---|---|---|
| `rent-invoices:generate-recurring` on the due day | scheduler | ran | `rent_invoices` +1, tenant told |
| The same job again that day | scheduler | ran | nothing (never billed twice for one period) |

## Notes (not changed)

- **Repair invoices** (`admin/invoices`) belong to work orders and are in Part 5. **Sale and purchase invoices** and the bank masters under `admin/accounting` are Super Admin–only accounting, in Part 9.
- **The test helper now runs deferred work before each operation.** Setup code that sends notifications "after the response" used to show up as a stray change in the next operation. This only affects the tests.
- Card payments still need checking against live Stripe on staging (`launch:assert-money-config`), as before.

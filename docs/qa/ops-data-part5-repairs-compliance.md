# Operations and data pass – Part 5: repairs, contractor jobs, compliance, repair desk

Run on 2 Dec 2026 on local `coming-soon`, against the isolated database `resisquare_qa_suite`. Plan and method: [ops-data-plan.md](ops-data-plan.md).

Test: `tests/Feature/Operations/Part5RepairsComplianceTest.php` (8 tests, 87 operations). Every data change below is pinned in the test.

Roles used: the landlord, a second landlord, a co-owner with view-only access, a co-owner with edit access, the tenant, a second tenant on another let, a marketplace contractor, a gas engineer, Super Admin and a guest with a link.

Contractor-side actions (quoting, progress, invoicing) are used here only to move a job along. They are tested properly in Part 6.

## Result

| | |
|---|---|
| Operations run | 87 |
| Wrote data, checked and pinned | 30 |
| Refused or no-op, nothing written | 57 |
| Bugs fixed | 4 (one critical) |

## Bugs

### 1. View-only co-owners could commit the landlord to contractor work (critical, fixed)

A co-owner invited with **view-only** access could:

- send a repair to contractors. In the test this wrote `repair_contractor_requests` +1 and `repair_job_offers` +1, and contractors were emailed the job;
- approve extra paid work on an awarded job (£50 in the test).

They could also have accepted quotes, signed jobs off, rated, disputed, cancelled, opened card payment for the contractor's invoice, handed the repair to the Resisquare desk and recorded priority-complaint times, because all of these use the same check.

**Cause.** As in Parts 2–4, the repair policy (`RepairIssuePolicy::update`) counted owner contacts as workspace managers and never asked whether the person only had portal access. The repair controller's own edit and close actions already checked this; the marketplace, desk and SLA actions only used the policy.

**Fix.** On a landlord account, portal users (co-owners, contacts, property managers) now need **edit** access on the repair's property for any of these actions. That's the same rule repair editing already used, and the one Part 3 applied to tenancies. View-only co-owners are refused (403) and nothing is written. Co-owners with edit access keep working as before.

### 2. Deleting a repair wiped the contractor's invoice and job history (high, fixed)

The database deletes contractor offers, requests, invoices, variations, the job history, work orders and legacy assignments whenever their repair is deleted. A landlord deleting a repair with an invoiced (and disputed) job removed `repair_job_invoices` -1, `repair_job_offers` -1, `repair_job_offer_events` -10 and `repair_job_variations` -1. The contractor lost the record of work they had billed for.

**Fix.** A repair can only be deleted while no contractor has been involved: no job offers, contractor request, work order, legacy assignment or Resisquare desk request. Otherwise the landlord is told to close it instead, and nothing is deleted. (`PropertyRepairController::destroy`)

### 3. A refused compliance upload still stored the certificate (medium, fixed)

When another landlord tried to add a record to someone else's property, the request was refused (404), but the certificate file had already been saved, together with an `uploads` row. The same applied to updates. The ownership checks now run before anything is stored. (`ComplianceController::storeCompliance`, `updateCompliance`)

### 4. Compliance records accepted any user and any extra field (low, fixed)

- **The responsible person could be anyone in the system.** That person gets the record's emails and expiry reminders, so a tampered form could send another account's user details of this property. It now has to be someone in the account, or the request is refused with a validation error.
- **Every extra form field was saved as a compliance detail** (for example `account_id`). Only the fields the compliance forms actually have are kept now (the EPC `rating`).

**On staging and production:** none of these fixes needs a migration.

## Operations and the data they change

`+N` rows added, `~N` rows changed, `-N` rows removed. Notifications come in pairs: an email log plus an in-app notice (`notification_logs` +2, `notifications` +1) per person told.

### Repairs: raise, close, delete

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Tenant reports a repair with a photo | tenant | 302 | `notification_logs` +8, `notifications` +4, `repair_issues` +1, `repair_photos` +1, `uploads` +1 |
| Tenant reports a repair on a property that is not theirs | tenant | 302 | nothing |
| Landlord raises a repair | landlord | 302 | `notification_logs` +8, `notifications` +4, `repair_issues` +1 |
| Another landlord raises a repair on this landlord's property | other landlord | 403 | nothing |
| View-only co-owner closes a repair | portal co-owner (view) | 403 | nothing |
| Tenant closes a repair | tenant | 403 | nothing |
| Another landlord closes the repair | other landlord | 403 | nothing |
| View-only co-owner deletes a repair | portal co-owner (view) | 403 | nothing |
| Tenant deletes a repair | tenant | 403 | nothing |
| Another landlord deletes the repair | other landlord | 403 | nothing |
| Co-owner with edit access closes a repair | portal co-owner (edit) | 302 | `notification_logs` +6, `notifications` +3, `repair_histories` +1, `repair_issues` ~1 |
| Landlord closes the tenant's repair | landlord | 302 | `notification_logs` +6, `notifications` +3, `repair_histories` +1, `repair_issues` ~1 |
| Landlord deletes a repair | landlord | 302 | `repair_histories` -1, `repair_issues` -1, `repair_photos` -1 |

### Sending a job to contractors and awarding it

| Operation | Role | Result | Data changed |
|---|---|---|---|
| View-only co-owner sends the job to contractors | portal co-owner (view) | 403 (**was 302 and sent the job, fixed**) | nothing |
| Tenant sends the job to contractors | tenant | 403 | nothing |
| Another landlord sends the job to contractors | other landlord | 403 | nothing |
| Landlord sends the job to two contractors | landlord | 302 | `notification_logs` +6, `notifications` +3, `repair_contractor_requests` +1, `repair_job_offer_events` +2, `repair_job_offers` +2 |
| View-only co-owner accepts a quote | portal co-owner (view) | 403 | nothing |
| Tenant accepts a quote | tenant | 403 | nothing |
| Another landlord accepts a quote | other landlord | 403 | nothing |
| Landlord messages a contractor before awarding | landlord | 302 | `notification_logs` +2, `notifications` +1, `repair_job_messages` +1 |
| View-only co-owner messages a contractor | portal co-owner (view) | 403 | nothing |
| Landlord accepts Ada's quote | landlord | 302 | `conversation_participants` +3, `conversations` +1, `messages` +1, `notification_logs` +7, `notifications` +7, `repair_contractor_requests` ~1, `repair_issues` ~1, `repair_job_offer_events` +2, `repair_job_offers` ~2 |
| Landlord accepts Bob's quote after Ada was awarded | landlord | 302 | nothing |
| View-only co-owner cancels the awarded job | portal co-owner (view) | 403 | nothing |
| Landlord asks to move the visit | landlord | 302 | `notification_logs` +2, `notifications` +1, `repair_job_offer_events` +1, `repair_job_offers` ~1 |
| Landlord cancels the awarded job | landlord | 302 | `conversations` ~1, `messages` +1, `notification_logs` +2, `notifications` +1, `repair_contractor_requests` ~1, `repair_issues` ~1, `repair_job_offer_events` +1, `repair_job_offers` ~1 |

### Extra work, sign-off, rating, contractor invoice, dispute

| Operation | Role | Result | Data changed |
|---|---|---|---|
| View-only co-owner approves extra work | portal co-owner (view) | 403 (**was 302 and approved it, fixed**) | nothing |
| Landlord approves £50 of extra work | landlord | 302 | `notification_logs` +2, `notifications` +1, `repair_job_offer_events` +1, `repair_job_variations` ~1 |
| View-only co-owner signs the job off | portal co-owner (view) | 403 | nothing |
| Tenant signs the job off through the landlord route | tenant | 403 | nothing |
| Landlord signs the job off | landlord | 302 | `conversations` ~1, `messages` +1, `notification_logs` +2, `notifications` +1, `repair_contractor_requests` ~1, `repair_issues` ~1, `repair_job_offer_events` +1, `repair_job_offers` ~1 |
| Landlord rates the contractor | landlord | 302 | `notification_logs` +2, `notifications` +1, `repair_job_offer_events` +1, `repair_job_offers` ~1 |
| Landlord rates the same job again | landlord | 302 | nothing |
| View-only co-owner opens card payment for the contractor's invoice | portal co-owner (view) | 403 | nothing |
| Another landlord opens card payment for the invoice | other landlord | 403 | nothing |
| Landlord opens card payment for the contractor's invoice | landlord | 302 | nothing |
| View-only co-owner disputes the job | portal co-owner (view) | 403 | nothing |
| Landlord disputes the job | landlord | 302 | `notification_logs` +2, `notifications` +1, `repair_job_offer_events` +1, `repair_job_offers` ~1 |
| Landlord deletes a repair that has an invoiced contractor job | landlord | 302 with error (**was deleted with the contractor invoice and history, fixed**) | nothing |

### Compliance records

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Landlord adds a gas safety record with a certificate | landlord | 200 | `compliance_records` +1, `notification_logs` +6, `notifications` +3, `uploads` +1 |
| Another landlord adds a record, with a certificate, to this landlord's property | other landlord | 404 (**used to leave the stored certificate behind, fixed**) | nothing |
| Landlord names a user from another account as responsible | landlord | 302 with error (**fixed**) | nothing |
| Landlord adds a record with an unexpected extra field | landlord | 200 | `compliance_records` +1, `notification_logs` +6, `notifications` +3 |
| Co-owner (edit) adds a compliance record | portal co-owner (edit) | 403 | nothing |
| Tenant adds a compliance record | tenant | 403 | nothing |
| Another landlord updates the record | other landlord | 404 | nothing |
| Co-owner (edit) deletes the record | portal co-owner (edit) | 403 | nothing |
| Tenant deletes the record | tenant | 403 | nothing |
| Another landlord deletes the record | other landlord | 404 | nothing |
| Landlord renews the record (new expiry date) | landlord | 200 | `compliance_records` ~1, `notification_logs` +6, `notifications` +3 |
| Landlord uploads and shares a new gas certificate with the tenant | landlord | 302 | `compliance_records` ~1, `documents` +1, `notification_logs` +2, `notifications` +1, `uploads` +1 |
| Another landlord shares a certificate on this landlord's property | other landlord | 404 | nothing |
| Landlord deletes the record | landlord | 200 | `compliance_records` ~1 |

### Compliance bookings (gas safety check)

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Another landlord opens a booking on this property | other landlord | 404 | nothing |
| Co-owner (edit) opens a booking | portal co-owner (edit) | 403 | nothing |
| Tenant opens a booking | tenant | 403 | nothing |
| Landlord opens a gas safety booking | landlord | 302 | `compliance_bookings` +1 |
| Landlord opens the same booking again | landlord | 302 | nothing |
| Another landlord sends the booking to an engineer | other landlord | 404 | nothing |
| Landlord sends the booking to a gas engineer | landlord | 302 | `compliance_bookings` ~1, `compliance_job_offers` +1, `notifications` +1 |
| Landlord asks the engineer a question before accepting | landlord | 302 | `compliance_job_messages` +1, `notifications` +1 |
| Another landlord accepts the engineer's quote | other landlord | 404 | nothing |
| Landlord accepts the engineer's £120 quote | landlord | 302 | `compliance_bookings` ~1, `compliance_job_offers` ~1, `conversation_participants` +3, `conversations` +1, `messages` +1, `notifications` +4 |
| Landlord uses the booking message box after accepting | landlord | 302 | nothing |
| Landlord cancels the booked check | landlord | 302 | `compliance_bookings` ~1, `compliance_job_offers` ~1, `conversations` ~1, `messages` +1, `notifications` +1 |

### Tenant visit confirmations and links

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Another tenant confirms this tenant's visit | other tenant | 404 | nothing |
| Tenant confirms the visit time | tenant | 302 | nothing |
| Tenant asks for another visit time | tenant | 302 | `notification_logs` +4, `notifications` +2, `repair_job_offer_events` +1, `repair_job_offers` ~1 |
| Someone posts to a visit link with a changed offer number | guest | 404 | nothing |
| Tenant uses an expired visit link | guest | 403 | nothing |
| Tenant says it is fixed before the job is done | tenant | 404 | nothing |

### Resisquare repair desk and priority-complaint times

| Operation | Role | Result | Data changed |
|---|---|---|---|
| View-only co-owner hands the repair to Resisquare | portal co-owner (view) | 403 | nothing |
| Tenant hands the repair to Resisquare | tenant | 403 | nothing |
| Another landlord hands the repair to Resisquare | other landlord | 403 | nothing |
| View-only co-owner records "made safe" | portal co-owner (view) | 403 | nothing |
| Another landlord records "made safe" | other landlord | 403 | nothing |
| Landlord records the gas leak as made safe | landlord | 302 | `repair_histories` +1, `repair_issues` ~1, `repair_sla_events` +1 |
| Landlord hands the repair to Resisquare | landlord | 302 | `notification_logs` +2, `notifications` +1, `repair_desk_events` +1, `repair_desk_requests` +1 |
| Landlord takes their own desk request as staff | landlord | 403 | nothing |
| Super Admin takes the desk request | super admin | 302 | `notification_logs` +4, `notifications` +2, `repair_desk_events` +1, `repair_desk_requests` ~1, `repair_issues` ~1 |
| Super Admin posts progress | super admin | 302 | `notification_logs` +4, `notifications` +2, `repair_desk_events` +1, `repair_desk_requests` ~1 |
| Super Admin marks the desk request complete | super admin | 302 | `notification_logs` +4, `notifications` +2, `repair_desk_events` +1, `repair_desk_requests` ~1, `repair_issues` ~1 |
| Landlord takes back a completed desk request | landlord | 302 | nothing |

### Work orders and the old contractor module

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Landlord creates a work order | landlord | 403 | nothing |
| Landlord sends old-style quote requests | landlord | 403 | nothing |
| Contractor submits an old-style quote link | guest | 404 | nothing |


## Notes (not changed)

- **Co-owners are told about repairs.** A repair report emails and notifies the tenant, the landlord and every co-owner of the property, including view-only ones. That seems right for owners. Say if view-only co-owners should be left out.
- **"Tenant confirms the visit time" changes nothing** when the contractor's slot is the time the tenant already gave. It's confirmed automatically on award.
- **Booking messages close once a quote is accepted.** From then on the job chat (landlord, contractor and tenants) is used instead, and the old message box replies "This check is closed".
- **Deleting a repair leaves its photo upload** (the `uploads` row and file) behind. It's harmless, but it's an orphaned file.
- **Work orders, repair invoices and the old contractor module** (quote links, assignments) are closed on landlord accounts: 403 for work orders and quote requests, 404 for old quote links while `LEGACY_CONTRACTOR_MODULE` is off. Agency accounts aren't part of the launch, so they weren't tested here.
- **Card payment of contractor invoices** opens Stripe Checkout and writes nothing until Stripe confirms. The webhook is covered in `ContractorMarketplaceTest` and is part of Part 7.

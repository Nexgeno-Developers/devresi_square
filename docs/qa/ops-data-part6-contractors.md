# Operations and data pass â€“ Part 6: contractors

Run on 3 Dec 2026 on local `coming-soon`, against the isolated database `resisquare_qa_suite`. Plan and method: [ops-data-plan.md](ops-data-plan.md).

Test: `tests/Feature/Operations/Part6ContractorsTest.php` (5 tests, 119 operations). Every data change below is pinned in the test. The lets, repairs and approved contractors that Parts 5 and 6 both use are now in `tests/Feature/Operations/ContractorFixtures.php`.

Roles used: a new contractor, an applicant under review, an approved marketplace contractor, a second contractor on the same job, a suspended, a removed and a rejected contractor, two gas engineers, an old-module contractor with a claim link, the landlord, Super Admin and a guest.

Contractor sign-up and OTP were covered in Part 1. The landlord side of jobs and bookings was covered in Part 5.

## Result

| | |
|---|---|
| Operations run | 119 |
| Wrote data, checked and pinned | 56 |
| Refused or no-op, nothing written | 63 |
| Bugs fixed | 5 |

## Bugs

### 1. A contractor could undo the landlord's sign-off (high, fixed)

After the landlord signed a repair job off (or after the contractor had invoiced it), the contractor could still post **Book visit**, **Start** or **Mark complete** on the job. Each one moved the job back to an earlier stage. Before the fix, "Ada books a new visit on the signed-off job" wrote `repair_job_offers` ~1 and `repair_job_offer_events` +1, and emailed and notified the landlord and tenant. The job went from *Confirmed* back to *Scheduled*. The landlord's sign-off was lost, and an invoiced job could show as not done. **Mark complete** a second time did the same, and also stored new photos.

**Cause.** `RepairJobOfferService::progress` only checked that the job was awarded, not whether it was already finished. Rescheduling, extra work and cancelling all had that check; progress didn't. (The compliance-check version already refused this.)

**Fix.** Progress is refused once a job is marked complete, confirmed or invoiced, and nothing is written. (`RepairJobOfferService::progress`)

### 2. Removed contractors could still upload documents and change their business details (medium, fixed)

A contractor removed by Super Admin could still post to the documents and business forms. In the test, a removed contractor's upload added `contractor_documents` +1 (a new encrypted file on disk) and `contractor_review_events` +1. Removal starts the document retention clock, so new documents should not appear after it. The business form also let them change trades and postcode.

**Fix.** Both forms return 403 for a removed account, as the profile and bank pages already did. Suspended contractors can still upload, for example renewed insurance. (`ContractorProfileController::updateBusiness`, `updateDocuments`)

### 3. Approve worked on approved, suspended and removed contractors (medium, fixed)

The **Approve** action had no status check. Posting it for an already approved contractor logged a second approval, wrote an audit event and emailed "Youâ€™re approved" again. For a suspended or removed contractor it put them straight back to work. That skipped **Reinstate**, which is the step that clears the removal date and restores the company number.

**Fix.** Approve only works for applications still in review (draft, submitted, changes requested, rejected), like Reject and Request changes. Everyone else gets "This contractor is â€¦, so they cannot be approved", and nothing is written. (`ContractorReviewController::approve`)

### 4. Rejecting a document without a reason code crashed (low, fixed)

`decideDocument` read `$data['reason_code']` without checking it was there, so a reject with only a typed reason (or none) gave a 500 "Undefined array key". Now a missing code just means no preset reason. A reject with no reason at all gets "Pick or type a reason", as intended.

### 5. A repair job could be disputed again and again (low, fixed)

Each dispute emailed every admin and notified the other side again, even while the first dispute was still open. Disputes on compliance checks already refused this. Repair jobs now do the same: "This job is already disputed." (`RepairJobOfferService::dispute`)

**On staging and production:** none of these fixes needs a migration.

## Operations and the data they change

`+N` rows added, `~N` rows changed, `-N` rows removed. For repair jobs, each person told gets an email log plus an in-app notice (`notification_logs` +2, `notifications` +1). Compliance checks send the email directly, so only the in-app notice shows.

### Profile, documents and bank details

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Landlord posts contractor business details | landlord | 403 | nothing |
| Contractor saves business details with an invalid postcode | contractor (new) | 302 | `contractor_profiles` +1 |
| Contractor says they are VAT registered without a VAT number | contractor (new) | 302 | `contractor_profiles` ~1, `contractor_trades` +1 |
| Contractor saves business details | contractor (new) | 302 | `contractor_profiles` ~1 |
| Contractor sends for review before uploading documents | contractor (new) | 302 | nothing |
| Contractor uploads photo ID and insurance and saves for later | contractor (new) | 302 | `contractor_documents` +2, `contractor_review_events` +2 |
| Contractor uploads insurance that has already expired | contractor (new) | 302 | nothing |
| Contractor sends the profile for review | contractor (new) | 302 | `contractor_profiles` ~1, `contractor_review_events` +1 |
| Contractor sends for review again while waiting | contractor (submitted) | 302 | nothing |
| Contractor saves bank details | contractor (submitted) | 302 | `contractor_profiles` ~1 |
| Contractor saves a 5-digit sort code | contractor (submitted) | 302 | nothing |
| Landlord posts contractor bank details | landlord | 403 | nothing |
| Contractor joins the marketplace before approval | contractor (submitted) | 403 | nothing |
| Contractor re-applies without being rejected | contractor (submitted) | 403 | nothing |

### Super Admin review, suspension, removal, settings and claim links

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Landlord approves a contractor | landlord | 403 | nothing |
| Contractor approves their own application | contractor (submitted) | 403 | nothing |
| Contractor approves their own photo ID | contractor (submitted) | 403 | nothing |
| Landlord changes contractor settings | landlord | 403 | nothing |
| Landlord sends old-module claim invitations | landlord | 403 | nothing |
| Super Admin rejects the photo ID | super admin | 302 | `contractor_documents` ~1, `contractor_review_events` +1 |
| Super Admin rejects a document without a reason | super admin | 302 | nothing |
| Super Admin sends the application back for changes | super admin | 302 | `contractor_profiles` ~1, `contractor_review_events` +1, `notifications` +1 |
| Contractor uploads a new photo ID and sends it back | contractor (changes requested) | 302 | `contractor_documents` ~1, `contractor_profiles` ~1, `contractor_review_events` +2 |
| Super Admin approves the whole application | super admin | 302 | `audit_events` +1, `contractor_documents` ~2, `contractor_profiles` ~1, `contractor_review_events` +4, `contractor_trades` ~1, `notifications` +1 |
| Super Admin approves an already approved contractor | super admin | 302 | nothing |
| Contractor joins the marketplace | contractor | 302 | `contractor_profiles` ~1, `contractor_review_events` +1 |
| Contractor joins the marketplace again | contractor | 302 | nothing |
| Approved contractor adds a trade | contractor | 302 | `contractor_profiles` ~1, `contractor_review_events` +1, `contractor_trades` +1 |
| Super Admin approves the new trade | super admin | 302 | `contractor_review_events` +1, `contractor_trades` ~1 |
| Super Admin approves the changed profile | super admin | 302 | `audit_events` +1, `contractor_profiles` ~1, `contractor_review_events` +1, `notifications` +1 |
| Super Admin suspends the contractor | super admin | 302 | `contractor_profiles` ~1, `contractor_review_events` +1, `notifications` +1 |
| Super Admin suspends a suspended contractor | super admin | 302 | nothing |
| Super Admin uses Approve on a suspended contractor | super admin | 302 | nothing |
| Super Admin reinstates the contractor | super admin | 302 | `contractor_profiles` ~1, `contractor_review_events` +1, `notifications` +1 |
| Super Admin removes the contractor | super admin | 302 | `contractor_profiles` ~1, `contractor_review_events` +1, `notifications` +1 |
| Removed contractor uploads a document | contractor (removed) | 403 | nothing |
| Removed contractor changes business details | contractor (removed) | 403 | nothing |
| Super Admin reinstates a removed contractor | super admin | 302 | `contractor_profiles` ~1, `contractor_review_events` +1, `notifications` +1 |
| Super Admin rejects an application without a note | super admin | 302 | nothing |
| Super Admin rejects an application | super admin | 302 | `contractor_profiles` ~1, `contractor_review_events` +1, `notifications` +1 |
| Rejected contractor re-applies | contractor (rejected) | 302 | `contractor_profiles` ~1, `contractor_review_events` +1 |
| Super Admin saves contractor settings (5% commission) | super admin | 302 | `business_settings` +15 |
| Super Admin drops Gas Safe from gas work | super admin | 302 | nothing |
| Super Admin sends old-module claim invitations | super admin | 302 | `contractor_profiles` +4, `contractor_review_events` +4 |
| Super Admin sends the invitations again while links are live | super admin | 302 | nothing |
| Guest claims an old-module account with a wrong token | guest | 404 | nothing |
| Old-module contractor claims their account | guest (claim link) | 302 | `contractor_profiles` ~1, `contractor_review_events` +1, `users` ~1 |
| Guest reuses the claim link | guest | 404 | nothing |

### Answering repair invitations

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Bob quotes on Ada's invitation | other contractor | 403 | nothing |
| Landlord posts a quote as the contractor | landlord | 403 | nothing |
| Ada asks the landlord a question before quoting | contractor | 302 | `notification_logs` +2, `notifications` +1, `repair_job_messages` +1 |
| Ada sends a £100 fixed quote | contractor | 302 | `notification_logs` +2, `notifications` +1, `repair_contractor_requests` ~1, `repair_job_offer_events` +1, `repair_job_offers` ~1 |
| Ada revises the quote to £90 | contractor | 302 | `notification_logs` +2, `notifications` +1, `repair_job_offer_events` +1, `repair_job_offers` ~1 |
| Ada withdraws the quote | contractor | 302 | `notification_logs` +2, `notifications` +1, `repair_job_offer_events` +1, `repair_job_offers` ~1 |
| Ada withdraws the withdrawn quote | contractor | 302 | nothing |
| Bob declines the invitation | contractor | 302 | `notification_logs` +2, `notifications` +1, `repair_job_offer_events` +1, `repair_job_offers` ~1 |
| Bob quotes after declining | contractor | 302 | nothing |
| Ada reconfirms before the landlord asked | contractor | 302 | nothing |
| Ada reconfirms her expired quote | contractor | 302 | `notification_logs` +2, `notifications` +1, `repair_job_offer_events` +1, `repair_job_offers` ~1 |
| Suspended contractor sends a quote | contractor (suspended) | 302 | nothing |

### Running an awarded repair job, disputes and payouts

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Bob books the visit on Ada's job | other contractor | 403 | nothing |
| Ada books the visit in the past | contractor | 302 | nothing |
| Ada books the visit at the tenant's time | contractor | 302 | `notification_logs` +2, `notifications` +1, `repair_job_offer_events` +1 |
| Ada posts in the job chat | contractor | 302 | `conversation_reads` +1, `conversations` ~1, `messages` +1, `notifications` +2 |
| Bob posts in Ada's job chat | other contractor | 404 | nothing |
| Ada uses the pre-award question box after award | contractor | 302 | nothing |
| Ada asks for £50 of extra work | contractor | 302 | `notification_logs` +2, `notifications` +1, `repair_job_offer_events` +1, `repair_job_variations` +1 |
| Ada asks for more extra work while the first is pending | contractor | 302 | nothing |
| Ada withdraws the extra work request | contractor | 302 | `notification_logs` +2, `notifications` +1, `repair_job_offer_events` +1, `repair_job_variations` ~1 |
| Ada withdraws it again | contractor | 302 | nothing |
| Ada moves the visit to a new time | contractor | 302 | `notification_logs` +4, `notifications` +2, `repair_job_offer_events` +1, `repair_job_offers` ~1 |
| Ada starts before the tenant confirmed the new time | contractor | 302 | nothing |
| Ada starts the work | contractor | 302 | `notification_logs` +4, `notifications` +2, `repair_job_offer_events` +1, `repair_job_offers` ~1 |
| Ada marks the job complete without a photo | contractor | 302 | nothing |
| Ada marks the job complete with a photo | contractor | 302 | `notification_logs` +4, `notifications` +2, `repair_contractor_requests` ~1, `repair_job_offer_events` +1, `repair_job_offers` ~1 |
| Ada invoices before the landlord signs off | contractor | 302 | nothing |
| Ada books a new visit on the signed-off job | contractor | 302 | nothing |
| Ada marks the signed-off job in progress | contractor | 302 | nothing |
| Ada marks the signed-off job complete again | contractor | 302 | nothing |
| Ada asks for extra work after sign-off | contractor | 302 | nothing |
| Ada moves the visit after sign-off | contractor | 302 | nothing |
| Ada cancels the signed-off job | contractor | 302 | nothing |
| Ada sends the invoice | contractor | 302 | `notification_logs` +2, `notifications` +1, `repair_contractor_requests` ~1, `repair_job_invoices` +1, `repair_job_offer_events` +1, `repair_job_offers` ~1 |
| Ada sends a second invoice | contractor | 302 | nothing |
| Ada disputes the job (landlord not paying) | contractor | 302 | `notification_logs` +2, `notifications` +1, `repair_job_offer_events` +1, `repair_job_offers` ~1 |
| Ada disputes the job again | contractor | 302 | nothing |
| Landlord uses the admin override | landlord | 403 | nothing |
| Super Admin cancels the award on an invoiced job | super admin | 302 | nothing |
| Super Admin resolves the dispute | super admin | 302 | `notification_logs` +4, `notifications` +2, `repair_job_offer_events` +1, `repair_job_offers` ~1 |
| Landlord records the payout to the contractor | landlord | 403 | nothing |
| Super Admin records the bank transfer to the contractor | super admin | 302 | `notification_logs` +2, `notifications` +1, `repair_job_offer_events` +1, `repair_job_payments` ~1 |
| Super Admin records the same transfer again | super admin | 302 | nothing |
| Super Admin closes Bob's open invitation | super admin | 302 | `notification_logs` +4, `notifications` +2, `repair_job_offer_events` +1, `repair_job_offers` ~1 |
| Ada cancels the awarded job | contractor | 302 | `conversations` ~1, `messages` +1, `notification_logs` +2, `notifications` +1, `repair_contractor_requests` ~1, `repair_issues` ~1, `repair_job_offer_events` +1, `repair_job_offers` ~1 |

### Running a gas safety check

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Gail quotes on Gus's invitation | other contractor | 403 | nothing |
| Gus asks the landlord a question | contractor | 302 | `compliance_job_messages` +1, `notifications` +1 |
| Gus quotes £90 for the gas safety check | contractor | 302 | `compliance_job_offers` ~1, `notifications` +1 |
| Gail declines the invitation | contractor | 302 | `compliance_job_offers` ~1 |
| Gail declines again | contractor | 302 | nothing |
| Gus uses the question box after award | contractor | 302 | nothing |
| Gus sets the visit time | contractor | 302 | `compliance_job_offers` ~1, `notifications` +1 |
| Gus asks for £30 of extra work | contractor | 302 | `compliance_job_variations` +1, `notifications` +1 |
| Gus withdraws the extra work request | contractor | 302 | `compliance_job_variations` ~1, `notifications` +1 |
| Gus accepts a time the landlord did not offer | contractor | 302 | nothing |
| Gus accepts the landlord's new time | contractor | 302 | `compliance_job_offers` ~1, `notifications` +1 |
| Gus starts the check | contractor | 302 | `compliance_job_offers` ~1, `notifications` +1 |
| Gus marks the check complete without a certificate | contractor | 302 | nothing |
| Gus files the certificate and marks the check complete | contractor | 302 | `compliance_job_offers` ~1, `compliance_records` +1, `documents` +1, `notifications` +1, `uploads` +1 |
| Gus sets a new visit time on the finished check | contractor | 302 | nothing |
| Gus invoices before the landlord confirms | contractor | 302 | nothing |
| Gus sends the invoice | contractor | 302 | `compliance_job_invoices` +1, `compliance_job_offers` ~1, `notifications` +1 |
| Gus sends a second invoice | contractor | 302 | nothing |
| Gus cancels the finished check | contractor | 302 | nothing |
| Gus disputes the check | contractor | 302 | `compliance_job_offers` ~1, `notifications` +1 |
| Gus disputes the check again | contractor | 302 | nothing |
| Landlord resolves the dispute through the admin route | landlord | 403 | nothing |
| Super Admin resolves the compliance dispute | super admin | 302 | `compliance_job_offers` ~1, `notifications` +2 |
| Super Admin records the transfer for the check | super admin | 302 | `compliance_job_payments` ~1, `notifications` +1 |
| Gus cancels a booked check | contractor | 302 | `compliance_bookings` ~1, `compliance_job_offers` ~1, `conversations` ~1, `messages` +1, `notifications` +1 |

## Notes (not changed)

- **The business form saves before it checks the details.** A bad postcode still opens the draft profile (`contractor_profiles` +1). Saying "VAT registered" without a VAT number saves the profile and then asks for the number. The profile stays a draft until every gap is filled, so nothing reaches review half-done.
- **Old-module invitations go to every contractor-role user without a profile.** Each one gets a draft legacy profile and a 72-hour link. Marketplace sign-ups always have a profile, so they are not included. The test pins this as "any amount" because the count depends on the data.
- **A gas engineer declining a check doesn't tell the landlord.** A repair contractor declining does (email plus notice). The landlord sees the decline on the booking page. Say if they should be told too.
- **Booking the visit at the time already agreed on award changes nothing** except re-sending the "Visit booked" notices to the landlord and tenant.
- **Super Admin approving the whole pack** writes one review event per document and trade, plus the approval, an audit event and the "Youâ€™re approved" notice.
- **Payouts** are recorded by hand after the bank transfer. The tests create the paid card payment directly, because the Stripe webhook that marks it paid is part of Part 7.

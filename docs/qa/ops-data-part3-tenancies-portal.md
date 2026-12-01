# Operations and data pass – Part 3: tenancies, notices, corrections, portal access, tenant portal

Run on 27 Nov 2026 on local `resi/head`, against the isolated database `resisquare_qa_suite`. Plan and method: [ops-data-plan.md](ops-data-plan.md).

Test: `tests/Feature/Operations/Part3TenanciesPortalTest.php` (4 tests, 39 operations). Every data change below is pinned in the test.

Roles used: the landlord, a second landlord with their own account, a co-owner with view-only access, a co-owner with edit access, and a tenant.

## Result

| | |
|---|---|
| Operations run | 39 |
| Correct first time | 33 |
| Fixed | 5 co-owner access cases and 1 data-safety case |
| Refused as expected, no data changed | 20 |

## Fixes

### 1. View-only co-owners could change tenancies (high)

A co-owner invited with **view-only** access could edit a tenancy on any property in the account. In the test they changed the rent from £1,150 to £1. They could also serve notices, record right-to-rent checks and delete tenancies.

**Cause.** The tenancy routes let through anyone with the Owner role, and the tenancy policy counts owner contacts as workspace managers. Neither looked at the access the co-owner was actually given on that property.

**Fix.** Portal users (co-owners, contacts, property managers) can now change a tenancy only if they have at least **edit** access to that tenancy's property. Viewing is unchanged. A co-owner with edit access can still create and edit tenancies on their own properties, and the test checks this, but not on properties they weren't given. (`RestrictTenancyManagement`)

### 2. Deleting a tenancy could orphan its rent ledger (medium)

Deleting a tenancy removes the row for good. Rent invoices aren't linked to the tenancy by a database constraint, so a let with rent history left invoices pointing at a tenancy that no longer existed.

**Fix.** A tenancy with rent invoices can no longer be deleted. The landlord is told to set it to Archived instead. A tenancy with no rent invoices still deletes as before. (`TenancyController::destroy`)

## Operations and the data they change

`+N` rows added, `~N` rows changed, `-N` rows removed.

### Tenancies (landlord side)

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Create a tenancy | landlord | 302 | `tenancies` +1, `tenant_members` +1, household chat `conversations` +1 and `conversation_participants` +2, `properties` ~1 (let status), `users` ~1, tenant welcome `notification_logs` +4 and `notifications` +2 |
| Create a tenancy on another account's property | landlord | 403 | nothing |
| Edit the tenancy (rent) | landlord | 302 | `tenancies` ~1, `tenant_members` ~1 (tenant asked to confirm again), `notification_logs` +4, `notifications` +2 |
| Another landlord edits the tenancy | other landlord | 403 | nothing |
| Tenant edits their own tenancy | tenant | 403 | nothing |
| View-only co-owner edits the tenancy | co-owner (view) | 403 (**was 302 and changed the rent, fixed**) | nothing |
| View-only co-owner serves a notice | co-owner (view) | 403 (**fixed**) | nothing |
| Serve a rent increase notice | landlord | 302 | `tenancy_notices` +1, `notification_logs` +2, `notifications` +1 |
| Another landlord serves a notice on this tenancy | other landlord | 404 | nothing |
| Record a right-to-rent check | landlord | 302 | `tenant_members` ~1 |
| View-only co-owner records a right-to-rent check | co-owner (view) | 403 (**fixed**) | nothing |
| View-only co-owner deletes the tenancy | co-owner (view) | 403 (**fixed**) | nothing |
| Another landlord deletes the tenancy | other landlord | 403 | nothing |
| Delete a tenancy that has rent invoices | landlord | 422 (**fixed**) | nothing |
| Delete a tenancy with no rent invoices | landlord | 302 | `tenancies` -1, portal login closed (`account_users` ~1, `property_participants` ~1, `tenant_members` ~1), chat archived with a closing message (`conversations` ~1, `messages` +1), `properties` ~1, tenant told (`notification_logs` +1, `notifications` +1) |
| Co-owner with edit access creates a tenancy on their property | co-owner (edit) | 302 | `tenancies` +1 and the same records as a landlord create |
| Co-owner with edit access creates a tenancy on a property they were not given | co-owner (edit) | 403 | nothing |

### Portal access and the tenant's own actions

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Invite a tenant to the portal | landlord | 302 | `users` +1, `model_has_roles` +1, `account_users` +1, `tenant_members` +1, `property_participants` +1, `conversation_participants` +1, `audit_events` +1, invite email `notification_logs` +1, `notifications` +1, set-password link `password_reset_tokens` +1 |
| Invite the same tenant again | landlord | 302 with error | nothing |
| Invite a tenant to another account's tenancy | other landlord | 404 | nothing |
| Tenant invites someone to the portal | tenant | 403 | nothing |
| Tenant confirms the tenancy details | tenant | 302 | `tenant_members` ~1 |
| Tenant asks for a correction (rent) | tenant | 302 | `tenancy_correction_requests` +1, `tenant_members` ~1, landlord told (`notification_logs` +2, `notifications` +1) |
| Another landlord approves the correction | other landlord | 404 | nothing |
| Approve the correction | landlord | 302 | `tenancies` ~1 (rent now £850), `tenancy_correction_requests` ~1, `tenant_members` ~1, tenant told |
| Reject a correction | landlord | 302 | `tenancy_correction_requests` ~1, `tenant_members` ~1, tenant told; tenancy unchanged |
| Tenant updates their profile (same email) | tenant | 302 | `users` ~1 |
| Tenant changes password with the wrong current one | tenant | 302 with error | nothing |
| Tenant changes password | tenant | 302 | `users` ~1, security notice (`notification_logs` +1, `notifications` +1) |
| Tenant turns off one email notification | tenant | 302 | `notification_preferences` +1 |
| Tenant confirms a tenancy that is not theirs | tenant | refused | nothing |
| Another landlord resends this tenant an invite | other landlord | 404 | nothing |
| Resend the portal invite | landlord | 302 | `notification_logs` +1, `notifications` +1 (old link replaced) |
| Another landlord revokes this tenant's access | other landlord | 404 | nothing |
| Revoke portal access | landlord | 302 | `account_users` ~1 (login off), `property_participants` ~1, `tenant_members` ~1, `audit_events` +1, tenant told |
| Revoked tenant confirms details | tenant | refused | nothing |

### Offers

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Landlord creates an offer | landlord | 403 | nothing. Offers are an agency feature and are closed to landlord accounts, as found in the admin UAT. |

## Notes (not changed)

- **Offers (agency only) were not tested in depth**, since agencies are outside the launch scope. One thing to fix before agencies use it: `OfferController::update` saves `$request->all()`. Only the offer's own fields can be mass-assigned, but the form should list what it accepts.
- **The tenancy policy still treats owner contacts, contacts and property managers as workspace managers** when deciding who can view the tenancy screens. Changes now need edit access on the property (fix 1). Whether view-only co-owners should see every tenancy in the account, or only those on their properties, is a product decision.
- **Two tenancy actions skip the tenancy policy:** "Serve a notice" and "Record a right-to-rent check" rely on the route guard and an account check. They are now covered by fix 1, but adding the policy check to the controllers would be cleaner.
- Rent payment by the tenant is Part 4. Repairs reported from the portal are Part 5. Portal messages are Part 8.

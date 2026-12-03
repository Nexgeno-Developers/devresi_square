# Operations and data pass – Part 8: team, settings, calendar and messaging

Run on 3 Dec 2026 on local `coming-soon`, against the isolated database `resisquare_qa_suite`. Plan and method: [ops-data-plan.md](ops-data-plan.md).

Test: `tests/Feature/Operations/Part8TeamSettingsMessagingTest.php` (5 tests, 82 operations). Every data change below is pinned in the test.

Roles used: Super Admin, the landlord, a second landlord, a tenant, a view-only co-owner, a contractor, two agency owners and an agency staff member.

**Landlord accounts have no team features.** Staff, branches, designations and custom roles are all switched off on landlord plans, and each attempt is refused with nothing written. They were tested on agency accounts, which aren't part of the launch, because the bugs below sit in that code.

## Result

| | |
|---|---|
| Operations run | 82 |
| Wrote data, checked and pinned | 18 |
| Refused or no-op, nothing written | 64 |
| Bugs fixed | 4 (two only reachable on agency accounts) |

## Bugs

### 1. View-only co-owners could move, cancel and book the landlord's calendar events (high, fixed)

A co-owner with **view-only** access could reschedule the landlord's appointments. In the test, "View-only co-owner moves the event" wrote `events` ~1, `event_instance_changes` +3 and `event_responses` ~1, and the tenant was told the visit had moved. The same check guarded booking, cancelling, deleting and changing an event's status, and it also let co-owners read the whole account calendar, which includes other properties' visits.

**Cause.** The calendar check (`EventController::assertStaffCalendarAccess`) refused tenants and contractors, but not other portal users.

**Fix.** Co-owners and other portal contacts can no longer open or change the account calendar (403, nothing written). They can still answer an invitation they were sent. Tenants keep their own calendar in the tenant portal.

### 2. Agencies could give staff platform-only permissions (high on agency accounts, fixed; not reachable on landlord accounts)

When an agency set up a designation (a job title with its permissions), or a staff member's own permissions, it could pick **any** permission in the system, including Resisquare's own:

- role editing,
- registrations,
- platform settings,
- the accounting module.

Before the fix, "Agency gives a designation the 'edit staff role' platform permission" saved it (`designations` +1, `designation_has_permissions` +1). Given directly to a staff member, "edit staff role" passes the role editor's check. Roles such as **Staff**, **Owner** and **User** are shared by every account, so that staff member could change what those roles allow everywhere.

**Fix.** A new list, `App\Support\PlatformPermissions`, names the platform permissions, and only a Super Admin can grant them. Designations (create and edit) and staff custom permissions refuse them with 403, and nothing is written.

### 3. Staff could be given another account's designation (medium on agency accounts, fixed)

Adding or editing a staff member accepted any designation ID. Staff take their permissions from the designation, so an agency could borrow another account's permission set. Staff can now use only the shared designations (Staff, Manager, Negotiator, Lister, Assistant) or the account's own. Anything else is a 404, with nothing written. (`StaffController::ensureDesignationUsable`)

### 4. Editing a contact without a middle name crashed (low, fixed)

`UserController::update` read `middle_name` and `address_line_2` without checking they were sent, so a form without them gave a 500 "Undefined array key". Both are now optional, as the validation already said.

**On staging and production:** none of these fixes needs a migration.

## Operations and the data they change

`+N` rows added, `~N` rows changed, `-N` rows removed. Each person told about an event gets an email log plus an in-app notice (`notification_logs` +2, `notifications` +1).

### Shared reference lists and platform settings

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Landlord adds a document type | landlord | 403 | nothing |
| Landlord renames a shared document type | landlord | 403 | nothing |
| Landlord deletes a shared document type | landlord | 403 | nothing |
| Landlord adds a note type | landlord | 403 | nothing |
| Landlord adds a tenancy type | landlord | 403 | nothing |
| Landlord adds a job type | landlord | 403 | nothing |
| Landlord adds an event type | landlord | 403 | nothing |
| Landlord adds a user category | landlord | 403 | nothing |
| Landlord changes platform business settings | landlord | 403 | nothing |
| Landlord edits an SMS template | landlord | 403 | nothing |
| Landlord adds a transaction category | landlord | 403 | nothing |
| Tenant adds a document type | tenant | 403 | nothing |
| Tenant renames a shared document type | tenant | 403 | nothing |
| Tenant deletes a shared document type | tenant | 403 | nothing |
| Tenant adds a note type | tenant | 403 | nothing |
| Tenant adds a tenancy type | tenant | 403 | nothing |
| Tenant adds a job type | tenant | 403 | nothing |
| Tenant adds an event type | tenant | 403 | nothing |
| Tenant adds a user category | tenant | 403 | nothing |
| Tenant changes platform business settings | tenant | 403 | nothing |
| Tenant edits an SMS template | tenant | 403 | nothing |
| Tenant adds a transaction category | tenant | 403 | nothing |
| Contractor adds a document type | contractor | 403 | nothing |
| Contractor renames a shared document type | contractor | 403 | nothing |
| Contractor deletes a shared document type | contractor | 403 | nothing |
| Contractor adds a note type | contractor | 403 | nothing |
| Contractor adds a tenancy type | contractor | 403 | nothing |
| Contractor adds a job type | contractor | 403 | nothing |
| Contractor adds an event type | contractor | 403 | nothing |
| Contractor adds a user category | contractor | 403 | nothing |
| Contractor changes platform business settings | contractor | 403 | nothing |
| Contractor edits an SMS template | contractor | 403 | nothing |
| Contractor adds a transaction category | contractor | 403 | nothing |
| Super Admin adds a document type | super admin | 302 | `document_types` +1 |
| Super Admin renames it | super admin | 302 | `document_types` ~1 |
| Super Admin deletes it | super admin | 302 | `document_types` -1 |

### Team features on a landlord account

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Landlord adds a designation | landlord | 403 | nothing |
| Landlord adds a branch | landlord | 403 | nothing |
| Landlord adds a staff member | landlord | 403 | nothing |
| Landlord creates a role | landlord | 403 | nothing |

### Designations, staff and permissions (agency account)

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Agency adds a designation with two permissions | agency owner | 302 | `designation_has_permissions` +2, `designations` +1 |
| Agency gives a designation the "edit staff role" platform permission | agency owner | 403 | nothing |
| Agency adds "edit staff role" to an existing designation | agency owner | 403 | nothing |
| Agency renames another agency's designation | agency owner | 403 | nothing |
| Agency deletes another agency's designation | agency owner | 403 | nothing |
| Agency adds staff with another agency's designation (and its permissions) | agency owner | 404 | nothing |
| Agency adds a staff member | agency owner | 302 | `account_users` +1, `model_has_roles` +1, `staff` +1, `users` +1 |
| Agency gives the staff member "edit staff role" directly | agency owner | 403 | nothing |
| Agency narrows the staff member to one permission | agency owner | 302 | `model_has_permissions` +1 |
| Agency moves the staff member onto another agency's designation | agency owner | 404 | nothing |
| Another agency edits this agency's staff member | other agency | 403 | nothing |
| Staff member edits the shared "Staff" role | staff | 403 | nothing |

### Contacts and profile

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Landlord quick-adds a contact | landlord | 200 | `account_users` +1, `model_has_roles` +1, `users` +1 |
| Landlord quick-adds a contact as Super Admin | landlord | 403 | nothing |
| Another landlord edits this landlord's contact | other landlord | 403 | nothing |
| Tenant edits a contact of the account | tenant | 403 | nothing |
| Landlord edits the contact | landlord | 302 | `users` ~1 |
| Another landlord removes this landlord's contact | other landlord | 403 | nothing |
| Landlord removes the contact from the account | landlord | 200 | `account_users` -1 |
| Landlord deletes their own login | landlord | 403 | nothing |
| Landlord changes password with the wrong current password | landlord | 302 | nothing |
| Landlord changes their password | landlord | 302 | `users` ~1 |

### Calendar, notifications and the tenancy chat

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Landlord books a viewing and invites the tenant | landlord | 200 | `event_responses` +1, `eventables` +2, `events` +1, `notification_logs` +2, `notifications` +1 |
| Landlord invites someone outside the account | landlord | 302 | nothing |
| Another landlord moves the event | other landlord | 403 | nothing |
| Tenant moves the landlord's event | tenant | 403 | nothing |
| View-only co-owner moves the event | portal co-owner (view) | 403 | nothing |
| Tenant cancels the landlord's event | tenant | 403 | nothing |
| Another landlord cancels the event | other landlord | 404 | nothing |
| Landlord moves the event a day later | landlord | 200 | `event_instance_changes` +3, `event_responses` ~1, `events` ~1, `notification_logs` +2, `notifications` +1 |
| Tenant accepts the invitation | tenant | 302 | `event_responses` ~1, `events` ~1 |
| Landlord cancels the event | landlord | 200 | `events` ~1, `notification_logs` +2, `notifications` +1 |
| Landlord marks the tenant's notification read | landlord | 404 | nothing |
| Tenant marks their notification read | tenant | 200 | `notifications` ~1 |
| Landlord marks all notifications read | landlord | 200 | nothing |
| Tenant changes the account-wide notification settings | tenant | 403 | nothing |
| Landlord changes the account time zone | landlord | 302 | `accounts` ~1 |
| Landlord writes in the tenancy chat | landlord | 302 | `conversation_reads` +1, `conversations` ~1, `messages` +1, `notifications` +1 |
| Tenant replies in the tenancy chat | tenant | 302 | `conversation_reads` +1, `conversations` ~1, `messages` +1, `notifications` +1 |
| Another landlord writes in the chat | other landlord | 404 | nothing |
| View-only co-owner writes in the tenancy chat | portal co-owner (view) | 404 | nothing |
| Tenant reports the chat to support | tenant | 302 | nothing |

## Notes (not changed)

- **Shared lists and platform settings were already locked.** Document, note, tenancy, job and event types, user categories, transaction categories, SMS templates and business settings refuse landlords, tenants and contractors (403, nothing written). Only Super Admin changes them.
- **Designation titles are unique across the whole platform.** On an agency account, one agency using "Lettings Manager" stops every other agency from using that title, and shows that the name exists. Fixing it needs a migration (a unique index on `account_id` + `title` instead of `title`). It doesn't affect landlord accounts, so it's left for when agencies launch.
- **A landlord removing a contact removes the membership, not the login.** Only Super Admin deletes a user (`account_users` -1).
- **Reporting a chat** sends an email to support and writes nothing.
- **Marking all notifications read** only touches the user's own unread notices in the current account. The landlord had none, so nothing changed.

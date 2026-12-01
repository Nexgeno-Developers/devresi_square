# Operations and data pass – Part 2: properties, owners, documents, notes, uploads

Run on 27 Nov 2026 on local `resi/head`, against the isolated database `resisquare_qa_suite`. Plan and method: [ops-data-plan.md](ops-data-plan.md).

Test: `tests/Feature/Operations/Part2PropertiesOwnersDocumentsNotesTest.php` (5 tests, 47 operations). Every data change below is pinned in the test.

Roles used: the landlord (account owner), a second landlord with their own account, a co-owner invited to one property with view-only access, and a tenant.

## Result

| | |
|---|---|
| Operations run | 47 |
| Correct first time | 41 |
| Fixed | 6, all from one access bug (below) |
| Refused as expected, no data changed | 23 |

## The bug: invited co-owners could run the whole account (critical, fixed)

When a landlord added a contact with the **Owner** role and gave them view-only access to one property, the app saved that person as a **workspace owner** of the account, not a portal user. From then on they had the same access as the landlord. In the test, a "view-only" co-owner archived a property they had never been given.

**Cause.** `PortalAccessService::grantPropertyAccess` copied the property-level type `owner` into the account membership. In the account, `owner` means the person who runs the workspace.

**Fixes:**
1. **Property access no longer changes someone's place in the workspace.** An owner of one property is saved as an *owner contact*, a portal user limited to the properties they were given. People who already run the workspace (owner, admin, staff) keep their membership. (`PortalAccessService::grantPropertyAccess`)
2. **Migration `2026_11_27_120000_demote_property_co_owners_to_owner_contacts` repairs existing data.** It only changes memberships that came from a property invite (an `owner` property access row) and don't belong to the account's own owner. It changed nothing on either local database. It logs any rows it changes, and it cannot be undone, because undoing it would reopen the hole.
3. **Portal users can no longer add, archive, restore or delete properties, or change who owns a property**, even when their membership is right. Before, these routes only checked that the property was in the same account, so any portal user could use them. The routes changed are `admin/properties/store`, `quick-store`, `delete`, `restore`, `bulk-restore`, `force-delete`, `bulk-force-delete` and `bulk-action`, plus every owner-group write route.
4. **Archiving one property now needs the "delete properties" permission**, the same as bulk archive. Before, a team member without that permission could archive properties one at a time. (`PropertyController::destroy`)

**On staging and production:** run `php artisan migrate`. Then check the log for "Co-owners demoted": each row listed was someone who had full access to an account they were only invited to view. It's worth looking at what they changed.

## Operations and the data they change

`+N` rows added, `~N` rows changed, `-N` rows removed.

### Properties

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Quick add property, step 1 (address) | landlord | 200 | `properties` +1 |
| Quick add the same address again | landlord | 302 with error | nothing |
| Quick add property, step 2 (type) | landlord | 200 | `properties` ~1 |
| Edit property | landlord | 302 | `properties` ~1 (postcode saved in capitals) |
| Another landlord edits this property | other landlord | 403 | nothing |
| View-only co-owner edits the property | co-owner | refused | nothing |
| View-only co-owner deletes the property | co-owner | 403 (**was 200, fixed**) | nothing |
| View-only co-owner bulk-archives the property | co-owner | 403 (**fixed**) | nothing |
| Another landlord deletes this property | other landlord | 403 | nothing |
| Delete (archive) property | landlord | 200 | `properties` ~1 (archived, can be restored) |
| Another landlord restores this property | other landlord | 404 | nothing |
| Restore property | landlord | 302 | `properties` ~1 |
| Bulk archive two properties | landlord | 200 | `properties` ~2 |
| Bulk restore two properties | landlord | 302 | `properties` ~2 |
| Permanently delete without typing DELETE | landlord | 302 with error | nothing |
| Another landlord permanently deletes this property | other landlord | 404 | nothing |
| Permanently delete an archived property | landlord | 302 | `properties` -1 |
| Bulk "delete" a live property | landlord | 200 | `properties` -1 (see notes) |
| Tenant quick-adds a property | tenant | 403 | nothing |
| View-only co-owner quick-adds a property | co-owner | 403 (**fixed**) | nothing |

### Owners

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Add an owner group | landlord | 200 | `owner_group` +1, `owner_group_users` +1 |
| Edit the owner group | landlord | 200 | `owner_group` ~1, `owner_group_users` ~1 |
| Set the main owner | landlord | 200 | `owner_group_users` ~1 |
| View-only co-owner edits the owner group | co-owner | 403 (**was 200 and replaced the owners, fixed**) | nothing |
| Another landlord deletes the owner group | other landlord | 404 | nothing |
| Delete the only owner group | landlord | 422 "A property needs at least one owner." | nothing |
| Delete one of two owner groups | landlord | 302 | `owner_group` ~1, `owner_group_users` ~1 (soft-deleted, records who did it) |

### Uploads, documents, notes

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Upload a PDF | landlord | 200 | `uploads` +1 (stamped with the account) |
| Upload a .php file | landlord | 422 | nothing |
| Note image upload with an .html file | landlord | refused | nothing |
| Another landlord previews this landlord's upload | other landlord | 200, empty list | nothing |
| Another landlord deletes this landlord's upload | other landlord | 403 | nothing |
| Add a document to the property | landlord | 200 | `documents` +1 |
| Another landlord attaches this landlord's upload to their own property | other landlord | 422 | nothing |
| Share the document with the tenant | landlord | 200 | `documents` ~1 |
| View-only co-owner deletes the document | co-owner | 403 | nothing |
| Another landlord deletes the document | other landlord | 403 | nothing |
| Delete the document | landlord | 200 | `documents` ~1 (soft-deleted) |
| Add a note | landlord | 200 | `notes` +1 (script tags removed) |
| Edit the note | landlord | 200 | `notes` ~1 |
| Another landlord edits this landlord's note | other landlord | 403 | nothing |
| View-only co-owner adds a note | co-owner | 403 | nothing |
| Delete the note | landlord | 200 | `notes` -1 |
| Delete the upload | landlord | 200 | `uploads` ~1 (soft-deleted) |

### Co-owner invite (the bug above)

| Operation | Role | Result | Data changed |
|---|---|---|---|
| Add contact (co-owner), step 1: role | landlord | 200 | `users` +1, `model_has_roles` +1, `account_users` +1 (owner contact) |
| Add contact (co-owner), step 3: view access to one property | landlord | 200 | `property_participants` +1, `users` ~1, invite email `notification_logs` +1, in-app notice `notifications` +1, set-password link `password_reset_tokens` +1. The membership stays **owner contact** (was changed to workspace owner before the fix). |
| Invited co-owner deletes a property they were not given | co-owner | 403 (**was 200, fixed**) | nothing |

## Notes (not changed)

- **Bulk "delete" on the property list removes live properties for good** (`action=delete`). It needs no typed confirmation and doesn't archive first. The single "permanently delete" option only works on archived properties and needs you to type DELETE. Consider making bulk delete archive, or asking for the same confirmation.
- Document, upload and owner-group deletes are soft deletes (recoverable in the database). Note deletes are permanent.
- "Edit property" by a view-only co-owner is refused by the edit-permission check and changed nothing. Co-owners given **full** access can still edit their own properties, as intended.
- Not covered here: the full multi-step property form (`admin/properties/store` and `save-form`), which is the older agency path, and the property wizard, which is switched off. Both now refuse portal users.

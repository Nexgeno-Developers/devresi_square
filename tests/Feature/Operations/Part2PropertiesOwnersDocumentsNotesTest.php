<?php

namespace Tests\Feature\Operations;

use App\Models\Document;
use App\Models\Notes;
use App\Models\Property;
use App\Models\Upload;
use App\Models\User;
use App\Services\Saas\PortalAccessService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\Concerns\RecordsDataChanges;
use Tests\TestCase;

/**
 * Operations data pass, Part 2: properties, owners, documents, notes and uploads.
 * See docs/qa/ops-data-part2-properties-owners-documents-notes.md.
 */
class Part2PropertiesOwnersDocumentsNotesTest extends TestCase
{
    use DatabaseTransactions;
    use OperationFixtures;
    use RecordsDataChanges;

    protected string $opsReportFile = 'part2';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        Storage::fake('public');
        $this->seedRoles();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_property_add_edit_archive_restore_and_delete(): void
    {
        [$owner, $account] = $this->freshLandlord();
        $country = (int) DB::table('countries')->value('id');

        [$step1, $changes] = $this->operation('Quick add property, step 1 (address)', 'landlord', fn () => $this->as($owner, $account)
            ->post(route('admin.properties.quick_store'), ['step' => 1, 'line_1' => '5 Quick Lane', 'city' => 'York', 'country' => $country, 'postcode' => 'YO1 7HH']));
        $step1->assertOk();
        $property = Property::query()->where('account_id', $account->id)->where('line_1', '5 Quick Lane')->firstOrFail();
        $this->assertChanges(['properties' => '+1'], $changes);

        [$dup, $changes] = $this->operation('Quick add the same address again', 'landlord', fn () => $this->as($owner, $account)
            ->post(route('admin.properties.quick_store'), ['step' => 1, 'line_1' => '5 Quick Lane', 'city' => 'York', 'country' => $country, 'postcode' => 'YO1 7HH']));
        $dup->assertSessionHasErrors('line_1');
        $this->assertNoDataChanged($changes);

        [$step2, $changes] = $this->operation('Quick add property, step 2 (type)', 'landlord', fn () => $this->as($owner, $account)
            ->post(route('admin.properties.quick_store'), ['step' => 2, 'property_id' => $property->id, 'property_type' => 'residential', 'specific_property_type' => 'flat']));
        $step2->assertOk();
        $this->assertChanges(['properties' => '~1'], $changes);

        $edit = [
            'line_1' => '5 Quick Lane', 'city' => 'York', 'postcode' => 'yo1 7hh', 'country' => $country,
            'specific_property_type' => 'house', 'bedroom' => 3, 'bathroom' => 1, 'reception' => 1,
            'letting_current_status' => 'available', 'letting_price' => 1200, 'currency' => 'GBP',
        ];
        [$update, $changes] = $this->operation('Edit property', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.properties.update', $property->id), $edit));
        $this->assertContains($update->getStatusCode(), [200, 302]);
        $this->assertSame('YO1 7HH', $property->fresh()->postcode);
        $this->assertSame('3', (string) $property->fresh()->bedroom);
        $this->assertChanges(['properties' => '~1'], $changes);

        [$other, $otherAccount] = $this->freshLandlord();
        [$cross, $changes] = $this->operation('Another landlord edits this property', 'other landlord', fn () => $this->as($other, $otherAccount)
            ->post(route('admin.properties.update', $property->id), ['line_1' => 'Hijacked'] + $edit));
        $this->assertContains($cross->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        $coOwner = $this->portalUser($account, $property, 'owner');
        [$portalEdit, $changes] = $this->operation('View-only co-owner edits the property', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)
            ->post(route('admin.properties.update', $property->id), ['line_1' => 'Co-owner edit'] + $edit));
        $this->assertContains($portalEdit->getStatusCode(), [302, 403]);
        $this->assertSame('5 Quick Lane', $property->fresh()->line_1);
        $this->assertNoDataChanged($changes);

        [$portalDelete, $changes] = $this->operation('View-only co-owner deletes the property', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)
            ->post(route('admin.properties.delete', $property->id)));
        $this->assertContains($portalDelete->getStatusCode(), [302, 403]);
        $this->assertFalse($property->fresh()->trashed(), 'A view-only co-owner must not be able to delete the property.');
        $this->assertNoDataChanged($changes);

        [$portalBulk, $changes] = $this->operation('View-only co-owner bulk-archives the property', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)
            ->postJson(route('admin.properties.bulk-action'), ['action' => 'archive', 'ids' => [$property->id]]));
        $this->assertContains($portalBulk->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes);

        [$crossDelete, $changes] = $this->operation('Another landlord deletes this property', 'other landlord', fn () => $this->as($other, $otherAccount)
            ->post(route('admin.properties.delete', $property->id)));
        $this->assertContains($crossDelete->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$delete, $changes] = $this->operation('Delete (archive) property', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.properties.delete', $property->id)));
        $delete->assertOk();
        $this->assertTrue($property->fresh()->trashed());
        $this->assertChanges(['properties' => '~1'], $changes);

        [$crossRestore, $changes] = $this->operation('Another landlord restores this property', 'other landlord', fn () => $this->as($other, $otherAccount)
            ->post(route('admin.properties.restore', $property->id)));
        $this->assertContains($crossRestore->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$restore, $changes] = $this->operation('Restore property', 'landlord', fn () => $this->as($owner, $account)->post(route('admin.properties.restore', $property->id)));
        $restore->assertRedirect();
        $this->assertFalse($property->fresh()->trashed());
        $this->assertChanges(['properties' => '~1'], $changes);

        $second = $this->property($account, $owner);
        [$bulkArchive, $changes] = $this->operation('Bulk archive two properties', 'landlord', fn () => $this->as($owner, $account)
            ->postJson(route('admin.properties.bulk-action'), ['action' => 'archive', 'ids' => [$property->id, $second->id]]));
        $bulkArchive->assertOk()->assertJson(['affected' => 2]);
        $this->assertChanges(['properties' => '~2'], $changes);

        [$bulkRestore, $changes] = $this->operation('Bulk restore two properties', 'landlord', fn () => $this->as($owner, $account)
            ->post(route('admin.properties.bulk-restore'), ['property_ids' => [$property->id, $second->id]]));
        $bulkRestore->assertRedirect();
        $this->assertChanges(['properties' => '~2'], $changes);

        $this->as($owner, $account)->post(route('admin.properties.delete', $second->id))->assertOk();
        [$noConfirm, $changes] = $this->operation('Permanently delete without typing DELETE', 'landlord', fn () => $this->as($owner, $account)
            ->delete(route('admin.properties.force-delete', $second->id)));
        $noConfirm->assertSessionHasErrors('confirmation');
        $this->assertNoDataChanged($changes);

        [$crossForce, $changes] = $this->operation('Another landlord permanently deletes this property', 'other landlord', fn () => $this->as($other, $otherAccount)
            ->delete(route('admin.properties.force-delete', $second->id), ['confirmation' => 'DELETE']));
        $this->assertContains($crossForce->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$force, $changes] = $this->operation('Permanently delete an archived property', 'landlord', fn () => $this->as($owner, $account)
            ->delete(route('admin.properties.force-delete', $second->id), ['confirmation' => 'DELETE']));
        $force->assertRedirect();
        $this->assertNull(Property::withTrashed()->find($second->id));
        $this->assertChanges(['properties' => '-1'], $changes);

        $third = $this->property($account, $owner);
        [$bulkDelete, $changes] = $this->operation('Bulk "delete" a live property', 'landlord', fn () => $this->as($owner, $account)
            ->postJson(route('admin.properties.bulk-action'), ['action' => 'delete', 'ids' => [$third->id]]));
        $bulkDelete->assertOk();
        $this->assertNull(Property::withTrashed()->find($third->id), 'Bulk "delete" removes a live property for good, with no DELETE confirmation.');
        $this->assertChanges(['properties' => '-1'], $changes);

        $tenant = $this->portalUser($account, $property, 'tenant');
        [$tenantAdd, $changes] = $this->operation('Tenant quick-adds a property', 'tenant', fn () => $this->as($tenant, $account)
            ->post(route('admin.properties.quick_store'), ['step' => 1, 'line_1' => '9 Tenant Way', 'city' => 'York', 'country' => $country]));
        $this->assertContains($tenantAdd->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes);

        [$coOwnerAdd, $changes] = $this->operation('View-only co-owner quick-adds a property', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)
            ->post(route('admin.properties.quick_store'), ['step' => 1, 'line_1' => '9 Owner Way', 'city' => 'York', 'country' => $country]));
        $this->assertContains($coOwnerAdd->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes);
    }

    public function test_owner_groups(): void
    {
        [$owner, $account] = $this->freshLandlord();
        $property = $this->property($account, $owner);
        $coOwner = $this->portalUser($account, $property, 'owner');

        [$create, $changes] = $this->operation('Add an owner group', 'landlord', fn () => $this->as($owner, $account)->postJson(route('admin.owner-groups.store_group'), [
            'property_id' => $property->id, 'user_id' => [$owner->id], 'is_main' => $owner->id,
            'purchased_date' => '2020-01-01', 'status' => 'active',
        ]));
        $create->assertOk();
        $group = DB::table('owner_group')->where('property_id', $property->id)->orderByDesc('id')->first();
        $this->assertNotNull($group);
        $this->assertChanges(['owner_group' => '+1', 'owner_group_users' => '+1'], $changes);

        [$update, $changes] = $this->operation('Edit the owner group', 'landlord', fn () => $this->as($owner, $account)->postJson(route('admin.owner-groups.update_group', $group->id), [
            'property_id' => $property->id, 'user_id' => [$owner->id], 'is_main' => $owner->id,
            'purchased_date' => '2019-06-01', 'status' => 'active',
        ]));
        $update->assertOk();
        $this->assertChanges(['owner_group' => '~1', 'owner_group_users' => '~1'], $changes);

        [$main, $changes] = $this->operation('Set the main owner', 'landlord', fn () => $this->as($owner, $account)->postJson(route('admin.owner-groups.updateMain', $group->id), [
            'user_id' => $owner->id, 'owner_group_id' => $group->id,
        ]));
        $main->assertOk()->assertJson(['status' => true]);
        $this->assertChanges(['owner_group_users' => '*'], $changes);

        [$portal, $changes] = $this->operation('View-only co-owner edits the owner group', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)->postJson(route('admin.owner-groups.update_group', $group->id), [
            'property_id' => $property->id, 'user_id' => [$coOwner->id], 'is_main' => $coOwner->id,
            'purchased_date' => '2019-06-01', 'status' => 'active',
        ]));
        $this->assertContains($portal->getStatusCode(), [302, 403], 'A view-only co-owner must not change who owns the property.');
        $this->assertNoDataChanged($changes);

        [$other, $otherAccount] = $this->freshLandlord();
        [$cross, $changes] = $this->operation('Another landlord deletes the owner group', 'other landlord', fn () => $this->as($other, $otherAccount)
            ->postJson(route('admin.owner-groups.delete_group', $group->id)));
        $this->assertContains($cross->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$last, $changes] = $this->operation('Delete the only owner group', 'landlord', fn () => $this->as($owner, $account)->postJson(route('admin.owner-groups.delete_group', $group->id)));
        $last->assertStatus(422)->assertJson(['message' => 'A property needs at least one owner.']);
        $this->assertNoDataChanged($changes);

        $this->as($owner, $account)->postJson(route('admin.owner-groups.store_group'), [
            'property_id' => $property->id, 'user_id' => [$coOwner->id], 'is_main' => $coOwner->id,
            'purchased_date' => '2015-01-01', 'sold_date' => '2018-12-31', 'status' => 'inactive',
        ])->assertOk()->assertJson(['status' => true]);
        [$delete, $changes] = $this->operation('Delete one of two owner groups', 'landlord', fn () => $this->as($owner, $account)->postJson(route('admin.owner-groups.delete_group', $group->id)));
        $this->assertContains($delete->getStatusCode(), [200, 302]);
        $this->assertChanges(['owner_group' => '~1', 'owner_group_users' => '~1'], $changes, 'Soft-deleted with who deleted it.');
    }

    public function test_uploads_documents_and_notes(): void
    {
        [$owner, $account] = $this->freshLandlord();
        $property = $this->property($account, $owner);
        [$other, $otherAccount] = $this->freshLandlord();
        $otherProperty = $this->property($otherAccount, $other);
        $coOwner = $this->portalUser($account, $property, 'owner');

        [$upload, $changes] = $this->operation('Upload a PDF', 'landlord', fn () => $this->as($owner, $account)
            ->post('/aiz-uploader/upload', ['aiz_file' => UploadedFile::fake()->create('gas.pdf', 50, 'application/pdf')]));
        $upload->assertOk();
        $this->assertChanges(['uploads' => '+1'], $changes);
        $uploadId = (int) Upload::query()->where('user_id', $owner->id)->max('id');
        $this->assertSame($account->id, (int) Upload::find($uploadId)->account_id);

        [$php, $changes] = $this->operation('Upload a .php file', 'landlord', fn () => $this->as($owner, $account)
            ->post('/aiz-uploader/upload', ['aiz_file' => UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;')]));
        $this->assertContains($php->getStatusCode(), [200, 422]);
        $this->assertNoDataChanged($changes, 'A PHP file must be refused.');

        [$noteImage, $changes] = $this->operation('Note image upload with an .html file', 'landlord', fn () => $this->as($owner, $account)
            ->post(route('notes.upload_image'), ['file' => UploadedFile::fake()->createWithContent('x.html', '<script>alert(1)</script>')]));
        $this->assertNoDataChanged($changes, 'The note image upload must refuse non-images.');
        $this->assertNotSame(200, $noteImage->getStatusCode());

        [$peek, $changes] = $this->operation("Another landlord previews this landlord's upload", 'other landlord', fn () => $this->as($other, $otherAccount)
            ->post('/aiz-uploader/get_file_by_ids', ['ids' => (string) $uploadId]));
        $this->assertSame([], $peek->json() ?? [], 'No file details from another account.');
        $this->assertNoDataChanged($changes);

        [$crossUpload, $changes] = $this->operation("Another landlord deletes this landlord's upload", 'other landlord', fn () => $this->as($other, $otherAccount)
            ->delete(route('aiz_uploader.destroy', $uploadId)));
        $this->assertContains($crossUpload->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        $typeId = (int) DB::table('document_types')->value('id');
        [$save, $changes] = $this->operation('Add a document to the property', 'landlord', fn () => $this->as($owner, $account)->postJson(route('admin.documents.save'), [
            'documentable_type' => Property::class, 'documentable_id' => $property->id, 'upload_ids' => (string) $uploadId,
            'title' => 'Gas safety', 'document_type_id' => $typeId,
        ]));
        $save->assertOk();
        $this->assertChanges(['documents' => '+1'], $changes);
        $document = Document::query()->where('documentable_id', $property->id)->latest('id')->firstOrFail();

        [$crossAttach, $changes] = $this->operation("Another landlord attaches this landlord's upload to their own property", 'other landlord', fn () => $this->as($other, $otherAccount)->postJson(route('admin.documents.save'), [
            'documentable_type' => Property::class, 'documentable_id' => $otherProperty->id, 'upload_ids' => (string) $uploadId,
            'title' => 'Stolen', 'document_type_id' => $typeId,
        ]));
        $this->assertContains($crossAttach->getStatusCode(), [403, 404, 422]);
        $this->assertNoDataChanged($changes);

        [$share, $changes] = $this->operation('Share the document with the tenant', 'landlord', fn () => $this->as($owner, $account)->postJson(route('admin.documents.share', $document->id), ['share_with_tenant' => true]));
        $this->assertContains($share->getStatusCode(), [200, 302]);
        $this->assertChanges(['documents' => '~1'], $changes);

        [$portalDoc, $changes] = $this->operation('View-only co-owner deletes the document', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)->postJson(route('admin.documents.delete', $document->id)));
        $this->assertContains($portalDoc->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes);

        [$crossDoc, $changes] = $this->operation('Another landlord deletes the document', 'other landlord', fn () => $this->as($other, $otherAccount)->postJson(route('admin.documents.delete', $document->id)));
        $this->assertContains($crossDoc->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$deleteDoc, $changes] = $this->operation('Delete the document', 'landlord', fn () => $this->as($owner, $account)->postJson(route('admin.documents.delete', $document->id)));
        $deleteDoc->assertOk();
        $this->assertChanges(['documents' => '~1'], $changes, 'Documents are soft-deleted.');

        $noteType = (int) DB::table('note_types')->value('id');
        [$note, $changes] = $this->operation('Add a note', 'landlord', fn () => $this->as($owner, $account)->postJson(route('admin.notes.save'), [
            'noteable_type' => Property::class, 'noteable_id' => $property->id, 'note_type_id' => $noteType,
            'content' => '<p>Boiler serviced</p><script>alert(1)</script>',
        ]));
        $note->assertOk();
        $this->assertChanges(['notes' => '+1'], $changes);
        $saved = Notes::query()->where('noteable_id', $property->id)->latest('id')->firstOrFail();
        $this->assertStringNotContainsString('<script', $saved->content, 'Note HTML is cleaned.');

        [$editNote, $changes] = $this->operation('Edit the note', 'landlord', fn () => $this->as($owner, $account)->postJson(route('admin.notes.save'), [
            'noteable_type' => Property::class, 'noteable_id' => $property->id, 'note_type_id' => $noteType,
            'content' => 'Boiler serviced and certified', 'note_id' => $saved->id,
        ]));
        $editNote->assertOk();
        $this->assertChanges(['notes' => '~1'], $changes);

        [$crossNote, $changes] = $this->operation("Another landlord edits this landlord's note", 'other landlord', fn () => $this->as($other, $otherAccount)->postJson(route('admin.notes.save'), [
            'noteable_type' => Property::class, 'noteable_id' => $property->id, 'note_type_id' => $noteType,
            'content' => 'Overwritten', 'note_id' => $saved->id,
        ]));
        $this->assertContains($crossNote->getStatusCode(), [403, 404]);
        $this->assertNoDataChanged($changes);

        [$portalNote, $changes] = $this->operation('View-only co-owner adds a note', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)->postJson(route('admin.notes.save'), [
            'noteable_type' => Property::class, 'noteable_id' => $property->id, 'note_type_id' => $noteType, 'content' => 'Co-owner note',
        ]));
        $this->assertContains($portalNote->getStatusCode(), [302, 403]);
        $this->assertNoDataChanged($changes);

        [$deleteNote, $changes] = $this->operation('Delete the note', 'landlord', fn () => $this->as($owner, $account)->postJson(route('admin.notes.delete', $saved->id)));
        $deleteNote->assertOk();
        $this->assertChanges(['notes' => '-1'], $changes);

        [$deleteUpload, $changes] = $this->operation('Delete the upload', 'landlord', fn () => $this->as($owner, $account)->delete(route('aiz_uploader.destroy', $uploadId)));
        $this->assertContains($deleteUpload->getStatusCode(), [200, 302]);
        $this->assertChanges(['uploads' => '~1'], $changes, 'Uploads are soft-deleted.');
    }

    public function test_inviting_a_co_owner_gives_portal_access_not_the_workspace(): void
    {
        [$owner, $account] = $this->freshLandlord();
        $property = $this->property($account, $owner);
        $elsewhere = $this->property($account, $owner);
        $ownerRole = Role::findByName('Owner')->id;
        $as = fn () => $this->as($owner, $account);

        [, $changes] = $this->operation('Add contact (co-owner), step 1: role', 'landlord', fn () => $as()->post(route('admin.users.store'), ['step' => 1, 'role_ids' => [$ownerRole]]));
        $coOwner = User::query()->latest('id')->firstOrFail();
        $this->assertChanges(['account_users' => '+1', 'model_has_roles' => '+1', 'users' => '+1'], $changes);

        $as()->post(route('admin.users.store'), [
            'step' => 2, 'user_id' => $coOwner->id, 'role_ids' => [$ownerRole], 'first_name' => 'Co', 'last_name' => 'Owner',
            'phone' => '07700900111', 'email' => 'co-'.uniqid().'@example.com', 'address_line_1' => '1 St', 'postcode' => 'LS1 1AA', 'city' => 'Leeds',
        ])->assertOk();

        [, $changes] = $this->operation('Add contact (co-owner), step 3: view access to one property', 'landlord', fn () => $as()->post(route('admin.users.store'), [
            'step' => 3, 'user_id' => $coOwner->id, 'role_ids' => [$ownerRole], 'selected_properties' => [$property->id],
            'can_login' => 1, 'portal_access_level' => 'view',
        ]));
        $membership = DB::table('account_users')->where('account_id', $account->id)->where('user_id', $coOwner->id)->first();
        $this->assertSame('owner_contact', $membership->member_type, 'A co-owner is a portal contact, not a workspace owner.');
        $this->assertTrue(app(PortalAccessService::class)->isPortalUser($coOwner, $account->id));
        $this->assertSame(1, DB::table('property_participants')->where('user_id', $coOwner->id)->where('property_id', $property->id)->count());
        $this->assertArrayHasKey('property_participants', $changes);

        [$denied, $changes] = $this->operation('Invited co-owner deletes a property they were not given', 'portal co-owner (view)', fn () => $this->as($coOwner, $account)
            ->post(route('admin.properties.delete', $elsewhere->id)));
        $denied->assertForbidden();
        $this->assertFalse($elsewhere->fresh()->trashed());
        $this->assertNoDataChanged($changes);
    }

    public function test_the_migration_demotes_co_owners_saved_as_workspace_owners(): void
    {
        [$owner, $account] = $this->freshLandlord();
        $property = $this->property($account, $owner);
        $coOwner = $this->makeUser('Owner');
        DB::table('account_users')->insert(['account_id' => $account->id, 'user_id' => $coOwner->id, 'member_type' => 'owner', 'access_level' => 'view', 'can_login' => 1, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('property_participants')->insert(['account_id' => $account->id, 'property_id' => $property->id, 'user_id' => $coOwner->id, 'participant_type' => 'owner', 'access_level' => 'view', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

        (require database_path('migrations/2026_11_27_120000_demote_property_co_owners_to_owner_contacts.php'))->up();

        $this->assertSame('owner_contact', DB::table('account_users')->where('user_id', $coOwner->id)->value('member_type'));
        $this->assertSame('owner', DB::table('account_users')->where('account_id', $account->id)->where('user_id', $owner->id)->value('member_type'), 'The account owner is untouched.');
    }
}

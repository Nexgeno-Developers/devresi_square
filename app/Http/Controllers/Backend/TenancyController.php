<?php

namespace App\Http\Controllers\Backend;

use App\Models\Tenancy;
use App\Models\Property;
use App\Models\Offer;
use App\Models\User;
use App\Models\TenantMember;
use App\Models\TenancyType;
use App\Models\TenancySubStatus;
use App\Models\PropertyManagerTenancy;
use App\Models\RentInvoice;
use App\Models\EmailTemplate;
use App\Services\Portal\TenantInviteMailer;
use App\Services\Saas\PortalAccessService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Enums\CrmNotificationEvent;
use App\Services\Notifications\CrmNotificationService;
use Illuminate\Support\Facades\Gate;

class TenancyController
{
    public function updateRightToRent(Request $request, Tenancy $tenancy, TenantMember $member)
    {
        abort_unless((int) $tenancy->account_id === (int) current_account_id(), 404);
        abort_unless((int) $member->tenancy_id === (int) $tenancy->id, 404);
        $validated = $request->validate([
            'right_to_rent_required' => ['nullable', 'boolean'],
            'right_to_rent_checked_at' => ['nullable', 'date'],
            'right_to_rent_follow_up_due_at' => ['nullable', 'date', 'after:right_to_rent_checked_at'],
        ]);
        $member->update([
            'right_to_rent_required' => $request->boolean('right_to_rent_required'),
            'right_to_rent_checked_at' => $validated['right_to_rent_checked_at'] ?? null,
            'right_to_rent_follow_up_due_at' => $validated['right_to_rent_follow_up_due_at'] ?? null,
        ]);

        return back()->with('success', 'Right to rent follow-up record updated.');
    }


    // Display a list of all active tenancies for a specific property
    public function index($propertyId)
    {
        $property = Property::findOrFail($propertyId);
        ensureModelBelongsToCurrentAccount($property);

        Gate::authorize('viewAny', Tenancy::class);

        // Keep the legacy property-tenancies URL, but render it through the
        // property control centre. The old standalone tab was a partial view
        // (and therefore omitted the application layout and its interactions).
        return redirect()->route('admin.properties.index', [
            'property_id' => $property->id,
            'tabname' => 'tenancy',
        ]);
    }

    // Global tenancies listing
    public function all(Request $request)
    {
        Gate::authorize('viewAny', Tenancy::class);

        $query = Tenancy::with(['property', 'tenantMembers.user', 'tenancyType', 'tenancySubStatus', 'correctionRequests' => fn ($query) => $query->pending()])
            ->when(! bypasses_account_scope(), fn ($query) => $query->forAccount(current_account_id()))
            ->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $tenancies = $query->paginate(20);
        return view('backend.tenancies.index', compact('tenancies'));
    }

    // Show the form for creating a new tenancy
    public function create(Request $request)
    {
        Gate::authorize('create', Tenancy::class);

        $tenants = $this->usersWithRoleForCurrentAccount('Tenant')->get();
        $property_managers = $this->usersWithRoleForCurrentAccount('Property Manager')->get();
        $tenancyTypes = TenancyType::all();
        $tenancySubStatuses = TenancySubStatus::all();
        $propertyId = $request->query('property_id');
        if ($propertyId) {
            $property = Property::findOrFail($propertyId);
            ensureModelBelongsToCurrentAccount($property);
        }

        $properties = Property::query()
            ->when(! bypasses_account_scope(), fn ($query) => $query->forAccount(current_account_id()))
            ->orderBy('line_1')
            ->get();

        $payload = compact('tenants', 'property_managers', 'tenancyTypes', 'tenancySubStatuses', 'propertyId', 'properties');

        if ($request->ajax()) {
            return view('backend.tenancies._create-form', $payload);
        }

        return view('backend.tenancies.create', $payload);
    }


    // Store a newly created tenancy
    public function store(Request $request)
    {
        Gate::authorize('create', Tenancy::class);

        // Validate the incoming request
        $validated = $request->validate([
            'property_id' => 'required|exists:properties,id',
            'offer_id' => 'nullable|exists:offers,id',
            'status' => 'required|in:Active,Archived,Archive',
            // 'sub_status' => 'nullable|string|max:255',
            'move_in' => 'required|date',
            'move_out' => 'nullable|date|after_or_equal:move_in',
            'tenancy_renewal_confirm_date' => 'nullable|date', // Assuming it's a date format
            'extension_date' => 'nullable|date',
            'rent' => 'required|numeric', // Renamed from 'price' to 'rent' to match the model
            'deposit' => 'required|numeric',
            'deposit_type' => 'nullable|string|max:255', // Adjusting validation based on possible values for 'deposit_type'
            'deposit_number' => 'nullable|string|max:255',
            'frequency' => 'nullable|in:Monthly,Weekly',
            'rent_due_day' => 'nullable|integer|min:1|max:28',
            'tenancy_sub_status_id' => 'nullable|exists:tenancy_sub_statuses,id', // Assuming foreign key relationship
            'tenancy_type_id' => 'nullable|exists:tenancy_types,id', // Assuming foreign key relationship
            'deposit_held_by' => 'nullable|string|max:255',
            'deposit_service' => 'nullable|string|max:255',
            'tds_dps_number' => 'nullable|string|max:155',
            'reference_number' => 'nullable|string|max:155',
            'deposit_scheme' => 'nullable|string|max:155',
            // 'periodic' => 'nullable|boolean', // Assuming it's a boolean field
            // 'rolling_contract' => 'nullable|boolean', // Assuming it's a boolean field
            // 'renewal_exempt' => 'nullable|boolean', // Assuming it's a boolean field
            'term_months' => 'nullable|integer',
            'term_days' => 'nullable|integer',
            'deposit_received_at' => 'nullable|date',
            'deposit_protected_at' => 'nullable|date',
            'prescribed_information_sent_at' => 'nullable|date',
            'written_terms_sent_at' => 'nullable|date',
            'user_id' => 'required|array', // Validate that the user_id is an array
            'user_id.*' => 'exists:users,id', // Ensure each user_id exists in the users table

            'is_main_person' => [
                'required',
                'integer',
                Rule::in($request->input('user_id', [])),
            ],
            'property_manager' => 'nullable|array', // Ensure property_manager is an array (nullable)
            'property_manager.*' => 'exists:users,id', // Ensure each property manager exists in the users table
        ]);

        if (($validated['status'] ?? null) === 'Archive') {
            $validated['status'] = 'Archived';
        }

        $property = Property::findOrFail($validated['property_id']);
        ensureModelBelongsToCurrentAccount($property);
        $validated['account_id'] = current_account_id();
        $this->ensureRoleUsersAreAccessible($validated['user_id'], 'Tenant', 'user_id');
        $this->ensureRoleUsersAreAccessible($validated['property_manager'] ?? [], 'Property Manager', 'property_manager');
        $this->ensureOfferMatchesProperty($validated['offer_id'] ?? null, $property);

        // A new Active let replaces the previous one and closes that household's portal login.
        if ($validated['status'] === 'Active') {
            $displaced = Tenancy::query()
                ->where('property_id', $validated['property_id'])
                ->when(! bypasses_account_scope(), fn ($query) => $query->forAccount(current_account_id()))
                ->where('status', 'Active')
                ->get();

            foreach ($displaced as $previous) {
                $previous->update(['status' => 'Archived']);
                app(PortalAccessService::class)->closePortalForEndedTenancy($previous);
            }
        }
        
        // Create a new tenancy
        $tenancy = Tenancy::create($validated);

        $this->syncPropertyLettingStatus((int) $validated['property_id']);
        forget_property_lookup_cache((int) ($validated['account_id'] ?? $tenancy->account_id), (int) $validated['property_id']);

        // Attach property managers to the tenancy if provided
        if ($request->has('property_manager')) {
            foreach ($request->property_manager as $propertyManagerId) {
                PropertyManagerTenancy::create([
                    'tenancy_id' => $tenancy->id,
                    'property_manager_id' => $propertyManagerId,
                    'property_id' => $validated['property_id'], // Ensure property_id is passed in the form
                ]);
            }
        }

        // Generate a unique group ID (e.g., GROUP_1, GROUP_2)
        $groupId = 'GROUP_' . $tenancy->id;

        // Store multiple TenantMember records
        foreach ($request->user_id as $userId) {
            // Determine if the user is the main person
            $isMainPerson = $userId == $request->is_main_person;
            TenantMember::create([
                'account_id' => $validated['account_id'],
                'tenancy_id' => $tenancy->id,
                'user_id' => $userId,
                'is_main_person' => $isMainPerson,
                'can_login' => false,
                'group_id' => $groupId,
            ]);
        }

        // ── Feature 1: Add property_id to each tenant's selected_properties ──
        $property = Property::find($validated['property_id']);
        foreach ($request->user_id as $userId) {
            $tenantUser = User::find($userId);
            if ($tenantUser) {
                $existing = is_array($tenantUser->selected_properties)
                    ? $tenantUser->selected_properties
                    : (json_decode($tenantUser->selected_properties ?? '[]', true) ?? []);
                if (!in_array((int) $validated['property_id'], $existing)) {
                    $existing[] = (int) $validated['property_id'];
                    $tenantUser->update(['selected_properties' => json_encode($existing)]);
                }
            }
        }

        $inviteRequested = $request->boolean('invite');
        $inviteSent = $inviteRequested && $this->inviteTenantsFromForm($tenancy, $property, $request->input('user_id', []));
        $address = $property?->line_1 ?: ($property?->full_address ?: 'the property');
        $message = 'The tenancy has been added to '.$address.'.';
        if ($inviteRequested && ! $inviteSent) {
            $message = 'Tenancy added, but the invite failed.';
        } elseif ($inviteSent) {
            $message = 'Tenancy added. The invite was sent.';
        }

        $tenancy->load('tenantMembers.user', 'propertyManagers', 'property');
        app(CrmNotificationService::class)->dispatch(
            CrmNotificationEvent::TenancyActivated,
            $tenancy,
            [
                'account_id' => $tenancy->account_id,
                'property_address' => $property->full_address ?: $property->prop_name,
                'move_in_date' => optional($tenancy->move_in)->format('d M Y'),
                'rent' => '£'.number_format((float) $tenancy->rent, 2),
                'action_url' => route('admin.tenancies.show', $tenancy->id),
                'portal_action_url' => route('tenant.tenancy'),
                'portal_action_tenants_only' => true,
                'milestone' => 'activated-'.$tenancy->id,
            ],
            auth()->user(),
        );

        session()->flash('tenancy_notice', $message);
        if ($inviteRequested && ! $inviteSent) {
            flash($message)->error();
        } else {
            flash($message)->success();
        }

        if (request()->ajax()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'invite_sent' => $inviteSent,
                // Used by the full-page form; the modal version reloads in place instead.
                'redirect' => route('admin.tenancies.all'),
            ]);
        }

        return redirect()->route('admin.tenancies.all');
    }

    // Display the specified tenancy
    public function show(Request $request, $id)
    {
        // $tenancy = Tenancy::findOrFail($id);
        // Find the tenancy with all needed relationships
        $tenancy = Tenancy::with([
            'property',
            'offer',
            'tenantMembers' => fn ($query) => $query->when(
                ! bypasses_account_scope(),
                fn ($memberQuery) => $memberQuery->forAccount(current_account_id())
            )->with('user'),
            'tenancyType',
            'tenancySubStatus',
            'propertyManagers' => fn ($query) => $query->when(
                ! bypasses_account_scope(),
                fn ($userQuery) => $userQuery->forAccount(current_account_id())
            ),
            'correctionRequests' => fn ($query) => $query->with(['requester', 'reviewer'])->latest('id'),
            'documents.documentType',
        ])->findOrFail($id);
        ensureModelBelongsToCurrentAccount($tenancy);
        Gate::authorize('view', $tenancy);

        $documentTypes = \App\Models\DocumentType::query()->orderBy('name')->get();
        \App\Models\DocumentType::query()->firstOrCreate(
            ['name' => 'Prescribed Information'],
            ['description' => 'Deposit prescribed information given to the tenant.']
        );
        if ($documentTypes->where('name', 'Prescribed Information')->isEmpty()) {
            $documentTypes = \App\Models\DocumentType::query()->orderBy('name')->get();
        }
        $returnToProperty = $request->boolean('from_property') && (bool) $tenancy->property_id;

        $tenancyNotes = collect();
        $noteTypes = collect();
        if (! (function_exists('is_tenant_portal_user') && is_tenant_portal_user())) {
            // The notes API stores the full class name; the morph map's short key is 'Tenancy'. Match both.
            $tenancyNotes = \App\Models\Notes::query()
                ->whereIn('noteable_type', [Tenancy::class, $tenancy->getMorphClass()])
                ->where('noteable_id', $tenancy->id)
                ->when(! bypasses_account_scope(), fn ($query) => $query->forAccount(current_account_id()))
                ->with('noteType')
                ->orderByDesc('updated_at')
                ->get();
            $noteTypes = \App\Models\NoteType::all();
        }

        // The property control centre loads this endpoint into a modal. Return
        // only the tenancy detail component for that request; otherwise the
        // full page layout (including a second sidebar/header) is injected.
        if ($request->ajax()) {
            return view('backend.tenancies.show', compact('tenancy', 'documentTypes', 'returnToProperty', 'tenancyNotes', 'noteTypes'));
        }

        return view('backend.tenancies.show-page', compact('tenancy', 'documentTypes', 'returnToProperty', 'tenancyNotes', 'noteTypes'));
    }

    public function rentLedger($id)
    {
        $tenancy = Tenancy::with([
            'property',
            'tenantMembers' => fn ($query) => $query->when(
                ! bypasses_account_scope(),
                fn ($memberQuery) => $memberQuery->forAccount(current_account_id())
            )->with('user'),
            'tenancyType',
            'tenancySubStatus',
            'propertyManagers' => fn ($query) => $query->when(
                ! bypasses_account_scope(),
                fn ($userQuery) => $userQuery->forAccount(current_account_id())
            ),
        ])->findOrFail($id);
        ensureModelBelongsToCurrentAccount($tenancy);
        Gate::authorize('view', $tenancy);

        $invoices = RentInvoice::query()
            ->with(['tenant', 'payments'])
            ->forAccount(current_account_id())
            ->where('tenancy_id', $tenancy->id)
            ->orderByDesc('issue_date')
            ->orderByDesc('id')
            ->get();

        $invoiceRows = $invoices->map(function (RentInvoice $invoice) {
            $paid = (float) $invoice->payments->sum('amount');

            return [
                'invoice' => $invoice,
                'paid' => $paid,
                'balance' => (float) $invoice->balance,
                'latest_payment_date' => $invoice->payments->max('paid_at'),
            ];
        });

        $payments = $invoiceRows
            ->flatMap(function (array $row) {
                return $row['invoice']->payments->map(function ($payment) use ($row) {
                    return [
                        'invoice' => $row['invoice'],
                        'payment' => $payment,
                    ];
                });
            })
            ->sortByDesc(fn (array $row) => ($row['payment']->paid_at?->format('Y-m-d') ?? '').'-'.str_pad((string) $row['payment']->id, 10, '0', STR_PAD_LEFT))
            ->values();

        $latestPayment = $payments->first();
        $openBalance = (float) $invoiceRows
            ->filter(fn (array $row) => $row['invoice']->status !== RentInvoice::STATUS_VOID)
            ->sum('balance');

        $summary = [
            'invoice_count' => $invoices->where('status', '!=', RentInvoice::STATUS_VOID)->count(),
            'total_invoiced' => (float) $invoices->where('status', '!=', RentInvoice::STATUS_VOID)->sum(fn (RentInvoice $invoice) => (float) $invoice->amount),
            'total_paid' => (float) $invoiceRows->sum('paid'),
            'balance' => $openBalance,
            'latest_payment_date' => $latestPayment ? $latestPayment['payment']->paid_at : null,
            'overdue_count' => $invoices->filter(fn (RentInvoice $invoice) => $invoice->isOverdue())->count(),
        ];

        if ($summary['invoice_count'] === 0) {
            $summary['status'] = 'Not invoiced';
            $summary['status_class'] = 'secondary';
        } elseif ($summary['overdue_count'] > 0) {
            $summary['status'] = 'Overdue';
            $summary['status_class'] = 'danger';
        } elseif ($summary['total_invoiced'] > 0 && $summary['balance'] <= 0.0001) {
            $summary['status'] = 'Paid';
            $summary['status_class'] = 'success';
        } elseif ($summary['total_paid'] > 0 && $summary['balance'] > 0) {
            $summary['status'] = 'Part paid';
            $summary['status_class'] = 'warning';
        } else {
            $summary['status'] = 'Unpaid';
            $summary['status_class'] = 'primary';
        }

        return view('backend.tenancies.rent-ledger', compact('tenancy', 'invoiceRows', 'payments', 'summary'));
    }

    // Show the form for editing the specified tenancy
    public function edit(Request $request, $id)
    {
        // Find the tenancy by its ID
        $tenancy = Tenancy::findOrFail($id);
        ensureModelBelongsToCurrentAccount($tenancy);
        Gate::authorize('update', $tenancy);

        // Fetch related data needed for the edit form

        // Get all tenants (users where category_id is 3)
        // $tenants = User::where('category_id', 3)->get();

        // Get all property managers (users where category_id is 2)
        // $property_managers = User::where('category_id', 2)->get();

        // Get all tenants (users with role 'tenant')
        $tenants = $this->usersWithRoleForCurrentAccount('Tenant')->get();

        // Get all property managers (users with role 'property_manager')
        $property_managers = $this->usersWithRoleForCurrentAccount('Property Manager')->get();

        // Fetch all tenancy types
        $tenancyTypes = TenancyType::all();

        // Fetch all tenancy sub-statuses
        $tenancySubStatuses = TenancySubStatus::all();

        // Fetch the tenancy's current property managers
        $currentPropertyManagers = PropertyManagerTenancy::where('tenancy_id', $id)
            ->whereIn('property_manager_id', $property_managers->pluck('id'))
            ->pluck('property_manager_id')
            ->toArray();

        // Fetch the tenancy's current tenant members
        $tenantMembers = TenantMember::where('tenancy_id', $id)
            ->when(! bypasses_account_scope(), fn ($query) => $query->forAccount(current_account_id()))
            ->get();

        // Find the main person from the tenant members
        $mainPersonId = $tenantMembers->where('is_main_person', true)->pluck('user_id')->first();

        $properties = Property::query()
            ->when(! bypasses_account_scope(), fn ($query) => $query->forAccount(current_account_id()))
            ->orderBy('line_1')
            ->get();
        $returnToProperty = $request->boolean('from_property') && (bool) $tenancy->property_id;

        if ($request->ajax()) {
            return view('backend.tenancies.edit', compact(
                'tenancy',
                'tenants',
                'property_managers',
                'tenancyTypes',
                'tenancySubStatuses',
                'currentPropertyManagers',
                'tenantMembers',
                'mainPersonId',
                'properties',
                'returnToProperty'
            ));
        }

        return view('backend.tenancies.edit-page', compact(
            'tenancy',
            'tenants',
            'property_managers',
            'tenancyTypes',
            'tenancySubStatuses',
            'currentPropertyManagers',
            'tenantMembers',
            'mainPersonId',
            'properties',
            'returnToProperty'
        ));
    }


    // Update the specified tenancy
    public function update(Request $request, $id)
    {
        // Validate the incoming request
        $validated = $request->validate([
            'property_id' => 'required|exists:properties,id',
            'offer_id' => 'nullable|exists:offers,id',
            'status' => 'required|in:Active,Archived,Archive',
            'move_in' => 'required|date',
            'move_out' => 'nullable|date|after_or_equal:move_in',
            'tenancy_renewal_confirm_date' => 'nullable|date', // Assuming it's a date format
            'extension_date' => 'nullable|date',
            'rent' => 'required|numeric', // Renamed from 'price' to 'rent' to match the model
            'deposit' => 'required|numeric',
            'deposit_type' => 'nullable|string|max:255', // Adjusting validation based on possible values for 'deposit_type'
            'deposit_number' => 'nullable|string|max:255',
            'frequency' => 'nullable|in:Monthly,Weekly',
            'rent_due_day' => 'nullable|integer|min:1|max:28',
            'tenancy_sub_status_id' => 'nullable|exists:tenancy_sub_statuses,id', // Assuming foreign key relationship
            'tenancy_type_id' => 'nullable|exists:tenancy_types,id', // Assuming foreign key relationship
            'deposit_held_by' => 'nullable|string|max:255',
            'deposit_service' => 'nullable|string|max:255',
            'tds_dps_number' => 'nullable|string|max:155',
            'reference_number' => 'nullable|string|max:155',
            'deposit_scheme' => 'nullable|string|max:155',
            'term_months' => 'nullable|integer',
            'term_days' => 'nullable|integer',
            'deposit_received_at' => 'nullable|date',
            'deposit_protected_at' => 'nullable|date',
            'prescribed_information_sent_at' => 'nullable|date',
            'written_terms_sent_at' => 'nullable|date',
            'user_id' => 'required|array', // Validate that the user_id is an array
            'user_id.*' => 'exists:users,id', // Ensure each user_id exists in the users table

            'is_main_person' => [
                'required',
                'integer',
                Rule::in($request->input('user_id', [])),
            ],
            'property_manager' => 'nullable|array', // Ensure property_manager is an array (nullable)
            'property_manager.*' => 'exists:users,id', // Ensure each property manager exists in the users table
        ]);

        if (($validated['status'] ?? null) === 'Archive') {
            $validated['status'] = 'Archived';
        }

        // Find the existing tenancy record
        $tenancy = Tenancy::findOrFail($id);
        ensureModelBelongsToCurrentAccount($tenancy);
        Gate::authorize('update', $tenancy);

        $property = Property::findOrFail($validated['property_id']);
        ensureModelBelongsToCurrentAccount($property);
        $validated['account_id'] = current_account_id();
        $this->ensureRoleUsersAreAccessible($validated['user_id'], 'Tenant', 'user_id');
        $this->ensureRoleUsersAreAccessible($validated['property_manager'] ?? [], 'Property Manager', 'property_manager');
        $this->ensureOfferMatchesProperty($validated['offer_id'] ?? null, $property);

        $previousPropertyId = (int) $tenancy->property_id;

        // Update the tenancy record
        $tenancy->update($validated);

        $this->syncPropertyLettingStatus((int) $validated['property_id']);
        if ($previousPropertyId !== (int) $validated['property_id']) {
            $this->syncPropertyLettingStatus($previousPropertyId);
        }

        // Sync property managers for the tenancy
        if ($request->has('property_manager')) {
            // First, remove existing property managers
            PropertyManagerTenancy::where('tenancy_id', $tenancy->id)->delete();

            // Attach new property managers
            foreach ($request->property_manager as $propertyManagerId) {
                PropertyManagerTenancy::create([
                    'tenancy_id' => $tenancy->id,
                    'property_manager_id' => $propertyManagerId,
                    'property_id' => $validated['property_id'], // Ensure property_id is passed in the form
                ]);
            }
        }

        $this->syncTenantMembers($tenancy, $validated['account_id'], $request->input('user_id', []), (int) $request->input('is_main_person'));
        forget_property_lookup_cache((int) $validated['account_id'], (int) $validated['property_id']);
        if ($previousPropertyId !== (int) $validated['property_id']) {
            forget_property_lookup_cache((int) $validated['account_id'], $previousPropertyId);
        }

        $tenancy->refresh()->load('tenantMembers.user', 'propertyManagers', 'property');

        if ($tenancy->status === 'Archived') {
            app(\App\Services\Saas\PortalAccessService::class)->closePortalForEndedTenancy($tenancy);
        }
        app(CrmNotificationService::class)->dispatch(
            CrmNotificationEvent::TenancyUpdated,
            $tenancy,
            [
                'account_id' => $tenancy->account_id,
                'property_address' => $property->full_address ?: $property->prop_name,
                'move_in_date' => optional($tenancy->move_in)->format('d M Y'),
                'action_url' => route('admin.tenancies.show', $tenancy->id),
                'portal_action_url' => route('tenant.tenancy'),
                'portal_action_tenants_only' => true,
                'milestone' => 'updated-'.$tenancy->updated_at?->timestamp,
            ],
            auth()->user(),
        );

        flash("Tenancy updated successfully!")->success();

        $destination = ['id' => $tenancy->id];
        if ($request->boolean('from_property')) {
            $destination['from_property'] = 1;
        }

        return redirect()->route('admin.tenancies.show', $destination);
    }


    // Remove the specified tenancy from storage
    public function destroy($id)
    {
        $tenancy = Tenancy::findOrFail($id);
        ensureModelBelongsToCurrentAccount($tenancy);
        Gate::authorize('delete', $tenancy);
        $propertyId = $tenancy->property_id;

        // Deleting is permanent and rent invoices are not tied to the tenancy by the database, so a
        // let with a rent history would leave its ledger pointing at nothing. Archive it instead.
        if (RentInvoice::query()->where('tenancy_id', $tenancy->id)->exists()) {
            $message = 'This tenancy has rent invoices, so it cannot be deleted. Set its status to Archived instead.';

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['success' => false, 'message' => $message], 422);
            }

            return back()->with('error', $message);
        }

        app(PortalAccessService::class)->closePortalForEndedTenancy($tenancy);
        forget_property_lookup_cache((int) $tenancy->account_id, (int) $propertyId);
        $tenancy->delete();

        $this->syncPropertyLettingStatus((int) $propertyId);

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->route('admin.properties.index', ['property_id' => $propertyId, 'tabname' => 'tenancy'])
            ->with('success', 'Tenancy deleted successfully!');
    }

    /**
     * Turn login on only after tenant_welcome is accepted. A missing template or a mail failure leaves login off.
     *
     * @param  list<int|string>  $userIds
     */
    private function inviteTenantsFromForm(Tenancy $tenancy, Property $property, array $userIds): bool
    {
        $account = current_account();
        if (! $account || ! EmailTemplate::getByIdentifier('tenant_welcome')) {
            return false;
        }

        $portal = app(PortalAccessService::class);
        $mailer = app(TenantInviteMailer::class);
        $sentAny = false;
        $failed = false;

        foreach ($userIds as $userId) {
            $tenantUser = User::query()->find($userId);
            if (! $tenantUser) {
                $failed = true;
                continue;
            }

            try {
                $tenantUser->createResetLink();
                $mail = $mailer->send($tenantUser, $property, false);
            } catch (\Throwable $exception) {
                $failed = true;
                continue;
            }

            if (! ($mail['sent'] ?? false)) {
                $failed = true;
                continue;
            }

            try {
                $portal->inviteTenant($account, $property, $tenantUser, $tenancy, auth()->user());
                $sentAny = true;
            } catch (\Throwable $exception) {
                $failed = true;
            }
        }

        return $sentAny && ! $failed;
    }

    /**
     * Keep property letting badge in sync with Active tenancies.
     */
    private function syncPropertyLettingStatus(?int $propertyId): void
    {
        if (! $propertyId) {
            return;
        }

        $property = Property::query()->find($propertyId);
        if (! $property) {
            return;
        }

        $hasActive = Tenancy::query()
            ->where('property_id', $propertyId)
            ->where('status', 'Active')
            ->exists();

        $desired = $hasActive ? 'let agreed' : 'available';
        if ((string) $property->letting_current_status !== $desired) {
            $property->forceFill(['letting_current_status' => $desired])->save();
        }
    }

    /**
     * Upsert tenant members without wiping confirmation / right-to-rent fields.
     *
     * @param  list<int|string>  $userIds
     */
    private function syncTenantMembers(Tenancy $tenancy, ?int $accountId, array $userIds, int $mainPersonId): void
    {
        $incoming = collect($userIds)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        TenantMember::query()
            ->where('tenancy_id', $tenancy->id)
            ->whereNotIn('user_id', $incoming->all())
            ->delete();

        $existing = TenantMember::query()
            ->where('tenancy_id', $tenancy->id)
            ->get()
            ->keyBy(fn (TenantMember $member) => (int) $member->user_id);

        $groupId = 'GROUP_'.$tenancy->id;

        foreach ($incoming as $userId) {
            $payload = [
                'account_id' => $accountId,
                'is_main_person' => $userId === $mainPersonId,
                'group_id' => $groupId,
            ];

            if ($existing->has($userId)) {
                $existing->get($userId)->update($payload);
                continue;
            }

            TenantMember::create([
                'account_id' => $accountId,
                'tenancy_id' => $tenancy->id,
                'user_id' => $userId,
                'is_main_person' => $userId === $mainPersonId,
                'group_id' => $groupId,
            ]);
        }
    }

    private function usersWithRoleForCurrentAccount(string $role)
    {
        $memberType = match ($role) {
            'Tenant' => 'tenant',
            'Property Manager' => 'property_manager',
            default => null,
        };

        return User::role($role)
            ->whereHas('accountUsers', function ($query) use ($memberType) {
                $query->where('account_id', current_account_id())
                    ->where('status', 'active')
                    ->when($memberType, fn ($membership) => $membership->where('member_type', $memberType));
            })
            ->orderBy('name');
    }

    private function ensureRoleUsersAreAccessible(array $userIds, string $role, string $field): void
    {
        if (bypasses_account_scope() || empty($userIds)) {
            return;
        }

        $requestedIds = collect($userIds)->map(fn ($id) => (int) $id)->unique()->values();
        $accessibleIds = $this->usersWithRoleForCurrentAccount($role)
            ->whereKey($requestedIds)
            ->pluck('users.id')
            ->map(fn ($id) => (int) $id);

        if ($requestedIds->diff($accessibleIds)->isNotEmpty()) {
            throw ValidationException::withMessages([
                $field => ["One or more selected {$role} users do not belong to your subscriber account."],
            ]);
        }
    }

    private function ensureOfferMatchesProperty(int|string|null $offerId, Property $property): void
    {
        if (! $offerId) {
            return;
        }

        $offerExists = Offer::whereKey($offerId)
            ->where('property_id', $property->id)
            ->exists();

        if (! $offerExists) {
            throw ValidationException::withMessages([
                'offer_id' => ['The selected offer does not belong to this property.'],
            ]);
        }
    }
}

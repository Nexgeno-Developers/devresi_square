<?php
// routes/backend.php

use App\Http\Controllers\Backend\AccountsNoteApplicationController;
use App\Models\Upload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Artisan;
use App\Http\Controllers\Backend\RoleController;
use App\Http\Controllers\Backend\UserController;
use App\Http\Controllers\Backend\EventController;
use App\Http\Controllers\Backend\NotesController;
use App\Http\Controllers\Backend\NotificationController;
use App\Http\Controllers\Backend\OfferController;
use App\Http\Controllers\Backend\StaffController;
use App\Http\Controllers\Backend\BranchController;
use App\Http\Controllers\Backend\CompanyController;
use App\Http\Controllers\Backend\InvoiceController;
use App\Http\Controllers\Backend\JobTypeController;
use App\Http\Controllers\Backend\TenancyController;
use App\Http\Controllers\Backend\TenancyNoticeController;
use App\Http\Controllers\Backend\TenancyCorrectionRequestController;
use App\Http\Controllers\Backend\TenantPortalController;
use App\Http\Controllers\Backend\WebsiteController;
use App\Http\Controllers\Backend\NoteTypeController;
use App\Http\Controllers\Backend\PropertyController;
use App\Http\Controllers\Backend\LandlordPropertyWizardController;
use App\Http\Controllers\Backend\LandlordOnboardingController;
use App\Http\Controllers\Backend\PropertyAddressLookupController;
use App\Http\Controllers\Backend\CrmCommandSearchController;
use App\Http\Controllers\Backend\DashboardController;
use App\Http\Controllers\Backend\UiLabController;
use App\Http\Controllers\Backend\DocumentsController;
use App\Http\Controllers\Backend\EventTypeController;
use App\Http\Controllers\Backend\WorkOrderController;
use App\Http\Controllers\Backend\BankDetailController;
use App\Http\Controllers\Backend\ComplianceBookingController;
use App\Http\Controllers\Backend\ComplianceController;
use App\Http\Controllers\Backend\OwnerGroupController;
use App\Http\Controllers\Backend\DesignationController;
use App\Http\Controllers\Backend\TenancyTypeController;
use App\Http\Controllers\Backend\TransactionController;
use App\Http\Controllers\Backend\Accounting\Masters\BankController;
use App\Http\Controllers\Backend\Accounting\Masters\TaxController;
use App\Http\Controllers\Backend\Accounting\Sale\CreditNoteController;
use App\Http\Controllers\Backend\Accounting\Sale\SaleInvoiceController;
use App\Http\Controllers\Backend\Accounting\Payments\PaymentController;
use App\Http\Controllers\Backend\Accounting\Purchase\DebitNoteController;
use App\Http\Controllers\Backend\Accounting\Purchase\PurchaseInvoiceController as AccountingPurchaseInvoiceController;
use App\Http\Controllers\Backend\Accounting\Masters\PaymentMethodController as AccountingPaymentMethodController;
use App\Http\Controllers\Backend\Accounting\Masters\IncomeCategoryController as AccountingIncomeCategoryController;
use App\Http\Controllers\Backend\Accounting\Masters\ExpenseCategoryController as AccountingExpenseCategoryController;
use App\Http\Controllers\Backend\Accounting\Masters\SysInvoiceHeaderController;
use App\Http\Controllers\Backend\Accounting\Receipts\ReceiptController;
use App\Http\Controllers\Backend\Accounting\GlAccountBalanceController;
use App\Http\Controllers\Backend\Accounting\GlAccountController;
use App\Http\Controllers\Backend\Accounting\GlJournalController;
use App\Http\Controllers\Backend\Accounting\GlJournalLineController;
use App\Http\Controllers\Backend\Accounting\StatementController;
use App\Http\Controllers\Backend\Accounting\ReportController;
use App\Http\Controllers\Backend\Accounting\BankReconciliationController;
use App\Http\Controllers\Backend\Accounting\FixedAssetController;
use App\Http\Controllers\Backend\Accounting\UnchargedRepairWorkOrderController;
use App\Http\Controllers\Backend\AuthenticateController;
use App\Http\Controllers\Backend\Saas\AddonCheckoutController;
use App\Http\Controllers\Backend\Saas\BillingController;
use App\Http\Controllers\Backend\Saas\BillingPortalController;
use App\Http\Controllers\Backend\Saas\AccountSwitchController;
use App\Http\Controllers\Backend\Saas\PortalAccessController;
use App\Http\Controllers\Backend\Saas\SubscriptionCheckoutController;
use App\Http\Controllers\Backend\DocumentTypeController;
use App\Http\Controllers\Backend\EstateChargeController;
use App\Http\Controllers\Backend\EventSubTypeController;
use App\Http\Controllers\Backend\UserCategoryController;
use App\Http\Controllers\Backend\AccountHeaderController;
use App\Http\Controllers\Backend\EmailTemplateController;
use App\Http\Controllers\Backend\ContractorReviewController;
use App\Http\Controllers\Backend\PropertyRepairController;
use App\Http\Controllers\Backend\RepairJobOfferController;
use App\Http\Controllers\Backend\RepairSlaController;
use App\Http\Controllers\Backend\PurchaseInvoiceController;
use App\Http\Controllers\Backend\BusinessSettingsController;
use App\Http\Controllers\Backend\EstateChargeItemController;
use App\Http\Controllers\Backend\TenancySubStatusController;
use App\Http\Controllers\Backend\TransactionCategoryController;


// Login Routes
Route::get('/login', [AuthenticateController::class, 'index'])->name('backend.login');
Route::post('/login', [AuthenticateController::class, 'login'])->middleware('throttle:login')->name('backend.login.post');
Route::get('/logout', [AuthenticateController::class, 'logout'])->name('backend.logout');

// Redirect / to login page if not authenticated
Route::get('/', function () {
    return redirect()->route('backend.login');
});

Route::middleware(['auth', 'landlord.restricted'])->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])
        ->middleware(['current.account', 'account.status'])
        ->name('backend.notifications.index');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])
        ->middleware(['current.account', 'account.status'])
        ->name('backend.notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])
        ->middleware(['current.account', 'account.status'])
        ->name('backend.notifications.read_all');
    Route::get('/notification-preferences', [NotificationController::class, 'preferences'])
        ->middleware(['current.account', 'account.status'])
        ->name('backend.notifications.preferences');
    Route::put('/notification-preferences', [NotificationController::class, 'updatePreferences'])
        ->middleware(['current.account', 'account.status'])
        ->name('backend.notifications.preferences.update');
    Route::get('/notification-deliveries', [NotificationController::class, 'deliveries'])
        ->middleware(['current.account', 'account.status'])
        ->name('backend.notifications.deliveries');
    Route::post('/notification-deliveries/{delivery}/retry', [NotificationController::class, 'retry'])
        ->middleware(['current.account', 'account.status'])
        ->name('backend.notifications.deliveries.retry');

    Route::get('/clear-cache', function () {
        abort_unless(auth()->user()?->hasRole('Super Admin'), 403);

        // Clear application cache
        Artisan::call('cache:clear');

        // Clear configuration cache
        Artisan::call('config:clear');

        // Optionally clear other caches you might need
        Artisan::call('route:clear');
        Artisan::call('view:clear');

        // Flash a success message
        flash('Cache cleared successfully')->success();

        // Redirect back to the previous page
        return back();
    })->name('cache.clear');

    Route::get('/search-properties', function (Request $request) {
        return searchProperties($request);
    })->middleware(['current.account', 'account.status'])->name('properties.search');

    Route::get('properties/search-ajax', [PropertyController::class, 'searchAjax'])
        ->middleware(['current.account', 'account.status'])
        ->name('backend.properties.search-ajax');

    // Route::get('/get_users_info_by_property/{propertyId}/users/{categoryId}', function ($propertyId, $categoryId) {
    //     return response()->json(get_users_by_property_and_category($propertyId, $categoryId));
    // })->name('admin.getUsersByProperty');
    Route::get('/get_users_info_by_property/{propertyId}/users/{roleId}', function ($propertyId, $roleId) {
        abort_unless(property_lookup_on_current_account($propertyId), 403);

        return response()->json(get_users_by_property_and_role($propertyId, $roleId));
    })->middleware(['current.account', 'account.status'])->name('admin.getUsersByProperty');


    Route::get('/get_tenants_by_property/{propertyId}', function ($propertyId) {
        abort_unless(property_lookup_on_current_account($propertyId), 403);

        return response()->json(get_tenants_by_property($propertyId));
    })->middleware(['current.account', 'account.status'])->name('admin.getTenantsByProperty');

    Route::post('/switch-account', [AccountSwitchController::class, 'switch'])->name('backend.accounts.switch');
    Route::post('/leave-account-login', [AccountSwitchController::class, 'leave'])->name('backend.accounts.leave-login');

    // Dashboard Route
    Route::get('/dashboard', [DashboardController::class, 'dashboard'])
        ->middleware(['current.account', 'account.status'])
        ->name('backend.dashboard');
    Route::get('/command-search', CrmCommandSearchController::class)
        ->middleware(['current.account', 'account.status'])
        ->name('backend.command-search');
    Route::get('/ui-lab', [UiLabController::class, 'index'])
        ->middleware(['current.account', 'account.status'])
        ->name('backend.ui_lab');
    Route::get('/home', [TenantPortalController::class, 'home'])
        ->middleware(['current.account', 'account.status', 'portal.tenant'])
        ->name('backend.home');
    Route::middleware(['current.account', 'account.status', 'portal.tenant'])->group(function () {
        Route::get('/portal/tenancy', [TenantPortalController::class, 'tenancy'])->name('tenant.tenancy');
        Route::post('/portal/tenancy/confirm', [TenantPortalController::class, 'confirmDetails'])->name('tenant.tenancy.confirm');
        Route::post('/portal/tenancy/correction', [TenantPortalController::class, 'requestCorrection'])->name('tenant.tenancy.correction');
        Route::get('/portal/rent', [TenantPortalController::class, 'rent'])->name('tenant.rent');
        Route::get('/portal/rent/paid', [TenantPortalController::class, 'paid'])->name('tenant.rent.paid');
        Route::get('/portal/rent/{rentInvoice}', [TenantPortalController::class, 'showInvoice'])->name('tenant.rent.show');
        Route::post('/portal/rent/{rentInvoice}/pay', [TenantPortalController::class, 'pay'])->name('tenant.rent.pay');
        Route::get('/portal/maintenance', [TenantPortalController::class, 'maintenance'])->name('tenant.maintenance');
        Route::post('/portal/maintenance', [TenantPortalController::class, 'storeRepair'])->name('tenant.maintenance.store');
        Route::post('/portal/maintenance/{repair}/visit', [TenantPortalController::class, 'confirmVisit'])->name('tenant.maintenance.visit');
        Route::post('/portal/maintenance/{repair}/fixed', [TenantPortalController::class, 'confirmFixed'])->name('tenant.maintenance.fixed');
        Route::get('/portal/documents', [TenantPortalController::class, 'documents'])->name('tenant.documents');
        Route::get('/portal/documents/{document}/download', [TenantPortalController::class, 'downloadDocument'])->name('tenant.documents.download');
        Route::get('/portal/calendar', [TenantPortalController::class, 'calendar'])->name('tenant.calendar');
        Route::post('/portal/calendar/{event}/respond', [TenantPortalController::class, 'respondToEvent'])->name('tenant.calendar.respond');
        Route::get('/portal/profile', [TenantPortalController::class, 'profile'])->name('tenant.profile');
        Route::post('/portal/profile', [TenantPortalController::class, 'updateProfile'])->name('tenant.profile.update');
        Route::post('/portal/profile/password', [TenantPortalController::class, 'updatePassword'])->name('tenant.profile.password');
        Route::get('/portal/notifications', [TenantPortalController::class, 'notificationPreferences'])->name('tenant.notifications');
        Route::put('/portal/notifications', [TenantPortalController::class, 'updateNotificationPreferences'])->name('tenant.notifications.update');
    });
    // Route::get('/dashboard', [DashboardController::class, 'dashboard'])->middleware('can:view-dashboard')->name('backend.dashboard');

    Route::prefix('saas')->name('backend.saas.')->middleware(['auth', 'role:Super Admin'])->group(function () {
        Route::resource('plans', \App\Http\Controllers\Backend\Saas\PlanController::class);
        Route::resource('addons', \App\Http\Controllers\Backend\Saas\AddonController::class);
        Route::get('accounts', [\App\Http\Controllers\Backend\Saas\AccountController::class, 'index'])->name('accounts.index');
        Route::get('repair-desk', [\App\Http\Controllers\Backend\RepairDeskController::class, 'index'])->name('repair_desk.index');
        Route::get('repair-desk/{repairDeskRequest}', [\App\Http\Controllers\Backend\RepairDeskController::class, 'show'])->name('repair_desk.show');
        Route::post('repair-desk/{repairDeskRequest}/take', [\App\Http\Controllers\Backend\RepairDeskController::class, 'take'])->name('repair_desk.take');
        Route::post('repair-desk/{repairDeskRequest}/progress', [\App\Http\Controllers\Backend\RepairDeskController::class, 'progress'])->name('repair_desk.progress');
        Route::post('repair-desk/{repairDeskRequest}/complete', [\App\Http\Controllers\Backend\RepairDeskController::class, 'complete'])->name('repair_desk.complete');
        Route::post('repair-desk/{repairDeskRequest}/return', [\App\Http\Controllers\Backend\RepairDeskController::class, 'giveBack'])->name('repair_desk.return');
        Route::post('repair-desk/{repairDeskRequest}', [\App\Http\Controllers\Backend\RepairDeskController::class, 'update'])->name('repair_desk.update');
        Route::get('accounts/{account}', [\App\Http\Controllers\Backend\Saas\AccountController::class, 'show'])->name('accounts.show');
        Route::post('accounts/{account}/login-as', [AccountSwitchController::class, 'loginAs'])->name('accounts.login-as');
        Route::get('subscriptions', [\App\Http\Controllers\Backend\Saas\SubscriptionController::class, 'index'])->name('subscriptions.index');
        Route::get('subscriptions/{subscription}', [\App\Http\Controllers\Backend\Saas\SubscriptionController::class, 'show'])->name('subscriptions.show');
        Route::post('subscriptions/{subscription}/extend-trial', [\App\Http\Controllers\Backend\Saas\SubscriptionController::class, 'extendTrial'])->name('subscriptions.extend-trial');
        Route::get('billing', [\App\Http\Controllers\Backend\Saas\PlatformBillingController::class, 'index'])->name('billing.index');
        Route::post('accounts/{account}/status', [\App\Http\Controllers\Backend\Saas\AccountController::class, 'updateStatus'])->name('accounts.status');
    });

    // Messaging: workspace inbox (owner, admin, staff) and the portal inbox
    // (tenants and other portal contacts). The acting party comes from the group.
    Route::middleware(['current.account', 'account.status'])->group(function () {
        \App\Support\Messaging\MessagingRoutes::register(\App\Support\Messaging\MessagingArea::ADMIN);
        Route::prefix('portal')->group(function () {
            \App\Support\Messaging\MessagingRoutes::register(\App\Support\Messaging\MessagingArea::PORTAL);
        });
    });

    Route::middleware(['current.account', 'account.status'])->group(function () {
        Route::get('/billing', [BillingController::class, 'index'])->name('backend.billing.index');
        Route::get('/billing/success', [BillingController::class, 'success'])->name('backend.billing.success');
        Route::get('/billing/cancel', [BillingController::class, 'cancel'])->name('backend.billing.cancel');
        Route::post('/billing/addons/{addon}/checkout', [AddonCheckoutController::class, 'checkout'])->name('backend.billing.addons.checkout');
        Route::post('/billing/portal', [BillingPortalController::class, 'create'])->name('backend.billing.portal');
        Route::post('/saas/subscription/checkout', [SubscriptionCheckoutController::class, 'checkout'])->name('backend.saas.subscription.checkout');
    });

    Route::resource('user-categories', UserCategoryController::class)
        ->middleware(['current.account', 'account.status', 'not.portal']);

    Route::middleware(['current.account', 'account.status'])->name('admin.')->group(function () {
        Route::get('/portal-access', [PortalAccessController::class, 'index'])
            ->name('portal-access.index');
        Route::post('/portal-access/invite', [PortalAccessController::class, 'invite'])
            ->name('portal-access.invite');
        Route::post('/portal-access/{user}/resend', [PortalAccessController::class, 'resend'])
            ->name('portal-access.resend');
        Route::post('/portal-access/{user}/revoke', [PortalAccessController::class, 'revoke'])
            ->name('portal-access.revoke');
        // Alias for coherent People UX (same hub as portal access).
        Route::get('/people', [PortalAccessController::class, 'index'])
            ->name('people.index');

        Route::prefix('finance')->name('finance.')->controller(\App\Http\Controllers\Backend\FinanceController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::get('/rent-pay', 'rentPay')->name('rent-pay');
            Route::post('/rent-pay/bank', 'storeRentPayBank')->middleware('submit.once')->name('rent-pay.bank');
            Route::post('/', 'store')->middleware('submit.once')->name('store');
            Route::get('/{rentInvoice}', 'show')->name('show');
            Route::post('/{rentInvoice}/payments', 'storePayment')->middleware('submit.once')->name('payments.store');
            Route::post('/{rentInvoice}/void', 'void')->name('void');
        });

        Route::prefix('onboarding/landlord')->name('onboarding.landlord.')->controller(LandlordOnboardingController::class)->group(function () {
            Route::get('/state', 'state')->name('state');
            Route::get('/search', 'search')->middleware('throttle:20,1')->name('search');
            Route::get('/property/details', 'propertyDetails')->middleware('throttle:20,1')->name('property.details');
            Route::post('/property', 'storeProperty')->name('property');
            Route::post('/property/manual', 'storeManualProperty')->name('property.manual');
            Route::post('/documents', 'storeDocument')->name('documents');
            Route::post('/owners', 'storeOwners')->name('owners');
            Route::post('/tenancy', 'storeTenancy')->name('tenancy');
            Route::post('/complete', 'complete')->name('complete');
            Route::post('/step', 'saveStep')->name('step');
            Route::post('/dismiss', 'dismiss')->name('dismiss');
        });

        // Landlord Property Passport wizard (kept for restore; gated by landlord_mvp.wizard_enabled)
        Route::prefix('properties/wizard')->name('properties.landlord_wizard.')->controller(LandlordPropertyWizardController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('/step/{step}', 'show')->name('step');
            Route::post('/', 'store')->name('store');
        });

        // Property
        Route::prefix('properties')->name('properties.')->controller(PropertyController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/address-lookup/search', [PropertyAddressLookupController::class, 'search'])
                ->middleware('throttle:30,1')
                ->name('address_lookup.search');
            Route::get('/address-lookup/resolve', [PropertyAddressLookupController::class, 'resolve'])
                ->middleware('throttle:30,1')
                ->name('address_lookup.resolve');
            Route::get('/create', 'create')->name('create');
            // Adding, archiving, restoring and deleting properties is for the workspace team, never portal users.
            Route::post('/store', 'store')->middleware('not.portal')->name('store');
            Route::get('/view/{id}', 'view')->name('view');
            Route::get('/edit/{id}', 'edit')->name('edit');
            Route::post('/update/{id}', 'update')->name('update');
            Route::post('/delete/{id}', 'destroy')->middleware('not.portal')->name('delete');
            Route::get('/step/{step}', 'getStepView')->name('step');
            Route::get('/quick-create', 'quick')->name('quick');
            Route::get('/quick_step/{step}', 'getQuickStepView')->name('quick_step');
            Route::post('/quick-store', 'quickStore')->middleware('not.portal')->name('quick_store');
            Route::get('/deleted', 'showSoftDeletedProperties')->name('soft_deleted');
            Route::post('/restore/{id}', 'restore')->middleware('not.portal')->name('restore');
            Route::post('/bulk-restore', 'bulkRestore')->middleware('not.portal')->name('bulk-restore');
            Route::delete('/force-delete/{id}', 'forceDelete')->middleware('not.portal')->name('force-delete');
            Route::delete('/bulk-force-delete', 'bulkForceDelete')->middleware('not.portal')->name('bulk-force-delete');
            // Route::get('/{property_id}/{tabname}',  'showTabContent')->name('tabcontent');

            Route::get('/load-form', 'loadForm')->name('loadForm');
            Route::post('/save-form', 'saveForm')->name('saveForm');
            
            Route::get('/ajax', 'ajaxList')->name('ajax');
            Route::get('/{property}/brochure', 'brochure')->name('brochure');
            Route::get('/{property}/tabs-all', [PropertyController::class, 'getAllTabs'])
                ->middleware(['current.account', 'account.status'])
                ->name('tabs-all');
            Route::post('/bulk-action', [PropertyController::class, 'bulkAction'])
                ->middleware(['current.account', 'account.status', 'not.portal'])
                ->name('bulk-action');
        });

        Route::prefix('companies')->name('companies.')->middleware('not.portal')->controller(CompanyController::class)->group(function () {
            Route::post('/{company}/transfer-owner', 'transferOwner')->name('transfer-owner');
        });

        // Designation
        Route::prefix('designations')->name('designations.')->middleware('not.portal')->controller(DesignationController::class)->group(function () {
            Route::get('/', 'index')->name('index');  // List all designations
            Route::get('/create', 'create')->name('create');  // Show create form
            Route::post('/store', 'store')->name('store');  // Store new designation
            Route::get('/edit/{designation}', 'edit')->name('edit');  // Show edit form
            Route::put('/update/{designation}', 'update')->name('update');  // Update designation
            Route::delete('/delete/{designation}', 'destroy')->name('destroy');  // Delete designation
        });

        // Branch
        Route::prefix('branches')->name('branches.')->middleware('not.portal')->controller(BranchController::class)->group(function () {
            Route::get('/', 'index')->name('index');  // List all branches
            Route::get('/create', 'create')->name('create');  // Show create form
            Route::post('/store', 'store')->name('store');  // Store new branch
            Route::get('/edit/{branch}', 'edit')->name('edit');  // Show edit form
            Route::put('/update/{branch}', 'update')->name('update');  // Update branch
            Route::delete('/delete/{branch}', 'destroy')->name('destroy');  // Delete branch
        });

        // Note Types
        Route::prefix('note-types')->name('note-types.')->controller(NoteTypeController::class)->group(function () {
            Route::get('/all', 'index')->name('index');              // List all note types
            Route::get('/show', 'show')->name('show');              // List all note types
            Route::get('/create', 'create')->name('create');      // Show create form
            Route::post('/store', 'store')->name('store');        // Store new note type
            Route::get('/edit/{id}', 'edit')->name('edit'); // Show edit form
            Route::put('/update/{id}', 'update')->name('update'); // Update note type
            Route::delete('/delete/{id}', 'destroy')->name('destroy'); // Delete note type
        });

        // Document Types
        Route::prefix('document-types')->name('document-types.')->controller(DocumentTypeController::class)->group(function () {
            Route::get('/all', 'index')->name('index');              // List all note types
            Route::get('/show', 'show')->name('show');              // List all note types
            Route::get('/create', 'create')->name('create');      // Show create form
            Route::post('/store', 'store')->name('store');        // Store new note type
            Route::get('/edit/{id}', 'edit')->name('edit'); // Show edit form
            Route::put('/update/{id}', 'update')->name('update'); // Update note type
            Route::delete('/delete/{id}', 'destroy')->name('destroy'); // Delete note type
        });

        // Users
        Route::prefix('users')->name('users.')->controller(UserController::class)->group(function () {
            Route::get('/', 'index')->middleware('not.portal')->name('index');  // List all users
            Route::get('/create', 'create')->middleware('not.portal')->name('create');  // Show create form
            Route::get('/user_step/{step}', 'getQuickStepView')->middleware('not.portal')->name('user_step');  // Get quick step view
            Route::post('/store', 'userStore')->middleware('not.portal')->name('store');  // Store user
            Route::post('/quick-store-user', 'quicklyStoreUser')->middleware('not.portal')->name('quick_user_store');  // Quick store user
            Route::get('/properties/search', 'searchProperties')->middleware('not.portal')->name('properties.search');  // Search properties
            Route::get('/show/{id}', 'show')->middleware('not.portal')->name('show');  // Show individual user
            Route::get('/edit/{id}', 'edit')->middleware('not.portal')->name('edit');  // Show edit form
            Route::post('/update/{id}', 'update')->middleware('not.portal')->name('update');  // Update user
            Route::post('/delete/{id}', 'delete')->middleware('not.portal')->name('delete');  // Delete user
            
            Route::get('/load-form', 'loadForm')->middleware('not.portal')->name('loadForm');
            Route::post('/save-form', 'saveForm')->middleware('not.portal')->name('saveForm');

            Route::get('/ajax', 'ajaxList')->middleware('not.portal')->name('ajax');  // AJAX endpoint to list users for a select dropdown
            Route::get('/staff-ajax', 'staffAjaxList')->middleware('not.portal')->name('staffAjax');  // AJAX endpoint to search staff users
            Route::get('/profile', 'profile')->name('profile.show');  // Show user profile
            Route::get('/profile/edit', 'profileEdit')->name('profile.edit');  // Show user profile edit form
            Route::post('/profile/update', 'profileUpdate')->name('profile.update');  // Update user profile
            Route::post('/profile/password', 'profilePasswordUpdate')->name('profile.password');  // Update user password
        });

        // Estate Charges
        Route::prefix('estate-charges')->name('estate-charges.')->controller(EstateChargeController::class)->group(function () {
            Route::get('/', 'index')->name('index');  // List all estate charges
            Route::get('/create', 'create')->name('create');  // Show create form
            Route::post('/store', 'store')->name('store');  // Store new estate charge
            Route::get('/{estateCharge}/show', 'show')->name('show');  // Show individual estate charge
            Route::get('/{estateCharge}/edit', 'edit')->name('edit');  // Show edit form
            Route::put('/{estateCharge}/update', 'update')->name('update');  // Update estate charge
            Route::delete('/{estateCharge}/destroy', 'destroy')->name('destroy');  // Delete estate charge
        });

        // Estate Charge Items
        Route::prefix('estate-charges-items')->name('estate-charges-items.')->controller(EstateChargeItemController::class)->group(function () {
            Route::get('/', 'index')->name('index');  // List all estate charge items
            Route::get('/create', 'create')->name('create');  // Show create form
            Route::post('/store', 'store')->name('store');  // Store new estate charge item
            Route::get('/{estateChargeItem}', 'show')->name('show');  // Show individual estate charge item
            Route::get('/{estateChargeItem}/edit', 'edit')->name('edit');  // Show edit form
            Route::put('/{estateChargeItem}/update', 'update')->name('update');  // Update estate charge item
            Route::delete('/{estateChargeItem}/destroy', 'destroy')->name('destroy');  // Delete estate charge item
        });

        // Owner Groups
        Route::prefix('owner-groups')->name('owner-groups.')->controller(OwnerGroupController::class)->group(function () {
            Route::get('/', 'index')->name('index');  // List all owner groups
            Route::get('/create', 'create')->name('create');  // Show create form
            Route::get('/create-group', 'createGroup')->name('create_group');  // Show create group form
            // Who owns a property is set by the workspace team, never by portal users (co-owners included).
            Route::post('/store', 'store')->middleware('not.portal')->name('store');  // Store new owner group
            Route::post('/store-group', 'storeGroup')->middleware('not.portal')->name('store_group');  // Store new owner group subgroup
            Route::post('/update-group/{id}', 'updateGroup')->middleware('not.portal')->name('update_group');  // Update subgroup
            Route::post('/delete-group/{id}', 'deleteGroup')->middleware('not.portal')->name('delete_group');  // Delete subgroup
            Route::get('/{ownerGroup}/show', 'show')->name('show');  // Show individual owner group
            Route::get('/{ownerGroup}/edit', 'edit')->name('edit');  // Show edit form
            Route::put('/{ownerGroup}/update', 'update')->middleware('not.portal')->name('update');  // Update owner group
            Route::post('/update-main/{id}', 'updateMain')->middleware('not.portal')->name('updateMain');  // Update main owner group
        });

        // Tenancy (staff management — not the tenant portal)
        Route::middleware('tenancy.manage')->group(function () {
            Route::prefix('tenancies')->name('tenancies.')->controller(TenancyController::class)->group(function () {
                Route::get('/create', 'create')->name('create');  // Show create form
                Route::post('/store', 'store')->name('store');  // Store new tenancy
                Route::get('/{id}/rent-ledger', 'rentLedger')->name('rent-ledger');
                Route::get('/{id}', 'show')->name('show');  // Show individual tenancy
                Route::get('/{id}/edit', 'edit')->name('edit');  // Show edit form
                Route::post('/{id}/update', 'update')->name('update');  // Update tenancy
                Route::post('/{id}/delete', 'destroy')->name('delete');  // Delete tenancy
                Route::put('/{tenancy}/members/{member}/right-to-rent', 'updateRightToRent')->name('right-to-rent.update');
            });
            Route::post('/tenancies/{tenancy}/notices', [TenancyNoticeController::class, 'store'])
                ->name('tenancies.notices.store');
            Route::post('/tenancies/{tenancy}/correction-requests/{correction}/approve', [TenancyCorrectionRequestController::class, 'approve'])
                ->name('tenancies.correction-requests.approve');
            Route::post('/tenancies/{tenancy}/correction-requests/{correction}/reject', [TenancyCorrectionRequestController::class, 'reject'])
                ->name('tenancies.correction-requests.reject');

            Route::get('/properties/{propertyId}/tenancies', [TenancyController::class, 'index'])->name('tenancies.index');
            Route::get('/tenancies', [TenancyController::class, 'all'])->name('tenancies.all');
        });

        // Offer
        Route::prefix('offers')->name('offers.')->controller(OfferController::class)->group(function () {
            Route::get('/', 'index')->name('index');  // List all offers
            Route::get('/create', 'create')->name('create');  // Show create form
            Route::post('/store', 'store')->name('store');  // Store new offer
            Route::get('/{offer}/edit', 'edit')->name('edit');  // Show edit form
            Route::put('/{offer}/update', 'update')->name('update');  // Update offer
            Route::delete('/{offer}/delete', 'destroy')->name('destroy');  // Delete offer
        });

        // don't change url its used in property-offer.js file
        Route::post('offers/{id}/set-main-person', [OfferController::class, 'setMainPerson'])->name('offers.setMainPerson');
        Route::post('offers/{id}/update-status', [OfferController::class, 'updateStatus'])->name('offers.updateStatus');

        Route::prefix('tenancy-sub-statuses')->name('tenancy_sub_statuses.')->controller(TenancySubStatusController::class)->group(function () {
            Route::get('/', 'index')->name('index');  // List all tenancy sub statuses
            Route::get('/show', 'show')->name('show');  // Show individual sub status
            Route::get('/create', 'create')->name('create');  // Show create form
            Route::post('/store', 'store')->name('store');  // Store new tenancy sub status
            Route::get('/edit/{tenancySubStatus}', 'edit')->name('edit');  // Show edit form
            Route::put('/update/{tenancySubStatus}', 'update')->name('update');  // Update tenancy sub status
            Route::delete('/delete/{tenancySubStatus}', 'destroy')->name('destroy');  // Delete tenancy sub status
        });

        Route::prefix('tenancy-types')->name('tenancy_types.')->controller(TenancyTypeController::class)->group(function () {
            Route::get('/', 'index')->name('index');  // List all tenancy types
            Route::get('/show', 'show')->name('show');  // Show individual tenancy type
            Route::get('/create', 'create')->name('create');  // Show create form
            Route::post('/store', 'store')->name('store');  // Store new tenancy type
            Route::get('/edit/{tenancyType}', 'edit')->name('edit');  // Show edit form
            Route::put('/update/{tenancyType}', 'update')->name('update');  // Update tenancy type
            Route::delete('/delete/{tenancyType}', 'destroy')->name('destroy');  // Delete tenancy type
        });

        // Tenants and other portal users see certificates through shared documents,
        // never the landlord's compliance board or its upload and delete actions.
        Route::prefix('compliance')->name('compliance.')->middleware('not.portal')->controller(ComplianceController::class)->group(function () {
            Route::get('/', 'certificates')->name('index');
            Route::post('/share-certificate', 'shareCertificate')->name('share');
            Route::get('/type/form/{complianceTypeId}/{complianceRecordId?}', 'getComplianceForm')->name('type.form');
            Route::post('/store', 'storeCompliance')->name('store');
            Route::post('/update', 'updateCompliance')->name('update');
            Route::delete('/delete/{complianceRecordId}', 'deleteCompliance')->name('delete');
            Route::post('/bookings', [ComplianceBookingController::class, 'store'])->name('bookings.store');
            Route::get('/bookings/{booking}', [ComplianceBookingController::class, 'show'])->name('bookings.show');
            Route::get('/bookings/{booking}/find', [ComplianceBookingController::class, 'find'])->name('bookings.find');
            Route::post('/bookings/{booking}/offers', [ComplianceBookingController::class, 'send'])->name('bookings.send');
            Route::post('/bookings/{booking}/invite', [ComplianceBookingController::class, 'invite'])->name('bookings.invite');
            Route::post('/bookings/{booking}/offers/{offer}/accept', [ComplianceBookingController::class, 'accept'])->name('bookings.accept');
            Route::post('/bookings/{booking}/offers/{offer}/confirm', [ComplianceBookingController::class, 'confirm'])->name('bookings.confirm');
            Route::post('/bookings/{booking}/offers/{offer}/messages', [ComplianceBookingController::class, 'message'])->middleware('throttle:30,1')->name('bookings.message');
            Route::post('/bookings/{booking}/offers/{offer}/variations/{variation}', [ComplianceBookingController::class, 'decideVariation'])->name('bookings.variation');
            Route::post('/bookings/{booking}/offers/{offer}/reschedule', [ComplianceBookingController::class, 'reschedule'])->name('bookings.reschedule');
            Route::post('/bookings/{booking}/offers/{offer}/cancel', [ComplianceBookingController::class, 'cancel'])->name('bookings.cancel');
            Route::post('/bookings/{booking}/offers/{offer}/dispute', [ComplianceBookingController::class, 'dispute'])->name('bookings.dispute');
            Route::post('/bookings/{booking}/offers/{offer}/rate', [ComplianceBookingController::class, 'rate'])->name('bookings.rate');
            Route::get('/bookings/{booking}/offers/{offer}/invoice', [ComplianceBookingController::class, 'invoice'])->name('bookings.invoice');
            Route::post('/bookings/{booking}/offers/{offer}/invoice/pay', [ComplianceBookingController::class, 'invoicePay'])->name('bookings.invoice.pay');
            Route::get('/bookings/{booking}/offers/{offer}/invoice/paid', [ComplianceBookingController::class, 'invoiceReturn'])->name('bookings.invoice.return');
        });

        Route::prefix('bank_details')->name('bank_details.')->controller(BankDetailController::class)->group(function () {
            Route::get('/show/{id}', 'show')->name('show');
            Route::post('/store', 'store')->name('store');
            Route::post('/delete/{id}', 'destroy')->name('delete');
        });

        Route::prefix('notes')->name('notes.')->controller(NotesController::class)->group(function () {
            // List notes (with optional filtering for noteable_type, noteable_id, note_id)
            Route::get('/list', 'listNotes')->name('list');
            Route::get('/create', 'create')->name('create');
            Route::get('/{note}/edit', 'edit')->name('edit');
            // Show single note by ID
            Route::get('/show/{id}', 'showNote')->name('show');
            // Create or update a note (store or update)
            Route::post('/save', 'storeOrUpdate')->name('save');
            // Delete a note by ID
            Route::post('/delete/{id}', 'deleteNote')->name('delete');
        });

        Route::prefix('documents')->name('documents.')->controller(DocumentsController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            // List documents (with optional filtering for documentable_type, documentable_id, upload_id)
            Route::get('/list', 'listDocuments')->name('list');
            Route::get('/create', 'create')->name('create');
            Route::get('/{document}/edit', 'edit')->name('edit');
            // Show single document by ID
            Route::get('/show/{id}', 'showDocument')->name('show');
            Route::get('/{document}/download', 'download')->name('download');
            Route::post('/{document}/share', 'share')->name('share');
            // Create or update a document (store or update)
            Route::post('/save', 'storeOrUpdate')->name('save');
            // Delete a document by ID
            Route::post('/delete/{id}', 'deleteDocument')->name('delete');
        });

        Route::prefix('/property-repairs')->group(function () {
            Route::controller(PropertyRepairController::class)->group(function () {
                Route::get('/issue-list', 'index')->name('property_repairs.index');
                Route::get('/issue-list-tabbed', 'indexTabbed')->name('property_repairs.index_tabbed');
                Route::get('repair-show/{id}', 'show')->name('property_repairs.show');
                Route::get('repair-edit/{id}/edit', 'edit')->name('property_repairs.edit');
                Route::put('repair-update/{id}', 'update')->name('property_repairs.update');
                Route::delete('repair-delete/{id}', 'destroy')->name('property_repairs.delete');

                Route::get('/raise-repair-issue-create', 'repairRaise')->name('property_repairs.create');  // List all property repairs
                Route::get('/repair-category/{categoryId}/subcategories', 'getSubCategories')->name('property_repairs.getSubCategories');
                Route::post('/raise-issue-store', 'raiseIssueStore')->name(name: 'property_repairs.store');  // List all property repairs
                Route::post('/repair/check-last-step', 'checkLastStep')->name('property_repairs.checkLastStep');
                Route::get('/get-repair-categories', 'getCategories')->name('property_repairs.categories');
                Route::get('/selected-property/tenants', 'getPropertyTenants')->name('property_repairs.tenants');
                Route::get('/repair/{repair}/workorder-invoice', 'workOrderInvoice')->name('property_repairs.workorder.invoice');
                Route::middleware('legacy.contractors')->group(function () {
                    Route::post('/quote-contractors', 'storeQuoteContractor')->name('property_repairs.quote_contractors.store');
                    Route::post('/{repairIssue}/quote-requests', 'sendQuoteRequests')->name('property_repairs.quote_requests.store');
                    Route::post('/{repairIssue}/contractor-assignments/{assignment}/finalize', 'finalizeContractor')->name('property_repairs.contractors.finalize');
                });
                Route::get('/{repairIssue}/scope-of-work-pdf', 'scopeOfWorkPdf')->name('property_repairs.scope_of_work_pdf');

                Route::get('/load-form', 'loadForm')->name('property_repairs.loadForm');
                Route::post('/save-form', 'saveForm')->name('property_repairs.saveForm');

                Route::get('/ajax', 'ajaxList')->name( 'property_repairs.ajax');  // AJAX endpoint to list property repairs for a select dropdown
            });

            Route::post('/{repairIssue}/sla/{event}', [RepairSlaController::class, 'store'])
                ->whereIn('event', ['dispatched', 'made_safe', 'resolved'])
                ->name('property_repairs.sla.store');

            Route::post('/{repairIssue}/close', [\App\Http\Controllers\Backend\PropertyRepairController::class, 'close'])->name('property_repairs.close');
            Route::post('/{repairIssue}/resisquare', [\App\Http\Controllers\Backend\RepairDeskController::class, 'store'])->name('property_repairs.desk.store');
            Route::post('/{repairIssue}/resisquare/withdraw', [\App\Http\Controllers\Backend\RepairDeskController::class, 'withdraw'])->name('property_repairs.desk.withdraw');

            Route::controller(RepairJobOfferController::class)->group(function () {
                Route::get('/{repairIssue}/find-contractor', 'find')->name('property_repairs.marketplace.find');
                Route::post('/{repairIssue}/job-offers', 'store')->name('property_repairs.job_offers.store');
                Route::post('/{repairIssue}/invite-contractor', 'invite')->name('property_repairs.marketplace.invite');
                Route::post('/{repairIssue}/contractor-request/close', 'close')->name('property_repairs.marketplace.close');
                Route::post('/contractors/{contractor}/favourite', 'favourite')->name('property_repairs.marketplace.favourite');
                Route::get('/job-offers/{offer}/confirm', 'confirm')->name('property_repairs.job_offers.confirm');
                Route::post('/job-offers/{offer}/accept', 'accept')->name('property_repairs.job_offers.accept');
                Route::post('/job-offers/{offer}/decline', 'decline')->name('property_repairs.job_offers.decline');
                Route::post('/job-offers/{offer}/reconfirm', 'reconfirm')->name('property_repairs.job_offers.reconfirm');
                Route::post('/job-offers/{offer}/withdraw', 'withdraw')->name('property_repairs.job_offers.withdraw');
                Route::post('/job-offers/{offer}/cancel', 'cancel')->name('property_repairs.job_offers.cancel');
                Route::post('/job-offers/{offer}/complete', 'complete')->name('property_repairs.job_offers.complete');
                Route::post('/job-offers/{offer}/dispute', 'dispute')->name('property_repairs.job_offers.dispute');
                Route::post('/job-offers/{offer}/messages', 'message')->middleware('throttle:30,1')->name('property_repairs.job_offers.message');
                Route::post('/job-offers/{offer}/variations/{variation}', 'decideVariation')->name('property_repairs.job_offers.variation');
                Route::post('/job-offers/{offer}/reschedule', 'reschedule')->name('property_repairs.job_offers.reschedule');
                Route::post('/job-offers/{offer}/rate', 'rate')->name('property_repairs.job_offers.rate');
                Route::get('/job-offers/{offer}/completion-photos/{index}', 'completionPhoto')->whereNumber('index')->name('property_repairs.job_offers.completion_photo');
                Route::get('/job-offers/{offer}/invoice', 'invoice')->name('property_repairs.job_offers.invoice');
                Route::post('/job-offers/{offer}/invoice/pay', 'invoicePay')->name('property_repairs.job_offers.invoice.pay');
                Route::get('/job-offers/{offer}/invoice/paid', 'invoiceReturn')->name('property_repairs.job_offers.invoice.return');
            });
        });

        Route::prefix('/job-types')->group(function () {
            Route::controller(JobTypeController::class)->group(function () {
                Route::get('/list', 'index')->name('job_types.index');  // List all job types
                Route::get('/show/{id}', 'show')->name('job_types.show');  // Show single job type
                Route::get('/edit/{id}', 'edit')->name('job_types.edit');  // Edit job type
                Route::put('/update/{id}', 'update')->name('job_types.update');  // Update job type
                Route::delete('/delete/{id}', 'destroy')->name('job_types.delete');  // Delete job type

                Route::post('/store', 'store')->name('job_types.store');  // Store new job type

                Route::get('/parent/{parentId}/subcategories', 'getSubTypes')->name('job_types.getSubCategories');  // Fetch subcategories
                Route::get('/get-all', 'getAllJobTypes')->name('job_types.getAll');  // Fetch all job types
            });
        });

        Route::prefix('/work-orders')->group(function () {
            Route::controller(WorkOrderController::class)->group(function () {
                Route::post('/store', 'store')->name('work_orders.store');  // Save new work order
                Route::get('/get/{repairIssueId}', 'getWorkOrder')->name('work_orders.get');  // Get work order by repair issue id
                Route::get('/generate-pdf/{id}', 'generateWorkOrderPDF')->name('workorder.generate.invoice');
                Route::post('/send/{id}', 'sendWorkOrder')->name('work_orders.send');
            });
        });

        Route::prefix('/invoices')->group(function () {
            Route::controller(InvoiceController::class)->group(function () {
                Route::get('/', 'index')->name('invoices.index');
                Route::post('/generate/{workOrderId}', 'createFromWorkOrder')->name('invoices.generate');
                Route::get('/view/{id}', 'show')->name('invoices.show');
                Route::get('/download/{id}', 'download')->name('invoices.download');
                Route::post('/mark-paid/{id}', 'markAsPaid')->name('invoices.mark_paid');

                Route::get('/edit/{invoice}', 'edit')->name('invoices.edit');
                Route::put('/update/{invoice}', 'update')->name('invoices.update');

                Route::get('/search', 'ajaxSearch')->name('invoices.search');
                Route::get('/{invoice}/json', 'ajaxGet')->name('invoices.json');
            });
        });
    });

    /*Route::group(['prefix' => 'calendar', 'as' => 'backend.events.'], function () {
        Route::controller(EventController::class)->group(function () {
            Route::get('/events', 'index')->name('index');
            Route::get('/events/create', 'create')->name('create');
            Route::post('/events/store', 'store')->name('store');
            Route::get('/events/{event}', 'show')->name('show');
            Route::get('/events/edit/{event}', 'edit')->name('edit');
            Route::get('/api/subtypes/{typeId}', 'subtypes')->name('subtypes');
            Route::put('/events/update/{event}', 'update')->name('update');
            Route::delete('/events/delete/{event}', 'destroy')->name('destroy');
        });
    });*/

    Route::group(['prefix' => 'calendar', 'as' => 'backend.events.', 'middleware' => ['current.account', 'account.status']], function () {
        Route::controller(EventController::class)->group(function () {
            
            // Fetch all instances in a given date range for FullCalendar.
            Route::get('/', 'view')->name('calendar');
            Route::get('/instances', 'index')->name('index');

            // Create new event or master event.
            Route::post('/instances/store', 'store')->name('store');

            // “updateInstance” for instance drag/drop.
            Route::post('/instances/update/{instance}', 'updateInstance')->name('updateInstance');

            // Endpoints for master-level edits (e.g. change recurrence rule):
            Route::put('/master/update/{event}', 'updateMaster')->name('updateMaster');

            // Cancel an instance by ID.
            Route::post('/instances/cancel/{id}', 'cancelInstance')->name('cancelInstance');

            // Delete an instance by ID[single, series, future].
            Route::post('/instances/delete/{id}', 'deleteInstance')->name('deleteInstance');

            Route::post('/instances/change-status/{id}', 'changeStatus')->name('changeStatus');
            Route::post('/instances/{event}/respond', 'respond')->name('respond');
            Route::get('/events', 'list')->name('list');

        });
    });

    // Event Types CRUD
    Route::group(['prefix'=>'', 'as'=>'backend.'], function() {
        Route::resource('event-types', EventTypeController::class)
            ->names([
                'index'   => 'event_types.index',
                'create'  => 'event_types.create',
                'store'   => 'event_types.store',
                'show'    => 'event_types.show',
                'edit'    => 'event_types.edit',
                'update'  => 'event_types.update',
                'destroy' => 'event_types.destroy'
            ]);

        Route::resource('event-sub-types', EventSubTypeController::class)
            ->names([
                'index'   => 'event_sub_types.index',
                'create'  => 'event_sub_types.create',
                'store'   => 'event_sub_types.store',
                'show'    => 'event_sub_types.show',
                'edit'    => 'event_sub_types.edit',
                'update'  => 'event_sub_types.update',
                'destroy' => 'event_sub_types.destroy'
            ]);

        // AJAX route to fetch subtypes by type ID:
        Route::get('api/event-sub-types/{typeId}', [EventSubTypeController::class, 'byType'])
            ->name('api.event_sub_types.byType');

        // Account Headers CRUD
        Route::resource('account-headers', AccountHeaderController::class)
            ->names([
                'index'   => 'account_headers.index',
                'create'  => 'account_headers.create',
                'store'   => 'account_headers.store',
                'show'    => 'account_headers.show',
                'edit'    => 'account_headers.edit',
                'update'  => 'account_headers.update',
                'destroy' => 'account_headers.destroy',
            ]);

        Route::prefix('accounting')->name('accounting.')->middleware(['current.account', 'account.status'])->group(function () {
            Route::resource('masters/banks', BankController::class)
                ->except(['show'])
                ->names('masters.banks');

            Route::resource('masters/payment-methods', AccountingPaymentMethodController::class)
                ->except(['show'])
                ->names('masters.payment_methods');

            Route::resource('masters/income-categories', AccountingIncomeCategoryController::class)
                ->except(['show'])
                ->names('masters.income_categories');

            Route::resource('masters/expense-categories', AccountingExpenseCategoryController::class)
                ->except(['show'])
                ->names('masters.expense_categories');

            Route::get('masters/invoice-headers/search', [SysInvoiceHeaderController::class, 'ajaxSearch'])
                ->name('masters.invoice_headers.search');
            Route::get('masters/invoice-headers/{invoiceHeader}/json', [SysInvoiceHeaderController::class, 'ajaxGet'])
                ->name('masters.invoice_headers.json');
            Route::resource('masters/invoice-headers', SysInvoiceHeaderController::class)
                ->except(['show'])
                ->names('masters.invoice_headers');

            Route::resource('masters/taxes', TaxController::class)
                ->except(['show'])
                ->names('masters.taxes');

            Route::resource('gl-accounts', GlAccountController::class)
                ->except(['show'])
                ->names('gl_accounts');

            Route::resource('gl-account-balances', GlAccountBalanceController::class)
                ->except(['show'])
                ->names('gl_account_balances');

            Route::resource('gl-journals', GlJournalController::class)
                ->except(['show'])
                ->names('gl_journals');

            Route::resource('gl-journal-lines', GlJournalLineController::class)
                ->except(['show'])
                ->names('gl_journal_lines');

            Route::get('sale/invoices/search', [SaleInvoiceController::class, 'ajaxSearchForReceipts'])
                ->name('sale.invoices.search');
            Route::get('sale/invoices/link-to-search', [SaleInvoiceController::class, 'linkToSearch'])
                ->name('sale.invoices.linkToSearch');
            Route::get('sale/invoices/property-context/{property}', [SaleInvoiceController::class, 'propertyContext'])
                ->name('sale.invoices.propertyContext');
            Route::get('sale/invoices/tenancy-context/{property}/{tenant}', [SaleInvoiceController::class, 'tenancyContext'])
                ->name('sale.invoices.tenancyContext');
            Route::get('sale/invoices/{invoice}/json', [SaleInvoiceController::class, 'ajaxGetForReceipts'])
                ->name('sale.invoices.json');
            Route::resource('sale/invoices', SaleInvoiceController::class)
                ->names('sale.invoices');
            Route::post('sale/invoices/{invoice}/pay', [SaleInvoiceController::class, 'pay'])
                ->name('sale.invoices.pay');
            Route::get('sale/invoices/{invoice}/paid', [SaleInvoiceController::class, 'markPaid'])
                ->name('sale.invoices.paid');
            Route::post('sale/invoices/{invoice}/apply-credit', [SaleInvoiceController::class, 'applyCredit'])
                ->name('sale.invoices.applyCredit');
            Route::post('sale/invoices/advance', [SaleInvoiceController::class, 'storeAdvance'])
                ->name('sale.invoices.storeAdvance');
            Route::post('sale/invoices/{invoice}/undo-credit/{payment}', [SaleInvoiceController::class, 'undoCredit'])
                ->name('sale.invoices.undoCredit');
            Route::get('sale/invoices/{invoice}/pdf', [SaleInvoiceController::class, 'pdf'])
                ->name('sale.invoices.pdf');

            Route::resource('sale/credit-notes', CreditNoteController::class)
                ->except(['show'])
                ->names('sale.credit_notes');

            Route::resource('purchase/invoices', AccountingPurchaseInvoiceController::class)
                ->except(['show'])
                ->names('purchase.invoices');

            Route::resource('purchase/debit-notes', DebitNoteController::class)
                ->except(['show'])
                ->names('purchase.debit_notes');

            Route::resource('receipts', ReceiptController::class)
                ->names('receipts');
            Route::get('receipts/{receipt}/pdf', [ReceiptController::class, 'pdf'])->name('receipts.pdf');

            Route::get('statements/customers', [StatementController::class, 'customer'])->name('statements.customers');
            Route::get('statements/accounts', [StatementController::class, 'account'])->name('statements.accounts');
            Route::get('uncharged-repair-work-orders', [UnchargedRepairWorkOrderController::class, 'index'])
                ->name('uncharged_repair_work_orders.index');

            Route::get('reports/trial-balance', [ReportController::class, 'trialBalance'])->name('reports.trial_balance');
            Route::get('reports/profit-loss', [ReportController::class, 'profitLoss'])->name('reports.profit_loss');
            Route::get('reports/balance-sheet', [ReportController::class, 'balanceSheet'])->name('reports.balance_sheet');
            Route::get('reports/ar-aging', [ReportController::class, 'arAging'])->name('reports.ar_aging');
            Route::get('reports/ap-aging', [ReportController::class, 'apAging'])->name('reports.ap_aging');

            Route::get('bank-reconciliation', [BankReconciliationController::class, 'index'])->name('bank_reconciliation.index');
            Route::post('bank-reconciliation/reconcile', [BankReconciliationController::class, 'reconcile'])->name('bank_reconciliation.reconcile');

            Route::resource('fixed-assets', FixedAssetController::class)->names('fixed_assets');

            Route::get('payments/all-transactions', [PaymentController::class, 'all'])->name('payments.all');
            Route::get('payments/incomes', [PaymentController::class, 'incomes'])->name('payments.incomes');
            Route::get('payments/expenses', [PaymentController::class, 'expenses'])->name('payments.expenses');
            Route::get('payments/general-entry', [PaymentController::class, 'general'])->name('payments.general');

            Route::resource('payments', PaymentController::class)
                ->except(['show'])
                ->names('payments');
        });
        
        
        // Transactions CRUD
        Route::resource('transactions', TransactionController::class)
            ->names([
                'index'   => 'transactions.index',
                'create'  => 'transactions.create',
                'store'   => 'transactions.store',
                'show'    => 'transactions.show',
                'edit'    => 'transactions.edit',
                'update'  => 'transactions.update',
                'destroy' => 'transactions.destroy',
            ]);
    
        // Transaction Categories CRUD
        Route::resource('transaction-categories', TransactionCategoryController::class)
            ->names([
                'index'   => 'transaction_categories.index',
                'create'  => 'transaction_categories.create',
                'store'   => 'transaction_categories.store',
                'show'    => 'transaction_categories.show',
                'edit'    => 'transaction_categories.edit',
                'update'  => 'transaction_categories.update',
                'destroy' => 'transaction_categories.destroy',
            ]);

        // Purchase invoices
        Route::resource('purchase_invoices', PurchaseInvoiceController::class)->only(['index','create','store','show','edit','update']);

        // Notes (credit/debit)
        Route::controller(AccountsNoteApplicationController::class)->group(function () {
            Route::post('credit-notes','storeCredit')->name('credit_notes.store');
            Route::get('credit-notes/{creditNote}','showCredit')->name('credit_notes.show');

            Route::post('debit-notes','storeDebit')->name('debit_notes.store');
            Route::get('debit-notes/{debitNote}','showDebit')->name('debit_notes.show');
                
            // Apply note
            Route::post('note-applications',[AccountsNoteApplicationController::class,'store'])->name('note_applications.store');
        });

        // Refunds route you already added earlier
        Route::post('notes/refund',[AccountsNoteApplicationController::class,'store'])->name('notes.refund.store');

    });


    // website setting
    Route::group(['prefix' => 'website', 'as' => 'website.', 'middleware' => ['current.account', 'account.status', 'not.portal']], function () {
        Route::controller(WebsiteController::class)->group(function () {
            Route::get('/footer', 'footer')->name('footer');
            Route::get('/header', 'header')->name('header');
            Route::get('/appearance', 'appearance')->name('appearance');
        });
    });

    // Business Settings
    Route::controller(BusinessSettingsController::class)->middleware(['current.account', 'account.status', 'not.portal'])->group(function () {
        Route::post('/business-settings/update', 'update')->name('business_settings.update');
        Route::get('/smtp-settings', 'smtp_settings')->name('smtp_settings.index');
        Route::post('/env_key_update', 'env_key_update')->name('env_key_update.update');
    });

    
    // Staff Roles
    Route::resource('roles', RoleController::class)
        ->except(['show', 'edit', 'destroy'])
        ->middleware(['current.account', 'account.status', 'not.portal']);
    Route::controller(RoleController::class)->middleware(['current.account', 'account.status', 'not.portal'])->group(function () {
        Route::get('/roles/edit/{id}', 'edit')->name('roles.edit');
        Route::get('/roles/destroy/{id}', 'destroy')->name('roles.destroy');

        // Add Permissiom
        Route::post('/roles/add_permission', 'add_permission')->name('roles.permission');
    });

    // Staff
    Route::resource('staffs', StaffController::class)
        ->except(['show', 'destroy'])
        ->middleware(['current.account', 'account.status', 'not.portal']);
    Route::get('/staffs/destroy/{id}', [StaffController::class, 'destroy'])
        ->middleware(['current.account', 'account.status', 'not.portal'])
        ->name('staffs.destroy');

    // Contractor compliance review (no SaaS account is created)
    Route::prefix('registrations/contractors')->name('admin.registrations.contractors.')
        ->controller(ContractorReviewController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/all', 'listContractors')->name('directory');
            Route::get('/settings', 'settings')->name('settings');
            Route::post('/settings', 'saveSettings')->name('settings.save');
            Route::get('/coverage', 'coverage')->name('coverage');
            Route::get('/jobs', 'jobs')->name('jobs');
            Route::post('/jobs/compliance/{offer}/resolve', 'resolveComplianceDispute')->whereNumber('offer')->name('jobs.compliance.resolve');
            Route::post('/jobs/{offer}/override', 'override')->name('jobs.override');
            Route::get('/payouts', 'payouts')->name('payouts');
            Route::post('/payouts/{payment}', 'markPayout')->whereNumber('payment')->name('payouts.sent');
            Route::post('/payouts/compliance/{payment}', 'markCompliancePayout')->whereNumber('payment')->name('payouts.compliance');
            Route::post('/legacy-invitations', 'inviteLegacy')->name('legacy');
            Route::get('/{profile}', 'show')->whereNumber('profile')->name('show');
            Route::get('/{profile}/documents/{document}', 'document')->whereNumber('profile')->name('document');
            Route::post('/{profile}/documents/{document}', 'decideDocument')->whereNumber('profile')->name('document.decide');
            Route::post('/{profile}/trades/{trade}', 'decideTrade')->whereNumber('profile')->name('trade.decide');
            Route::post('/{profile}/approve', 'approve')->whereNumber('profile')->name('approve');
            Route::post('/{profile}/pack', 'decidePack')->whereNumber('profile')->name('pack');
            Route::post('/{profile}/changes', 'requestChanges')->whereNumber('profile')->name('changes');
            Route::post('/{profile}/reject', 'reject')->whereNumber('profile')->name('reject');
            Route::post('/{profile}/suspend', 'suspend')->whereNumber('profile')->name('suspend');
            Route::post('/{profile}/reinstate', 'reinstate')->whereNumber('profile')->name('reinstate');
            Route::post('/{profile}/remove', 'remove')->whereNumber('profile')->name('remove');
        });

    // Registrations (public sign-up approvals)
    Route::prefix('registrations')->name('admin.registrations.')
        ->middleware(['role:Super Admin', 'permission:manage registrations'])
        ->controller(\App\Http\Controllers\Backend\RegistrationController::class)->group(function () {
        Route::get('/',                    'index')->name('index');
        Route::get('/{id}',                'show')->name('show');
        Route::post('/{id}/approve',       'approve')->name('approve');
        Route::post('/{id}/reject',        'reject')->name('reject');
        Route::post('/{id}/permissions',   'updatePermissions')->name('permissions');
    });

    
    Route::post('/upload-note-image', function (Request $request) {
        if ($request->hasFile('file')) {
            $upload = Upload::storeFile($request->file('file'));
            return response()->json(['url' => asset('storage/' . $upload->file_name)]);
        }
        return response()->json(['error' => 'No file uploaded'], 400);
    })->middleware(['current.account', 'account.status'])->name('notes.upload_image');
    
    // Email Template
    Route::resource('email-templates', EmailTemplateController::class)->except(['index']);
    Route::controller(EmailTemplateController::class)->group(function () {
        Route::get('/email-template/{id}', 'index')->name('email-templates.index');
        Route::post('/email-template/update-status', 'updateStatus')->name('email-template.update-status');
        Route::post('/test/smtp', 'testEmail')->name('test.smtp');
    });

    // OTP / SMS Configuration
    Route::prefix('otp-configuration')->name('otp.')->controller(\App\Http\Controllers\Backend\OTPController::class)->group(function () {
        Route::get('/',                    'configure_index')->name('index');
        Route::post('/update/activation',  'updateActivationSettings')->name('activation');
        Route::post('/update/credentials', 'update_credentials')->name('credentials');
    });

    // SMS Templates
    Route::prefix('sms-templates')->name('sms-templates.')->controller(\App\Http\Controllers\Backend\SmsTemplateController::class)->group(function () {
        Route::get('/',          'index')->name('index');
        Route::get('/{id}/edit', 'edit')->name('edit');
        Route::put('/{id}',      'update')->name('update');
    });

});

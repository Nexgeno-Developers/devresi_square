<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\EmailChangeController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\Backend\AizUploadController;
use App\Http\Controllers\Frontend\ContractorClaimController;
use App\Http\Controllers\Frontend\ContractorJobController;
use App\Http\Controllers\Frontend\ContractorProfileController;
use App\Http\Controllers\Frontend\CustomerStatementController;
use App\Http\Controllers\Frontend\FormController;
use App\Http\Controllers\Frontend\FrontendController;
use App\Http\Controllers\Frontend\RepairQuoteController;
use App\Http\Controllers\Frontend\RepairVisitController;
use Illuminate\Support\Facades\Route;
use niklasravnsborg\LaravelPdf\Facades\Pdf;

Route::get('/migrate', [\App\Http\Controllers\SchemaMigrateController::class, 'show'])
    ->middleware(['auth', 'throttle:20,1'])
    ->name('schema.migrate.show');
Route::post('/migrate', [\App\Http\Controllers\SchemaMigrateController::class, 'store'])
    ->middleware(['auth', 'throttle:5,1'])
    ->name('schema.migrate.store');

Route::post('/stripe/webhook', [\App\Http\Controllers\Webhook\StripeWebhookController::class, 'handle'])->name('stripe.webhook');
Route::post('/stripe/rent/webhook', [\App\Http\Controllers\Webhook\StripeRentWebhookController::class, 'handle'])->name('stripe.rent.webhook');

// Route::get('/test-pdf', function() {
//     $pdf = PDF::loadHTML('<h1>Hello World</h1>');
//     return $pdf->download('test.pdf');
// });

// /migrate applies migrations that have not run yet. Super Admin only. It never seeds or wipes.

// Group for web routes
Route::group(['middleware' => 'web'], function () {

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Public sign-in and sign-up. Closed while PRELAUNCH_MODE is on.
    Route::middleware('prelaunch')->group(function () {
        // Auth routes
        Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.post');

        Route::get('/register/contractor', [RegistrationController::class, 'showContractorForm'])->name('register.contractor');
        Route::post('/register/contractor', [RegistrationController::class, 'submitContractor'])->middleware('throttle:auth-mail')->name('register.contractor.post');

        // Public Registration (OTP flow — email or phone)
        Route::get('/register',              [RegistrationController::class, 'showForm'])->name('register');
        Route::post('/register',             [RegistrationController::class, 'submit'])->middleware('throttle:auth-mail')->name('register.post');
        Route::get('/register/verify-otp',   [RegistrationController::class, 'showOtpForm'])->name('register.verify.otp');
        Route::post('/register/verify-otp',  [RegistrationController::class, 'verifyOtp'])->middleware('throttle:otp')->name('register.verify.otp.post');
        Route::post('/register/resend-otp',  [RegistrationController::class, 'resendOtp'])->middleware('throttle:auth-mail')->name('register.resend.otp');
    });

    // Shown instead of sign-in and sign-up before launch.
    Route::get('/coming-soon', fn () => config('prelaunch.enabled')
        ? view('frontend.coming-soon')
        : redirect()->route('home'))->name('coming-soon');

    // Local-only OTP lookup for signup debugging. 404 outside local+APP_DEBUG.
    Route::get('/_debug/registration-otp', [\App\Http\Controllers\Auth\DebugRegistrationOtpController::class, 'show'])
        ->name('debug.registration.otp');

    // Frontend routes
    Route::get('/', [FrontendController::class, 'index'])->name('home');
    Route::get('/pricing', [FrontendController::class, 'pricing'])->name('pricing');
    Route::get('/robots.txt', function () {
        $body = implode("\n", [
            'User-agent: *',
            'Allow: /',
            'Disallow: /admin',
            'Disallow: /aiz-uploader',
            'Disallow: /contractor',
            'Disallow: /_debug',
            'Disallow: /migrate',
            '',
            'Sitemap: '.url('/sitemap.xml'),
            '',
        ]);

        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    })->name('robots');
    Route::get('/sitemap.xml', function () {
        $locs = collect([
            route('home'),
            route('pricing'),
            ...(config('prelaunch.enabled') ? [] : [route('login'), route('register')]),
        ])->map(fn (string $url) => '<url><loc>'.e($url).'</loc></url>')->implode('');

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$locs.'</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    })->name('sitemap');
    // Handle GET /logout gracefully (e.g. from email links or direct URL)
    Route::get('/logout', function () {
        \Illuminate\Support\Facades\Auth::logout();
        return redirect()->route('login');
    });

    // Password Reset Routes
    Route::middleware('prelaunch')->group(function () {
        Route::get('/password/forgot', [PasswordResetController::class, 'showLinkRequestForm'])->name('password.request');
        Route::post('/password/email', [PasswordResetController::class, 'sendResetLinkEmail'])->middleware('throttle:auth-mail')->name('password.email');
        Route::get('/password/reset/form/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset.form');
        Route::post('/password/reset/', [PasswordResetController::class, 'reset'])->middleware('throttle:login')->name('password.reset');
    });
    Route::get('/email/confirm/{token}', [EmailChangeController::class, 'confirm'])
        ->middleware('throttle:20,1')
        ->where('token', '[A-Za-z0-9]+')
        ->name('email.confirm');

    // Customer self-serve statement
    Route::middleware(['auth', 'current.account', 'account.status', 'landlord.restricted'])->group(function () {
        Route::get('/customer/statements', [CustomerStatementController::class, 'show'])->name('customer.statements');
    });


    // Contractor marketplace. Old repair list redirects here and is not the product path.
    Route::middleware(['auth'])->prefix('contractor')->name('contractor.')->group(function () {
        Route::get('/repairs', function () {
            abort_unless(auth()->user()?->hasRole('Contractor'), 403);

            return redirect()->route('contractor.jobs.index');
        })->name('repairs.index');
        Route::get('/repairs/{id}', function () {
            abort_unless(auth()->user()?->hasRole('Contractor'), 403);

            return redirect()->route('contractor.jobs.index');
        })->name('repairs.show');

        Route::get('/jobs', [ContractorJobController::class, 'index'])->name('jobs.index');
        Route::get('/jobs/{offer}', [ContractorJobController::class, 'show'])->name('jobs.show');
        Route::post('/jobs/{offer}/quote', [ContractorJobController::class, 'quote'])->name('jobs.quote');
        Route::post('/jobs/{offer}/decline', [ContractorJobController::class, 'decline'])->name('jobs.decline');
        Route::get('/compliance-jobs/{offer}', [ContractorJobController::class, 'complianceShow'])->name('jobs.compliance.show');
        Route::post('/compliance-jobs/{offer}/quote', [ContractorJobController::class, 'complianceQuote'])->name('jobs.compliance.quote');
        Route::post('/compliance-jobs/{offer}/decline', [ContractorJobController::class, 'complianceDecline'])->name('jobs.compliance.decline');
        Route::post('/compliance-jobs/{offer}/progress', [ContractorJobController::class, 'complianceProgress'])->name('jobs.compliance.progress');
        Route::post('/compliance-jobs/{offer}/messages', [ContractorJobController::class, 'complianceMessage'])->middleware('throttle:30,1')->name('jobs.compliance.message');
        Route::post('/compliance-jobs/{offer}/variations', [ContractorJobController::class, 'complianceVariation'])->name('jobs.compliance.variation');
        Route::post('/compliance-jobs/{offer}/variations/{variation}/withdraw', [ContractorJobController::class, 'complianceWithdrawVariation'])->name('jobs.compliance.variation.withdraw');
        Route::post('/compliance-jobs/{offer}/reschedule', [ContractorJobController::class, 'complianceReschedule'])->name('jobs.compliance.reschedule');
        Route::post('/compliance-jobs/{offer}/cancel', [ContractorJobController::class, 'complianceCancel'])->name('jobs.compliance.cancel');
        Route::post('/compliance-jobs/{offer}/dispute', [ContractorJobController::class, 'complianceDispute'])->name('jobs.compliance.dispute');
        Route::get('/compliance-jobs/{offer}/invoice', [ContractorJobController::class, 'complianceInvoice'])->name('jobs.compliance.invoice');
        Route::post('/compliance-jobs/{offer}/invoice', [ContractorJobController::class, 'complianceIssueInvoice'])->name('jobs.compliance.invoice.store');
        Route::post('/jobs/{offer}/withdraw', [ContractorJobController::class, 'withdraw'])->name('jobs.withdraw');
        Route::post('/jobs/{offer}/cancel', [ContractorJobController::class, 'cancel'])->name('jobs.cancel');
        Route::post('/jobs/{offer}/reconfirm', [ContractorJobController::class, 'reconfirm'])->name('jobs.reconfirm');
        Route::post('/jobs/{offer}/progress', [ContractorJobController::class, 'progress'])->name('jobs.progress');
        Route::post('/jobs/{offer}/dispute', [ContractorJobController::class, 'dispute'])->name('jobs.dispute');
        Route::get('/jobs/{offer}/photos/{upload}', [ContractorJobController::class, 'photo'])->name('jobs.photo');
        Route::post('/jobs/{offer}/messages', [ContractorJobController::class, 'message'])->middleware('throttle:30,1')->name('jobs.message');
        Route::post('/jobs/{offer}/variations', [ContractorJobController::class, 'variation'])->name('jobs.variation');
        Route::post('/jobs/{offer}/variations/{variation}/withdraw', [ContractorJobController::class, 'withdrawVariation'])->name('jobs.variation.withdraw');
        Route::post('/jobs/{offer}/reschedule', [ContractorJobController::class, 'reschedule'])->name('jobs.reschedule');
        Route::get('/jobs/{offer}/completion-photos/{index}', [ContractorJobController::class, 'completionPhoto'])->whereNumber('index')->name('jobs.completion_photo');
        Route::get('/jobs/{offer}/invoice', [ContractorJobController::class, 'invoice'])->name('jobs.invoice');
        Route::post('/jobs/{offer}/invoice', [ContractorJobController::class, 'issueInvoice'])->name('jobs.invoice.store');

        Route::post('/marketplace', [ContractorProfileController::class, 'acceptMarketplace'])->name('marketplace.accept');
        Route::get('/profile', [ContractorProfileController::class, 'edit'])->name('profile.edit');
        Route::get('/profile/bank', [ContractorProfileController::class, 'bank'])->name('profile.bank');
        Route::post('/profile/bank', [ContractorProfileController::class, 'updateBank'])->name('profile.bank.update');
        Route::post('/profile/business', [ContractorProfileController::class, 'updateBusiness'])->name('profile.business');
        Route::post('/profile/documents', [ContractorProfileController::class, 'updateDocuments'])->name('profile.documents');
        Route::post('/profile/reapply', [ContractorProfileController::class, 'reapply'])->name('profile.reapply');
    });

    // Contractor messages (contractors have no workspace membership).
    Route::middleware(['auth'])->prefix('contractor')->group(function () {
        \App\Support\Messaging\MessagingRoutes::register(\App\Support\Messaging\MessagingArea::CONTRACTOR);
    });

    Route::view('/contractor-terms', 'frontend.contractor.terms')->name('contractor.terms');
    // Public legal pages: open in pre-launch and after launch.
    Route::view('/privacy-policy', 'frontend.legal.privacy')->name('privacy');
    Route::permanentRedirect('/privacy', '/privacy-policy');
    Route::view('/terms', 'frontend.legal.terms')->name('terms');
    Route::view('/cookie-policy', 'frontend.legal.cookies')->name('cookie.policy');
    Route::middleware('prelaunch')->group(function () {
        Route::get('/contractor/claim/{user}', [ContractorClaimController::class, 'show'])
            ->middleware('throttle:20,1')
            ->name('contractor.claim');
        Route::post('/contractor/claim/{user}', [ContractorClaimController::class, 'store'])
            ->middleware('throttle:20,1')
            ->name('contractor.claim.store');
    });

    Route::get('/repair-visits/{offer}/confirm', [RepairVisitController::class, 'show'])
        ->middleware(['signed', 'throttle:30,1'])
        ->name('repair_visit.confirm');
    Route::post('/repair-visits/{offer}/confirm', [RepairVisitController::class, 'confirm'])
        ->middleware(['signed', 'throttle:30,1'])
        ->name('repair_visit.confirm.store');

    Route::middleware('legacy.contractors')->group(function () {
        Route::get('/repair-quotes/{assignment}/{token}', [RepairQuoteController::class, 'show'])
            ->middleware('signed')
            ->name('repair-quotes.show');
        Route::post('/repair-quotes/{assignment}/{token}', [RepairQuoteController::class, 'submit'])
            ->middleware('signed')
            ->name('repair-quotes.submit');
    });

});

// Optional: Redirect from '/admin' to the login page if not authenticated
Route::get('/admin', function () {
    return redirect(route('backend.login'));
});

// AIZ Uploader
Route::controller(AizUploadController::class)->middleware(['auth', 'current.account', 'account.status'])->group(function () {
    Route::post('/aiz-uploader', 'show_uploader');
    Route::post('/aiz-uploader/upload', 'upload');
    Route::get('/aiz-uploader/get_uploaded_files', 'get_uploaded_files');
    Route::post('/aiz-uploader/get_file_by_ids', 'get_preview_files');
    Route::get('/aiz-uploader/download/{id}', 'attachment_download')->name('download_attachment');
    Route::delete('/aiz-uploader/destroy/{id}', 'destroy')->name('aiz_uploader.destroy');
});

// uploaded files
// The old uploaded-files manager (its pages, a GET delete link and bulk delete) was never finished,
// so it is not routed. Uploads and deletes go through /aiz-uploader (DELETE, CSRF-protected).
Route::controller(AizUploadController::class)->middleware(['auth', 'current.account', 'account.status'])->group(function () {
    Route::get('/all-file', 'all_file');
});

Route::get('/helper', function () {
    return view('helper');
});


Route::get('/form/{type}', [FormController::class, 'show'])->name('form.show');
Route::post('/form/{type}', [FormController::class, 'submit'])->middleware('throttle:public-form')->name('form.submit');
// Calendly reports a booked time to the visitor's browser, which passes it on with this signed link.
Route::post('/form/book_demo/{submission}/booked', [FormController::class, 'booked'])
    ->middleware(['signed:relative', 'throttle:public-form'])
    ->name('form.demo.booked');

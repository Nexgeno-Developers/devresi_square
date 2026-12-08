<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\MailManager;
use App\Models\AccountContractor;
use App\Models\ContractorProfile;
use App\Models\OtpConfiguration;
use App\Models\Plan;
use App\Models\Registration;
use App\Models\User;
use App\Services\Saas\AccountProvisioningService;
use App\Services\Saas\AccountWelcomeEmailService;
use App\Services\Saas\CurrentAccountService;
use App\Services\Saas\StripeCheckoutService;
use App\Utility\SmsUtility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class RegistrationController extends Controller
{
    private const ACCOUNT_TYPES = [
        'landlord',
    ];

    private const BILLING_CYCLES = [
        'monthly',
        'annual',
    ];

    private const ACCOUNT_TYPE_TO_REGISTRATION_TYPE = [
        'landlord' => 'landlord',
    ];

    private function entryLandlordPlan(): ?Plan
    {
        return Plan::query()
            ->where('is_active', 1)
            ->where('target_account_type', 'landlord')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->first();
    }

    // ─── Step 1: Show registration form ──────────────────────────────────────
    public function showForm(Request $request)
    {
        $selectedPlan = null;
        $selectedBillingCycle = null;
        $selectedAccountType = null;
        $suggestedRegistrationType = null;

        if (! $request->filled('plan_id')) {
            $selectedPlan = $this->entryLandlordPlan();

            if (! $selectedPlan) {
                return redirect()
                    ->route('pricing')
                    ->with('error', 'No plan is available to start a trial.');
            }

            $selectedBillingCycle = 'monthly';
            $selectedAccountType = 'landlord';
            $suggestedRegistrationType = 'landlord';
        } else {
            $selectedPlan = Plan::query()
                ->where('is_active', 1)
                ->find($request->plan_id);

            $selectedBillingCycle = $request->input('billing_cycle');
            $selectedAccountType = $request->input('account_type');

            if (
                ! $selectedPlan
                || ! in_array($selectedBillingCycle, self::BILLING_CYCLES, true)
                || $selectedAccountType !== 'landlord'
                || $selectedPlan->target_account_type !== 'landlord'
            ) {
                return redirect()
                    ->route('pricing')
                    ->with('error', 'Selected plan is not available.');
            }

            $suggestedRegistrationType = self::ACCOUNT_TYPE_TO_REGISTRATION_TYPE[$selectedAccountType] ?? null;
        }

        $smsOtpAvailable = $this->smsOtpProviderIsReady();

        $otpChallenge = null;
        if (session('reg_id') && $request->session()->has('errors')) {
            $otpChallenge = Registration::query()->find(session('reg_id'));
        }

        return view('frontend.register', compact(
            'selectedPlan',
            'selectedBillingCycle',
            'selectedAccountType',
            'suggestedRegistrationType',
            'smsOtpAvailable',
            'otpChallenge'
        ));
    }

    // ─── Step 2: Submit form → save, send OTP, return JSON for AJAX ──────────
    public function submit(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'first_name' => 'required|string|max:100',
            'last_name'  => 'required|string|max:100',
            'email'      => [
                'required',
                'email:rfc,dns',
                // Allow reapply if previous registration was rejected
                \Illuminate\Validation\Rule::unique('registrations', 'email')->where(fn ($q) =>
                    $q->whereNotIn('status', ['rejected'])
                ),
                'unique:users,email',
            ],
            'phone'      => [
                'nullable',
                'string',
                'regex:/^\+?[0-9\s\-\(\)]{7,20}$/',
            ],
            'type'       => 'required|in:landlord',
            'verify_via' => 'required|in:email,phone',
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'plan_id' => ['required', 'integer'],
            'billing_cycle' => ['required', Rule::in(self::BILLING_CYCLES)],
            'account_type' => ['required', Rule::in(self::ACCOUNT_TYPES)],
        ], [
            'email.email'           => 'Please enter a valid email address.',
            'email.unique'          => 'This email is already registered.',
            'phone.regex'           => 'Please enter a valid phone number.',
            'type.in'               => 'Please select a valid type.',
            'verify_via.required'   => 'Please choose how to verify your identity.',
        ]);

        $selectedPlan = null;

        // Extra: phone required when verify_via = phone
        $validator->after(function ($v) use ($request, &$selectedPlan) {
            if ($request->verify_via === 'phone' && empty(trim($request->phone ?? ''))) {
                $v->errors()->add('phone', 'Phone number is required when verifying via phone.');
            } elseif ($request->verify_via === 'phone' && ! $this->isUkMobile($this->normalizePhone((string) $request->phone))) {
                // Text codes cost money per message: only UK mobiles, so the form can't be used to text the world.
                $v->errors()->add('phone', 'We can only text codes to UK mobile numbers (starting 07). Choose email to verify instead.');
            }

            if (! $request->filled('plan_id')) {
                return;
            }

            $selectedPlan = Plan::query()
                ->where('is_active', 1)
                ->find($request->plan_id);

            if (! $selectedPlan) {
                $v->errors()->add('plan_id', 'Selected plan is not available.');
                return;
            }

            if (! in_array($request->billing_cycle, self::BILLING_CYCLES, true)) {
                $v->errors()->add('billing_cycle', 'Please choose monthly or annual billing.');
            }

            if ($request->account_type !== $selectedPlan->target_account_type) {
                $v->errors()->add('account_type', 'Selected account type does not match the selected plan.');
            }

            $expectedType = self::ACCOUNT_TYPE_TO_REGISTRATION_TYPE[$selectedPlan->target_account_type] ?? null;
            if ($expectedType && $request->type !== $expectedType) {
                $v->errors()->add('type', 'Please choose the registration type that matches the selected plan.');
            }
        });

        if ($validator->fails()) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        $otp = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $this->logDebugOtp($request->email, $otp);

        $registration = Registration::create([
            'first_name'     => $request->first_name,
            'last_name'      => $request->last_name,
            'email'          => $request->email,
            'phone'          => $request->phone,
            'type'           => $request->type,
            'verify_via'     => $request->verify_via,
            'password_hash'  => Hash::make($request->password),
            'otp_code'       => $otp,
            'otp_expires_at' => now()->addMinutes(2), // 2-minute expiry
            'status'         => 'pending',
            'ip'             => $request->ip(),
            'ref_url'        => $request->headers->get('referer'),
            'plan_id'        => $selectedPlan?->id,
            'billing_cycle'  => $selectedPlan ? $request->billing_cycle : null,
            'account_type'   => $selectedPlan?->target_account_type,
        ]);

        // Send OTP through the configured mail/SMS provider (do not swallow failures).
        try {
            if ($request->verify_via === 'email') {
                $this->sendEmailOtp($registration, $otp);
            } else {
                $this->sendPhoneOtp($registration, $otp);
            }
        } catch (\Throwable $e) {
            Log::error('Failed to send registration OTP: '.$e->getMessage());
            $registration->delete();

            $message = $request->verify_via === 'email'
                ? 'We could not send a verification email. Please try again in a moment.'
                : 'Phone OTP is not available. Please verify with email instead.';

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'errors' => ['verify_via' => [$message]]], 422);
            }

            return back()->withErrors(['verify_via' => $message])->withInput();
        }

        // Store in session for OTP step
        session(['reg_id' => $registration->id]);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->route('register.verify.otp');
    }

    // ─── Step 3: Show OTP entry page ─────────────────────────────────────────
    public function showOtpForm()
    {
        $regId = session('reg_id');
        if (!$regId) {
            return redirect()->route('register');
        }

        $registration = Registration::with('plan')->findOrFail($regId);

        if ($registration->isVerified()) {
            if ($registration->type === 'contractor' && $registration->user) {
                Auth::login($registration->user);

                return redirect()->route('contractor.jobs.index');
            }

            return view('frontend.register-pending-approval');
        }

        if ($registration->type === 'contractor') {
            return view('frontend.contractor.verify-otp', compact('registration'));
        }

        return view('frontend.register-verify-otp', compact('registration'));
    }

    // ─── Step 4: Verify OTP ───────────────────────────────────────────────────
    public function verifyOtp(
        Request $request,
        AccountProvisioningService $accountProvisioningService,
        AccountWelcomeEmailService $welcomeEmailService,
        StripeCheckoutService $stripeCheckoutService,
        CurrentAccountService $currentAccountService
    )
    {
        $request->validate([
            'otp' => 'required|digits:6',
        ]);

        $regId = session('reg_id');
        if (!$regId) {
            return redirect()->route('register');
        }

        $registration = Registration::with(['plan', 'account', 'user'])->findOrFail($regId);

        if ($registration->type === 'contractor' && $registration->user_id && $registration->otp_verified_at && $registration->user) {
            Auth::login($registration->user);

            return redirect()->route('contractor.jobs.index');
        }

        if ($registration->status === 'approved' && $registration->user && $registration->account) {
            Auth::login($registration->user);
            $currentAccountService->setCurrentAccount($registration->user, $registration->account->id);
            $welcomeEmailService->send($registration->account);

            return redirect()->route('backend.billing.index');
        }

        // Check expiry
        if ($registration->otp_expires_at && now()->isAfter($registration->otp_expires_at)) {
            return back()->withErrors(['otp' => 'OTP has expired. Please request a new one.']);
        }

        // Check code
        if ($registration->otp_code !== $request->otp) {
            return back()->withErrors(['otp' => 'Invalid OTP. Please try again.']);
        }

        if ($registration->type === 'contractor') {
            return $this->completeContractorSignup($registration, $currentAccountService);
        }

        $now = now();
        DB::beginTransaction();

        try {
            $registration->update([
                'otp_verified_at' => $now,
                'otp_code' => null,
                'email_verified_at' => $registration->verify_via === 'email' ? $now : $registration->email_verified_at,
                'phone_verified_at' => $registration->verify_via === 'phone' ? $now : $registration->phone_verified_at,
                'status' => 'verified',
            ]);

            $user = User::create([
                'first_name' => $registration->first_name,
                'last_name' => $registration->last_name,
                'email' => $registration->email,
                'phone' => $registration->phone,
                'user_type' => $registration->type,
                'status' => 1,
                'can_login' => 1,
                'password' => $registration->password_hash,
                'email_verified_at' => $registration->email_verified_at,
            ]);
            // Not mass-assignable on User, so set it explicitly.
            $user->forceFill(['email_verified_at' => $registration->email_verified_at])->save();

            $roleName = 'Landlord';
            $role = Role::findByName($roleName);
            $user->assignRole($role);

            $account = $accountProvisioningService->provisionFromRegistration($registration, $user, $user);

            // Keep trialing until Stripe Checkout starts successfully. Suspending
            // before checkout left local/dev (and failed Stripe) landlords stuck
            // on Billing with no first-home overlay.

            $registration->update([
                'status' => 'approved',
                'approved_at' => $now,
                'user_id' => $user->id,
                'password_hash' => null,
            ]);

            DB::commit();
        } catch (\Throwable $exception) {
            DB::rollBack();
            Log::error('Self-service registration provisioning failed', [
                'registration_id' => $registration->id,
                'error' => $exception->getMessage(),
            ]);

            return back()->withErrors(['otp' => 'We could not create your account. Please try again or contact support.']);
        }

        session()->forget('reg_id');
        Auth::login($user);
        $currentAccountService->setCurrentAccount($user, $account->id);
        $welcomeEmailService->send($account);

        try {
            $checkoutUrl = $stripeCheckoutService->createPlanCheckoutSession(
                $account,
                $account->currentSubscription()->with('plan')->firstOrFail()
            );

            // A checkout link is not a failed payment. The account stays on its
            // trial so closing Stripe does not lock the landlord out of the
            // workspace while billing still describes them as trialing.
            return redirect()->away($checkoutUrl);
        } catch (\Throwable $exception) {
            Log::error('Self-service Stripe checkout creation failed', [
                'registration_id' => $registration->id,
                'account_id' => $account->id,
                'error' => $exception->getMessage(),
            ]);

            // No Stripe session — stay trialing so the landlord can finish first-home
            // setup locally / when keys are missing, then retry Billing later.
            return redirect()
                ->route('backend.dashboard')
                ->with('error', 'Your trial account is ready. Checkout could not start — open Billing & Plan when you are ready to add a card.');
        }
    }

    public function showContractorForm(Request $request)
    {
        $invite = null;
        if ($request->filled('invite')) {
            $invite = AccountContractor::query()
                ->where('token', $request->string('invite')->toString())
                ->whereNull('contractor_user_id')
                ->first();
            if ($invite) {
                session(['contractor_invite' => $invite->token]);
            }
        }

        return view('frontend.register-contractor', compact('invite'));
    }

    public function submitContractor(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:200'],
            'email' => [
                'required',
                'email:rfc,dns',
                Rule::unique('registrations', 'email')->where(fn ($q) => $q->whereNotIn('status', ['rejected'])),
                'unique:users,email',
            ],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9\s\-\(\)]{10,20}$/'],
            'password' => ['required', 'string', 'min:8'],
            'terms' => ['accepted'],
        ], [
            'email.unique' => 'This email is already registered. Log in instead.',
            'phone.regex' => 'Enter a UK mobile number, for example 07700 900123.',
            'terms.accepted' => 'Please accept the contractor terms and privacy notice.',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput($request->except('password'));
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->logDebugOtp($request->email, $otp);

        [$firstName, $lastName] = $this->splitName($request->string('name')->toString());

        $registration = Registration::create([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $request->email,
            'phone' => preg_replace('/[^\d+]/', '', (string) $request->phone),
            'type' => 'contractor',
            'verify_via' => 'email',
            'password_hash' => Hash::make($request->password),
            'otp_code' => $otp,
            'otp_expires_at' => now()->addMinutes(2),
            'status' => 'pending',
            'ip' => $request->ip(),
            'ref_url' => $request->headers->get('referer'),
        ]);

        try {
            $this->sendEmailOtp($registration, $otp);
        } catch (\Throwable $e) {
            Log::error('Failed to send contractor registration OTP: '.$e->getMessage());
            $registration->delete();

            return back()->withErrors(['email' => 'We could not send a verification email. Please try again in a moment.'])->withInput();
        }

        session(['reg_id' => $registration->id]);

        return redirect()->route('register.verify.otp');
    }

    private function completeContractorSignup(Registration $registration, CurrentAccountService $currentAccountService)
    {
        if ($registration->user_id && $registration->user) {
            Auth::login($registration->user);

            return redirect()->route('contractor.jobs.index');
        }

        DB::beginTransaction();
        try {
            $now = now();
            $registration->update([
                'otp_verified_at' => $now,
                'otp_code' => null,
                'email_verified_at' => $now,
                'status' => 'verified',
            ]);

            $user = User::create([
                'first_name' => $registration->first_name,
                'last_name' => $registration->last_name,
                'name' => trim($registration->first_name.' '.$registration->last_name),
                'email' => $registration->email,
                'phone' => $registration->phone,
                'user_type' => 'contractor',
                'status' => 1,
                'can_login' => 1,
                'password' => $registration->password_hash,
                'email_verified_at' => $now,
            ]);

            $role = Role::findOrCreate('Contractor', 'web');
            $user->assignRole($role);

            $profile = ContractorProfile::create([
                'user_id' => $user->id,
                'legal_name' => trim($registration->first_name.' '.$registration->last_name),
                'phone' => $registration->phone,
                'approval_status' => ContractorProfile::DRAFT,
                'terms_accepted_at' => $now,
                'privacy_version' => config('contractor_marketplace.privacy_version'),
            ]);
            $profile->log('signed_up', $user, null, 'Accepted contractor terms and privacy notice '.config('contractor_marketplace.privacy_version').'.');

            $registration->update([
                'user_id' => $user->id,
                'password_hash' => null,
            ]);

            app(\App\Services\Contractors\ContractorDirectory::class)->claimInvites($user, session('contractor_invite'));

            DB::commit();
        } catch (\Throwable $exception) {
            DB::rollBack();
            Log::error('Contractor signup failed', [
                'registration_id' => $registration->id,
                'error' => $exception->getMessage(),
            ]);

            return back()->withErrors(['otp' => 'We could not create your account. Please try again or contact support.']);
        }

        session()->forget(['reg_id', 'contractor_invite']);
        Auth::login($user);
        $currentAccountService->clearCurrentAccount();

        app(\App\Services\Contractors\ContractorMail::class)->toUser(
            $user,
            'Welcome to '.config('app.name').' for contractors',
            '<p>Hi '.e($user->first_name).',</p><p>Your account is set up. Next, tell us your trades and add the documents they need. It takes a few minutes and works from your phone.</p>'
                .'<p><a href="'.e(route('contractor.profile.edit')).'">Finish your profile</a></p>'
        );

        return redirect()->route('contractor.profile.edit');
    }

    // ─── Resend OTP ───────────────────────────────────────────────────────────
    public function resendOtp(Request $request)
    {
        $regId = session('reg_id');
        if (!$regId) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'Session expired. Please register again.'], 400);
            }
            return redirect()->route('register');
        }

        $registration = Registration::findOrFail($regId);

        // At most 3 new codes per sign-up every 15 minutes, whatever IP they come from.
        $resendKey = 'register-resend:'.$registration->id;
        if (RateLimiter::tooManyAttempts($resendKey, 3)) {
            $msg = 'Too many new codes requested. Please wait a few minutes and try again.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 429);
            }

            return back()->withErrors(['otp' => $msg]);
        }
        RateLimiter::hit($resendKey, 15 * 60);

        $otp = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $this->logDebugOtp($registration->email, $otp);

        $registration->update([
            'otp_code'       => $otp,
            'otp_expires_at' => now()->addMinutes(2),
        ]);

        try {
            if ($registration->verify_via === 'email') {
                $this->sendEmailOtp($registration, $otp);
                $msg = 'A new OTP has been sent to your email.';
            } else {
                $this->sendPhoneOtp($registration, $otp);
                $msg = 'A new OTP has been sent to your phone.';
            }
        } catch (\Throwable $e) {
            Log::error('Failed to resend registration OTP: '.$e->getMessage());
            $msg = 'We could not send a new code. Please try again.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }

            return back()->withErrors(['otp' => $msg]);
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $msg]);
        }

        flash($msg)->success();
        return back();
    }

    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [];
        $first = $parts[0] ?? 'Contractor';
        $last = $parts[1] ?? $first;

        return [$first, $last];
    }

    // ─── Send OTP via email ───────────────────────────────────────────────────
    private function sendEmailOtp(Registration $registration, string $otp): void
    {
        $mailer = config('mail.default');

        if (! app()->environment('testing') && in_array($mailer, ['log', 'array'], true)) {
            throw new \RuntimeException('Mailer is '.$mailer.'; SMTP must be configured for email OTP.');
        }

        $name = $registration->first_name;
        $appName = config('app.name');
        $placeholders = [
            'first_name' => (string) $name,
            'app_name' => (string) $appName,
            'otp' => $otp,
        ];
        $template = \App\Models\EmailTemplate::getByIdentifier('signup_otp');

        if ($template) {
            $subject = render_template($template->subject, $placeholders);
            $content = $template->replace($placeholders, ['otp']);
        } else {
            $subject = "Your {$appName} verification code: {$otp}";
            $content = "
                <p>Hi {$name},</p>
                <p>Your verification code for <strong>{$appName}</strong> is:</p>
                <p style='text-align:center; margin:24px 0;'>
                    <span style='font-size:36px; font-weight:bold; letter-spacing:8px;
                                 background:#f0f4ff; padding:12px 24px; border-radius:8px;
                                 display:inline-block; font-family:monospace;'>
                        {$otp}
                    </span>
                </p>
                <p>This code expires in <strong>2 minutes</strong>.</p>
                <p style='color:#6c757d; font-size:13px;'>
                    If you did not request this, please ignore this email.
                </p>
            ";
        }

        Mail::mailer($mailer)
            ->to($registration->email)
            ->send(new MailManager([
                'subject' => $subject,
                'content' => $content,
                'attachments' => [],
            ]));

        Log::info("Email OTP sent to {$registration->email} via {$mailer}");
    }

    private function sendPhoneOtp(Registration $registration, string $otp): void
    {
        if (! $this->smsOtpProviderIsReady()) {
            throw new \RuntimeException('SMS OTP provider is not configured.');
        }

        $phone = $this->normalizePhone($registration->phone ?? '');
        if (! $this->isUkMobile($phone)) {
            throw new \RuntimeException('Sign-up codes are only texted to UK mobile numbers.');
        }

        // At most 5 texts to one number an hour, across every sign-up and IP.
        $numberKey = 'register-sms:'.sha1($phone);
        if (RateLimiter::tooManyAttempts($numberKey, 5)) {
            throw new \RuntimeException('Too many codes have been texted to this number. Try again later.');
        }
        RateLimiter::hit($numberKey, 60 * 60);

        SmsUtility::phone_number_verification($phone, $otp);
    }

    private function isUkMobile(string $e164): bool
    {
        return preg_match('/^\+447\d{9}$/', $e164) === 1;
    }

    private function smsOtpProviderIsReady(): bool
    {
        $active = OtpConfiguration::activeProvider();

        if (! $active) {
            return false;
        }

        return match ($active->type) {
            'fast2sms' => filled(config('sms.fast2sms.key')),
            'twillo' => filled(config('sms.twilio.sid'))
                && filled(config('sms.twilio.token'))
                && filled(config('sms.twilio.from')),
            'nexmo' => filled(config('sms.nexmo.key')) && filled(config('sms.nexmo.secret')),
            default => false,
        };
    }

    private function logDebugOtp(string $email, string $otp): void
    {
        if (! DebugRegistrationOtpController::debugOtpEnabled()) {
            return;
        }

        Log::debug('Registration OTP (local debug only)', [
            'email' => $email,
            'otp' => $otp,
            'lookup' => url('/_debug/registration-otp').'?email='.urlencode($email),
        ]);
    }

    // ─── Normalize phone to E.164 ─────────────────────────────────────────────
    private function normalizePhone(string $phone): string
    {
        $cleaned = preg_replace('/[^\d+]/', '', $phone) ?? '';
        if (str_starts_with($cleaned, '+')) {
            return $cleaned;
        }
        if (str_starts_with($cleaned, '00')) {
            return '+'.substr($cleaned, 2);
        }
        if (str_starts_with($cleaned, '44')) {
            return '+'.$cleaned;
        }
        if (str_starts_with($cleaned, '0')) {
            return '+44'.substr($cleaned, 1);
        }
        if (strlen($cleaned) === 10 && str_starts_with($cleaned, '7')) {
            return '+44'.$cleaned;
        }

        return '+44'.$cleaned;
    }
}

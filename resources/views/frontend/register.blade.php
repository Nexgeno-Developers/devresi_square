@extends('frontend.layout.app')

@section('content')
@php
    $otpErrorMessage = $errors->first('otp');
    $restoreOtpStep = $otpErrorMessage !== '';
    $pendingOtp = isset($otpChallenge) ? $otpChallenge : null;
    $otpVia = ($pendingOtp->verify_via ?? 'email') === 'phone' ? 'phone' : 'email';
    $otpExpiresAt = $pendingOtp->otp_expires_at ?? null;
    $otpSecondsLeft = ($restoreOtpStep && $otpExpiresAt)
        ? max(0, $otpExpiresAt->getTimestamp() - now()->getTimestamp())
        : 0;
@endphp
<section class="vh-80 gradient-custom">
    <div class="container py-4 py-md-5 px-0 px-sm-3 h-100">
        <div class="row d-flex justify-content-center align-items-center h-100 mx-0">
            <div class="col-12 col-md-10 col-lg-7 col-xl-5 px-0 px-sm-2">
                <div class="card bg-light" style="border-radius: 1rem;">
                    <div class="card-body p-3 p-sm-4 text-center">

                        @if($selectedPlan ?? null)
                            <div class="alert alert-info text-start mb-4">
                                <h5 class="mb-2">Selected Plan: {{ $selectedPlan->name }}</h5>
                                <div><strong>Billing:</strong> {{ ucfirst($selectedBillingCycle) }}</div>
                                <div>
                                    <strong>Price:</strong>
                                    {{ $selectedBillingCycle === 'annual' ? $selectedPlan->formattedAnnualPrice() . '/year' : $selectedPlan->formattedMonthlyPrice() . '/month' }}
                                </div>
                                <div><strong>Trial:</strong> {{ $selectedPlan->trial_days }} days</div>
                                <div><strong>Included properties:</strong> {{ $selectedPlan->property_limit }}</div>
                                <div><strong>Branches:</strong> {{ $selectedPlan->branch_limit }}</div>
                                <div><strong>Staff:</strong> {{ $selectedPlan->staff_limit }}</div>
                                <div class="mt-2"><a href="{{ route('pricing') }}">Choose a different plan</a></div>
                            </div>
                        @endif

                        {{-- Step indicator --}}
                        <div class="d-flex justify-content-center align-items-center gap-2 mb-4">
                            <div class="step-dot {{ $restoreOtpStep ? 'done' : 'active' }}" id="dot-1">
                                <span class="step-num">1</span>
                                <span class="step-label">Details</span>
                            </div>
                            <div class="step-line" id="step-line"></div>
                            <div class="step-dot {{ $restoreOtpStep ? 'active' : '' }}" id="dot-2">
                                <span class="step-num">2</span>
                                <span class="step-label">Verify</span>
                            </div>
                        </div>

                        {{-- ══ STEP 1 ══ --}}
                        <div id="step-1"@if($restoreOtpStep) style="display:none;"@endif>
                            <h2 class="fw-bold mb-1">Create your ResiSquare account</h2>
                            <p class="mb-4 text-muted small">Fill in your details to get started</p>

                            <div id="reg-errors" class="alert alert-danger text-start d-none"></div>

                            <form id="reg-form" novalidate>
                                @csrf
                                @if($selectedPlan ?? null)
                                    <input type="hidden" name="plan_id" value="{{ $selectedPlan->id }}">
                                    <input type="hidden" name="billing_cycle" value="{{ $selectedBillingCycle }}">
                                    <input type="hidden" name="account_type" value="{{ $selectedAccountType }}">
                                @endif
                                <div class="row g-3 text-start">

                                    <div class="col-md-6">
                                        <input type="text" class="form-control form-control-lg"
                                               id="first_name" name="first_name"
                                               placeholder="First Name" required />
                                        <div class="invalid-feedback"></div>
                                    </div>

                                    <div class="col-md-6">
                                        <input type="text" class="form-control form-control-lg"
                                               id="last_name" name="last_name"
                                               placeholder="Last Name" required />
                                        <div class="invalid-feedback"></div>
                                    </div>

                                    <div class="col-12">
                                        <input type="email" class="form-control form-control-lg"
                                               id="email" name="email"
                                               placeholder="Email Address" required />
                                        <div class="invalid-feedback"></div>
                                    </div>

                                    <div class="col-12">
                                        <input type="tel" class="form-control form-control-lg"
                                               id="phone" name="phone"
                                               placeholder="Phone number" />
                                        <div class="invalid-feedback"></div>
                                        @if($smsOtpAvailable ?? false)
                                            <div class="form-text">Needed if you verify by phone.</div>
                                        @endif
                                    </div>

                                    <div class="col-12">
                                        <div class="pw-wrap">
                                            <input type="password" class="form-control form-control-lg"
                                                   id="password" name="password"
                                                   placeholder="Password" minlength="8" autocomplete="new-password" required />
                                            @include('auth.partials.password-eye')
                                        </div>
                                        <div class="invalid-feedback"></div>
                                    </div>

                                    <div class="col-12">
                                        <div class="pw-wrap">
                                            <input type="password" class="form-control form-control-lg"
                                                   id="password_confirmation" name="password_confirmation"
                                                   placeholder="Confirm Password" minlength="8" autocomplete="new-password" required />
                                            @include('auth.partials.password-eye')
                                        </div>
                                        <div class="invalid-feedback"></div>
                                    </div>

                                    <div class="col-12">
                                        <input type="hidden" name="type" value="landlord">
                                        <p class="text-start mb-0">This creates a landlord account.</p>
                                    </div>

                                    <div class="col-12">
                                        <label class="form-label fw-semibold mb-2 d-block text-start">
                                            Verify via
                                        </label>
                                        <div class="d-flex gap-4">
                                            <div class="form-check">
                                                <input class="form-check-input" type="radio"
                                                       name="verify_via" id="via-email" value="email" checked>
                                                <label class="form-check-label" for="via-email">
                                                    <i class="fas fa-envelope me-1"></i> Email OTP
                                                </label>
                                            </div>
                                            @if($smsOtpAvailable ?? false)
                                            <div class="form-check">
                                                <input class="form-check-input" type="radio"
                                                       name="verify_via" id="via-phone" value="phone">
                                                <label class="form-check-label" for="via-phone">
                                                    <i class="fas fa-mobile-alt me-1"></i> Phone OTP
                                                </label>
                                            </div>
                                            @endif
                                        </div>
                                        <div class="form-text">We’ll send a verification code to your email address.</div>
                                    </div>

                                </div>

                                @if(($selectedPlan ?? null))
                                    <p class="small text-muted text-start mt-3 mb-0">
                                        {{ (int) $selectedPlan->trial_days > 0 ? 'Free for '.(int) $selectedPlan->trial_days.' days, then your card is charged automatically.' : 'Your card is charged automatically.' }}
                                        <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-bs-toggle="modal" data-bs-target="#trial-terms-modal">Read the trial and payment terms</button>
                                    </p>
                                @endif
                                <p class="small text-muted text-start mt-2 mb-0">By signing up you agree to our <a href="{{ route('terms') }}" target="_blank" rel="noopener">terms of service</a> and <a href="{{ route('privacy') }}" target="_blank" rel="noopener">privacy policy</a>.</p>

                                <button type="submit" id="reg-submit-btn"
                                        class="btn btn_secondary btn-lg w-100 mt-3 justify-content-center">
                                    Send Verification Code
                                </button>
                            </form>
                        </div>

                        {{-- ══ STEP 2 ══ --}}
                        <div id="step-2" data-otp-restored="{{ $restoreOtpStep ? '1' : '0' }}" data-otp-seconds="{{ $restoreOtpStep ? $otpSecondsLeft : 0 }}" style="display:{{ $restoreOtpStep ? 'block' : 'none' }};">
                            <h2 class="fw-bold mb-1 text-uppercase">Enter OTP</h2>
                            <p class="mb-1 text-muted small" id="otp-sent-msg">@if($restoreOtpStep){{ $otpVia === 'phone' ? "We've sent a 6-digit code to your phone number." : "We've sent a 6-digit code to your email address." }}@endif</p>

                            @if(($selectedPlan ?? null) && (int) $selectedPlan->trial_days > 0)
                                <p class="alert alert-info small text-start mb-3" data-trial-next-step>
                                    Next you add your card on Stripe. £0.00 today; {{ $selectedBillingCycle === 'annual' ? $selectedPlan->formattedAnnualPrice().' a year' : $selectedPlan->formattedMonthlyPrice().' a month' }} is charged automatically after your {{ (int) $selectedPlan->trial_days }}-day free trial.
                                </p>
                            @endif

                            {{-- 2-minute countdown --}}
                            <p class="mb-3" id="timer-wrap">
                                Code expires in <span id="countdown" class="fw-bold text-danger">@if($restoreOtpStep){{ intdiv($otpSecondsLeft, 60) }}:{{ str_pad((string) ($otpSecondsLeft % 60), 2, '0', STR_PAD_LEFT) }}@else 2:00 @endif</span>
                            </p>

                            <div id="otp-error" class="alert alert-danger text-start {{ $restoreOtpStep ? '' : 'd-none' }}">{{ $otpErrorMessage }}</div>
                            <div id="otp-success" class="alert alert-success d-none text-start"></div>

                            <form id="otp-form" action="{{ route('register.verify.otp.post') }}" method="POST">
                                @csrf
                                <div class="mb-3">
                                    <input type="text"
                                           class="form-control form-control-lg text-center fw-bold"
                                           id="otp-input" name="otp"
                                           placeholder="••••••"
                                           maxlength="6"
                                           autocomplete="one-time-code"
                                           inputmode="numeric"
                                           pattern="[0-9]{6}"
                                           aria-label="6-digit code"
                                           style="font-size:clamp(1.5rem, 6vw, 2rem); letter-spacing:0.4em; text-indent:0.4em;"
                                           required />
                                </div>

                                <button type="submit" class="btn btn_secondary btn-lg w-100 justify-content-center">
                                    Verify &amp; Continue
                                </button>
                            </form>

                            <div class="mt-3 d-flex justify-content-center gap-3 flex-wrap">
                                <button type="button" id="resend-btn"
                                        class="btn btn-link btn-sm p-0 text-muted" @if(! $restoreOtpStep || $otpSecondsLeft > 0) disabled @endif>
                                    Didn't receive it? Resend OTP
                                </button>
                                <span class="text-muted">|</span>
                                <button type="button" class="btn btn-link btn-sm p-0 text-muted"
                                        id="change-details-btn">
                                    &larr; Change details
                                </button>
                            </div>
                        </div>

                        <div class="mt-3" id="login-link" @if($restoreOtpStep) style="display:none;" @endif>
                            <p class="mb-0 small">Already have an account?
                                <a href="{{ route('login') }}" class="fw-bold">Sign in</a>
                            </p>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

@if($selectedPlan ?? null)
    @include('frontend.partials.trial-terms-modal', ['plan' => $selectedPlan, 'billingCycle' => $selectedBillingCycle])
@endif

<style>
.step-dot { display:flex; flex-direction:column; align-items:center; gap:4px; }
.step-num {
    width:32px; height:32px; border-radius:50%;
    background:#dee2e6; color:#6c757d;
    display:flex; align-items:center; justify-content:center;
    font-weight:700; font-size:14px; transition:all .3s;
}
.step-dot.active .step-num { background:#0b60bd; color:#fff; }
.step-dot.done   .step-num { background:#198754; color:#fff; }
.step-label { font-size:11px; color:#6c757d; }
.step-line  { flex:1; height:2px; background:#dee2e6; min-width:40px; }
</style>

@section('page.scripts')
<script>
(function () {
    'use strict';

    // ── State ──────────────────────────────────────────────────────────────
    let countdownInterval = null;
    let verifyVia         = 'email';
    let csrfToken         = document.querySelector('meta[name="csrf-token"]')?.content
                         || document.querySelector('#reg-form [name="_token"]')?.value
                         || '';

    // ── DOM refs ───────────────────────────────────────────────────────────
    const step1       = document.getElementById('step-1');
    const step2       = document.getElementById('step-2');
    const loginLink   = document.getElementById('login-link');
    const dot1        = document.getElementById('dot-1');
    const dot2        = document.getElementById('dot-2');
    const regForm     = document.getElementById('reg-form');
    const submitBtn   = document.getElementById('reg-submit-btn');
    const regErrors   = document.getElementById('reg-errors');
    const otpSentMsg  = document.getElementById('otp-sent-msg');
    const otpError    = document.getElementById('otp-error');
    const otpSuccess  = document.getElementById('otp-success');
    const otpInput    = document.getElementById('otp-input');
    const resendBtn   = document.getElementById('resend-btn');
    const changeBtn   = document.getElementById('change-details-btn');
    const countdown   = document.getElementById('countdown');

    // ── Helpers ────────────────────────────────────────────────────────────
    function showFieldError(name, msg) {
        const el = regForm.querySelector('[name="' + name + '"]');
        if (!el || el.type === 'hidden' || el.type === 'radio') return false;
        const scope = el.closest('.col-12, .col-md-6') || el.parentElement;
        const fb = scope ? scope.querySelector('.invalid-feedback') : null;
        if (!fb || !fb.classList.contains('invalid-feedback')) return false;
        el.classList.add('is-invalid');
        fb.textContent = msg;
        return true;
    }

    function clearFieldErrors() {
        regForm.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
        regForm.querySelectorAll('.invalid-feedback').forEach(el => el.textContent = '');
        regErrors.classList.add('d-none');
        regErrors.innerHTML = '';
    }

    function showOtpError(msg) {
        otpError.textContent = msg;
        otpError.classList.remove('d-none');
        otpSuccess.classList.add('d-none');
    }

    function showOtpSuccess(msg) {
        otpSuccess.textContent = msg;
        otpSuccess.classList.remove('d-none');
        otpError.classList.add('d-none');
    }

    // ── Countdown timer ────────────────────────────────────────────────────
    function startCountdown(seconds) {
        clearInterval(countdownInterval);
        resendBtn.disabled = true;

        let remaining = seconds;
        function tick() {
            const m = Math.floor(remaining / 60);
            const s = remaining % 60;
            countdown.textContent = m + ':' + String(s).padStart(2, '0');
            if (remaining <= 0) {
                clearInterval(countdownInterval);
                countdown.textContent = '0:00';
                resendBtn.disabled = false;
                resendBtn.textContent = 'Resend OTP';
            }
            remaining--;
        }
        tick();
        countdownInterval = setInterval(tick, 1000);
    }

    // ── Show step 2 ────────────────────────────────────────────────────────
    function showStep2(via) {
        verifyVia = via;
        step1.style.display     = 'none';
        step2.style.display     = 'block';
        loginLink.style.display = 'none';

        dot1.classList.remove('active');
        dot1.classList.add('done');
        dot2.classList.add('active');

        otpSentMsg.textContent = via === 'email'
            ? 'We\'ve sent a 6-digit code to your email address.'
            : 'We\'ve sent a 6-digit code to your phone number.';

        otpError.classList.add('d-none');
        otpSuccess.classList.add('d-none');
        otpInput.value = '';

        startCountdown(120); // 2 minutes
        setTimeout(() => otpInput.focus(), 100);
    }

    // ── Go back to step 1 ──────────────────────────────────────────────────
    function goBackToStep1() {
        clearInterval(countdownInterval);
        step2.style.display     = 'none';
        step1.style.display     = 'block';
        loginLink.style.display = 'block';

        dot1.classList.add('active');
        dot1.classList.remove('done');
        dot2.classList.remove('active');

        // Reset submit button fully
        submitBtn.disabled    = false;
        submitBtn.textContent = 'Send Verification Code';
        clearFieldErrors();
    }

    // ── Trial and payment terms ────────────────────────────────────────────
    // The code is only sent once the automatic-payment terms are accepted.
    const termsEl     = document.getElementById('trial-terms-modal');
    const termsCheck  = document.getElementById('trial-terms-accept');
    const termsAgree  = document.getElementById('trial-terms-agree');
    let termsAccepted = !termsEl;

    if (termsEl) {
        termsCheck.addEventListener('change', function () {
            termsAgree.disabled = !termsCheck.checked;
        });
        termsAgree.addEventListener('click', function () {
            termsAccepted = true;
            bootstrap.Modal.getOrCreateInstance(termsEl).hide();
            regForm.requestSubmit();
        });
    }

    // ── Register form submit ───────────────────────────────────────────────
    regForm.addEventListener('submit', function (e) {
        e.preventDefault();
        clearFieldErrors();

        if (!termsAccepted) {
            bootstrap.Modal.getOrCreateInstance(termsEl).show();
            return;
        }

        const formData = new FormData(regForm);
        const via      = formData.get('verify_via');

        submitBtn.disabled    = true;
        submitBtn.textContent = 'Sending…';

        fetch('{{ route("register.post") }}', {
            method:  'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept':           'application/json',
                'X-CSRF-TOKEN':     csrfToken,
            },
            body: formData,
        })
        .then(r => r.json().then(data => ({ status: r.status, data })))
        .then(({ status, data }) => {
            if (data.success) {
                showStep2(via);
            } else {
                submitBtn.disabled    = false;
                submitBtn.textContent = 'Send Verification Code';

                if (data.errors) {
                    let hasField = false;
                    Object.entries(data.errors).forEach(([field, msgs]) => {
                        if (showFieldError(field, msgs[0])) {
                            hasField = true;
                        }
                    });
                    if (!hasField) {
                        regErrors.innerHTML = '<ul class="mb-0">' +
                            Object.values(data.errors).flat()
                                .map(m => '<li>' + m + '</li>').join('') +
                            '</ul>';
                        regErrors.classList.remove('d-none');
                    }
                } else {
                    regErrors.textContent = data.message || 'Something went wrong.';
                    regErrors.classList.remove('d-none');
                }
            }
        })
        .catch(() => {
            submitBtn.disabled    = false;
            submitBtn.textContent = 'Send Verification Code';
            regErrors.textContent = 'Network error. Please try again.';
            regErrors.classList.remove('d-none');
        });
    });

    // ── Resend OTP (AJAX) ──────────────────────────────────────────────────
    resendBtn.addEventListener('click', function () {
        resendBtn.disabled    = true;
        resendBtn.textContent = 'Sending…';
        otpError.classList.add('d-none');
        otpSuccess.classList.add('d-none');

        fetch('{{ route("register.resend.otp") }}', {
            method:  'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept':           'application/json',
                'X-CSRF-TOKEN':     csrfToken,
            },
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                showOtpSuccess(data.message || 'OTP resent successfully.');
                startCountdown(120);
                otpInput.value = '';
                otpInput.focus();
            } else {
                showOtpError(data.message || 'Failed to resend OTP.');
                resendBtn.disabled    = false;
                resendBtn.textContent = 'Resend OTP';
            }
        })
        .catch(() => {
            showOtpError('Network error. Please try again.');
            resendBtn.disabled    = false;
            resendBtn.textContent = 'Resend OTP';
        });
    });

    // ── Change details button ──────────────────────────────────────────────
    changeBtn.addEventListener('click', goBackToStep1);

    if (step2 && step2.dataset.otpRestored === '1') {
        const secondsLeft = Number(step2.dataset.otpSeconds || 0);
        if (secondsLeft > 0) {
            startCountdown(secondsLeft);
        } else if (resendBtn) {
            resendBtn.disabled = false;
            resendBtn.textContent = 'Resend OTP';
        }
        setTimeout(() => otpInput?.focus(), 100);
    }

    // ── Phone field hint based on verify_via ──────────────────────────────
    document.querySelectorAll('[name="verify_via"]').forEach(radio => {
        radio.addEventListener('change', function () {
            const phoneInput = document.getElementById('phone');
            if (this.value === 'phone') {
                phoneInput.placeholder = 'Phone Number (required)';
                phoneInput.setAttribute('required', '');
            } else {
                phoneInput.placeholder = 'Phone Number (optional)';
                phoneInput.removeAttribute('required');
            }
        });
    });

})();
</script>
@endsection
@endsection

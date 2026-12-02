{{--
    Early-access registration form (saved as a form_submissions row of type early_access).
    $variant: 'dialog' (the "Get early access" pop-up, with phone) or 'page' (the pricing page).
    Needs asset/js/early-access.js; without JavaScript it posts normally and the page shows the thank-you.
--}}
@php
    $variant = $variant ?? 'page';
    $thanks = session('early_access_success');
    $old = fn (string $field) => $variant === 'page' ? old($field) : null;
@endphp
<form class="ea-form ea-form--{{ $variant }}" method="POST" action="{{ route('form.submit', 'early_access') }}" data-early-access novalidate>
    @csrf
    <div class="fields ea-fields">
        <label class="fl">
            <input name="full_name" autocomplete="name" required maxlength="120" placeholder=" " value="{{ $old('full_name') }}">
            <span>Full name <b aria-hidden="true">*</b></span>
        </label>
        <label class="fl">
            <input type="email" name="email" autocomplete="email" required maxlength="191" placeholder=" " value="{{ $old('email') }}">
            <span>Email address <b aria-hidden="true">*</b></span>
        </label>
        @if($variant === 'dialog')
            <label class="fl span-2">
                <input type="tel" name="phone" autocomplete="tel" maxlength="20" placeholder=" ">
                <span>Phone number (optional)</span>
            </label>
        @endif
        <label class="fl">
            <select name="user_role" required>
                <option value="" @selected(! $old('user_role')) disabled hidden></option>
                @foreach(\App\Models\FormSubmission::ROLES as $value => $label)
                    <option value="{{ $value }}" @selected($old('user_role') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <span>I am a... <b aria-hidden="true">*</b></span>
        </label>
        <label class="fl">
            <select name="property_count">
                <option value="" @selected(! $old('property_count')) disabled hidden></option>
                @foreach(\App\Models\FormSubmission::PROPERTY_COUNTS as $count)
                    <option value="{{ $count }}" @selected($old('property_count') === $count)>{{ $count }}</option>
                @endforeach
            </select>
            <span>Approximate number of properties</span>
        </label>
        <label class="fl fl-area span-2">
            <textarea name="message" rows="3" maxlength="2000" placeholder=" ">{{ $old('message') }}</textarea>
            <span>Anything else you'd like to tell us? (optional)</span>
        </label>
    </div>

    <p class="form-error" role="alert" data-ea-error @if($variant !== 'page' || ! $errors->any()) hidden @endif>
        @if($variant === 'page' && $errors->any()){{ implode(' ', $errors->all()) }}@endif
    </p>
    <p class="form-success ea-success" role="status" data-ea-success @if($variant !== 'page' || ! $thanks) hidden @endif>{{ $variant === 'page' ? $thanks : '' }}</p>

    <button class="btn btn-solid btn-block demo-submit" type="submit">Register your interest</button>
    <p class="ea-note">
        <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="currentColor" opacity=".9"/><path d="M12 11v6M12 7.5v.01" stroke="#fff" stroke-width="2.2" stroke-linecap="round"/></svg>
        <span>We'll only use your details to keep you updated about ResiSquare early access and launch.</span>
    </p>
</form>

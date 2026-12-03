{{-- Bottom of each legal page: the other policies, the way back, and the cookie banner. --}}
<p class="legal-links">
    <a href="{{ route('privacy') }}">Privacy Policy</a> ·
    <a href="{{ route('terms') }}">Terms of Service</a> ·
    <a href="{{ route('cookie.policy') }}">Cookie Policy</a> ·
    <button type="button" class="legal-inline-button" data-cookie-settings>Cookie Settings</button> ·
    <a href="{{ route('home') }}">Back to {{ config('legal.brand') }}</a>
</p>
<p class="auth-muted">&copy; {{ date('Y') }} {{ config('legal.company_name') }}. Company number {{ config('legal.company_number') }}. Registered office: {{ config('legal.registered_office') }}.</p>

@push('scripts')
    @include('frontend.partials.cookie-consent')
@endpush

{{-- Legal links and company line for the public footers. Styles in asset/css/cookie-consent.css. --}}
<div class="legal-foot">
    <nav class="legal-foot-links" aria-label="Legal">
        <a href="{{ route('privacy') }}">Privacy Policy</a>
        <a href="{{ route('terms') }}">Terms of Service</a>
        <a href="{{ route('cookie.policy') }}">Cookie Policy</a>
        <button type="button" class="cc-link-button" data-cookie-settings>Cookie Settings</button>
    </nav>
    <p class="legal-foot-company">
        <span>&copy; {{ date('Y') }} {{ config('legal.company_name') }}. All rights reserved.</span>
        <span>Company number {{ config('legal.company_number') }}.</span>
        <span>Registered office: {{ config('legal.registered_office') }}.</span>
    </p>
</div>

{{-- Company line and legal links for the public footers. --}}
<div class="legal-foot">
    <p>&copy; {{ date('Y') }} {{ config('legal.company_name') }}. All rights reserved.</p>
    <p>Company number {{ config('legal.company_number') }}. Registered office: {{ config('legal.registered_office') }}.</p>
    <p class="legal-foot-links">
        <a href="{{ route('privacy') }}">Privacy Policy</a> ·
        <a href="{{ route('terms') }}">Terms of Service</a> ·
        <a href="{{ route('cookie.policy') }}">Cookie Policy</a> ·
        <button type="button" class="cc-link-button" data-cookie-settings>Cookie Settings</button>
    </p>
</div>

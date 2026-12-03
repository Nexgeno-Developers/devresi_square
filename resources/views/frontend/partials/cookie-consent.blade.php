{{--
    Cookie banner and Cookie Settings panel for the public website. Needs asset/js/cookie-consent.js.
    Optional scripts are added as <script type="text/plain" data-cookie-category="analytics|marketing|functional" data-src="…">
    and only run once the visitor allows that category.
--}}
<link href="{{ asset('asset/css/cookie-consent.css') }}?v={{ filemtime(public_path('asset/css/cookie-consent.css')) }}" rel="stylesheet">

<section class="cc-banner" data-cc-banner role="region" aria-labelledby="cc-banner-title" hidden>
    <div class="cc-banner-inner">
        <div class="cc-banner-text">
            <h2 id="cc-banner-title">Your privacy matters</h2>
            <p>We use necessary cookies to keep {{ config('legal.brand') }} secure and working properly.</p>
            <p>With your permission, we would also like to use analytics and marketing cookies to understand how our website is used and improve our services.</p>
            <p>You can accept all cookies, reject non-essential cookies, or manage your preferences.</p>
            <p class="cc-links"><a href="{{ route('privacy') }}">Privacy Policy</a> · <a href="{{ route('cookie.policy') }}">Cookie Policy</a></p>
        </div>
        <div class="cc-actions">
            <button type="button" class="cc-btn" data-cc-accept>Accept all</button>
            <button type="button" class="cc-btn" data-cc-reject>Reject non-essential</button>
            <button type="button" class="cc-btn cc-btn-quiet" data-cc-manage>Manage preferences</button>
        </div>
    </div>
</section>

<dialog class="cc-panel" data-cc-panel aria-labelledby="cc-panel-title">
    <div class="cc-panel-body">
        <h2 id="cc-panel-title">Cookie Settings</h2>
        <p>You are in control of your cookie preferences.</p>
        <p>Some cookies are essential for {{ config('legal.brand') }} to work and cannot be switched off. Other cookies are optional and will only be used according to your choices.</p>
        <p>You can change these settings at any time.</p>

        <div class="cc-category">
            <div class="cc-category-head">
                <h3>Strictly Necessary Cookies</h3>
                <label class="cc-switch"><input type="checkbox" checked disabled aria-describedby="cc-necessary"><span>Always active</span></label>
            </div>
            <p id="cc-necessary">These cookies are required for {{ config('legal.brand') }} to operate securely and correctly. They may be used for authentication, account sessions, security, fraud prevention, form protection and remembering your cookie choices.</p>
        </div>

        <div class="cc-category">
            <div class="cc-category-head">
                <h3>Analytics Cookies</h3>
                <label class="cc-switch"><input type="checkbox" name="analytics" data-cc-toggle="analytics" aria-describedby="cc-analytics"><span>Optional</span></label>
            </div>
            <p id="cc-analytics">Analytics cookies help us understand how visitors use {{ config('legal.brand') }}, including which pages are visited and how visitors move through the website. This helps us measure performance and improve the platform.</p>
        </div>

        <div class="cc-category">
            <div class="cc-category-head">
                <h3>Marketing Cookies</h3>
                <label class="cc-switch"><input type="checkbox" name="marketing" data-cc-toggle="marketing" aria-describedby="cc-marketing"><span>Optional</span></label>
            </div>
            <p id="cc-marketing">Marketing cookies may be used to measure advertising performance and help us understand whether visitors reached {{ config('legal.brand') }} through campaigns on services such as Google, Meta or LinkedIn. They may also help us provide more relevant advertising.</p>
        </div>

        <div class="cc-category">
            <div class="cc-category-head">
                <h3>Functional Cookies</h3>
                <label class="cc-switch"><input type="checkbox" name="functional" data-cc-toggle="functional" aria-describedby="cc-functional"><span>Optional</span></label>
            </div>
            <p id="cc-functional">Functional cookies may remember optional preferences and provide enhanced website functionality, such as booking a demo time without leaving the page.</p>
        </div>

        <p class="cc-saved" role="status" data-cc-saved hidden>Your cookie preferences have been saved. You can change them at any time through Cookie Settings in the website footer.</p>

        <div class="cc-actions">
            <button type="button" class="cc-btn" data-cc-save>Save preferences</button>
            <button type="button" class="cc-btn" data-cc-accept>Accept all</button>
            <button type="button" class="cc-btn" data-cc-reject>Reject non-essential</button>
        </div>
        <button type="button" class="cc-close" data-cc-close aria-label="Close cookie settings">&times;</button>
    </div>
</dialog>

<script>
    window.rsCookieConfig = { version: @json((string) config('legal.cookie_consent_version')), secure: @json(request()->isSecure()) };
</script>
<script src="{{ asset('asset/js/cookie-consent.js') }}?v={{ filemtime(public_path('asset/js/cookie-consent.js')) }}"></script>

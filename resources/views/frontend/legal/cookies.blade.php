@extends('layouts.auth')

@php
    $brand = config('legal.brand');
    $company = config('legal.company_name');
    $list = fn (array $items) => '<ul class="legal-list">'.collect($items)->map(fn ($item) => '<li>'.e($item).'</li>')->implode('').'</ul>';
@endphp

@section('title', 'Cookie Policy · '.$brand)
@section('shell_class', 'auth-onboard auth-doc')

@include('frontend.legal.styles')

@section('content')
    <p class="auth-mark">{{ $brand }}</p>
    <h2>{{ $brand }} Cookie Policy</h2>
    <p class="auth-muted">Last updated: {{ config('legal.last_updated') }}</p>

    <p>This Cookie Policy explains how {{ $company }} uses cookies and similar technologies on the {{ $brand }} website and platform.</p>
    <p>It should be read together with our <a href="{{ route('privacy') }}">Privacy Policy</a>.</p>

    <h3 class="auth-h3">1. Who we are</h3>
    <p>{{ $brand }} is operated by:</p>
    @include('frontend.legal.company')

    <h3 class="auth-h3">2. What are cookies?</h3>
    <p>Cookies are small files or pieces of information stored on your device when you visit a website.</p>
    <p>Cookies and similar technologies can help websites:</p>
    {!! $list(['operate correctly;', 'keep users signed in;', 'remember preferences;', 'maintain security;', 'understand how visitors use the website;', 'measure marketing performance.']) !!}
    <p>Similar technologies may include pixels, tags, scripts, local storage and other technologies that store or access information on your device.</p>

    <h3 class="auth-h3">3. How {{ $brand }} uses cookies</h3>
    <p>We may use cookies and similar technologies for several purposes.</p>
    <h4 class="legal-h4">Strictly necessary cookies</h4>
    <p>These cookies are required for the website or platform to function properly.</p>
    <p>They may be used for:</p>
    {!! $list(['security;', 'login sessions;', 'authentication;', 'remembering cookie preferences;', 'protecting forms;', 'maintaining account sessions;', 'preventing fraud.']) !!}
    <p>Because these cookies are necessary to provide the service you request, they may not require your consent.</p>
    <h4 class="legal-h4">Analytics cookies</h4>
    <p>Analytics technologies help us understand how visitors use {{ $brand }}.</p>
    <p>They may collect information such as:</p>
    {!! $list(['pages visited;', 'time spent on pages;', 'how visitors arrived at the website;', 'general device information;', 'interactions with pages and features.']) !!}
    <p>We may use services such as Google Analytics or another analytics provider.</p>
    <p>Where consent is required, analytics cookies will not be activated until you choose to accept them.</p>
    <h4 class="legal-h4">Marketing cookies</h4>
    <p>Marketing cookies and similar technologies may help us understand whether advertising campaigns are effective and may be used to show more relevant advertising.</p>
    <p>These may include technologies provided by services such as:</p>
    {!! $list(['Meta;', 'Google;', 'LinkedIn;', 'other advertising platforms we may use.']) !!}
    <p>Where consent is required, marketing technologies will not be activated unless you choose to allow them.</p>
    <h4 class="legal-h4">Functional cookies</h4>
    <p>Functional technologies may remember choices you make, such as:</p>
    {!! $list(['interface preferences;', 'language;', 'display settings;', 'other optional preferences.']) !!}
    <p>These help provide a more personalised experience.</p>
    <p>Where required by law, these will only be used after you provide consent.</p>

    <h3 class="auth-h3">4. First-party and third-party cookies</h3>
    <h4 class="legal-h4">First-party cookies</h4>
    <p>These are set directly by {{ $brand }}.</p>
    <p>They may be used to operate the website, maintain login sessions, remember preferences or provide security.</p>
    <h4 class="legal-h4">Third-party cookies</h4>
    <p>Some cookies or similar technologies may be provided by third parties whose services are integrated with our website.</p>
    <p>Examples may include:</p>
    {!! $list(['analytics providers;', 'advertising platforms;', 'payment services;', 'embedded scheduling services;', 'customer-support services.']) !!}
    <p>Third parties may process information in accordance with their own privacy policies.</p>

    <h3 class="auth-h3">5. Cookies we use</h3>
    <p>The exact cookies used may change as {{ $brand }} develops. These are the cookies the website sets today:</p>
    <div class="legal-table-wrap">
        <table class="legal-table">
            <thead><tr><th>Cookie</th><th>Provider</th><th>Purpose</th><th>Category</th><th>Duration</th></tr></thead>
            <tbody>
                <tr><td>{{ config('session.cookie') }}</td><td>{{ $brand }} (first party)</td><td>Keeps your session and sign-in working</td><td>Strictly necessary</td><td>{{ config('session.lifetime') }} minutes</td></tr>
                <tr><td>XSRF-TOKEN</td><td>{{ $brand }} (first party)</td><td>Protects forms against cross-site request forgery</td><td>Strictly necessary</td><td>{{ config('session.lifetime') }} minutes</td></tr>
                <tr><td>remember_web_…</td><td>{{ $brand }} (first party)</td><td>Keeps you signed in when you choose to stay signed in</td><td>Strictly necessary</td><td>400 days, or until you sign out</td></tr>
                <tr><td>rs_cookie_consent</td><td>{{ $brand }} (first party)</td><td>Remembers your cookie choices</td><td>Strictly necessary</td><td>12 months</td></tr>
            </tbody>
        </table>
    </div>
    <p>We do not currently use analytics, marketing or functional cookies. If we add them, they will be listed here and will only load after you allow them in Cookie Settings.</p>

    <h3 class="auth-h3">6. Your choices</h3>
    <p>When you first visit {{ $brand }}, you may be presented with a cookie consent banner.</p>
    <p>You should be able to choose between options such as:</p>
    <h4 class="legal-h4">Accept all</h4>
    <p>Allows all permitted cookie categories.</p>
    <h4 class="legal-h4">Reject non-essential</h4>
    <p>Allows only cookies required for the website and service to function.</p>
    <h4 class="legal-h4">Manage preferences</h4>
    <p>Allows you to choose which optional cookie categories you want to allow.</p>
    <p>Strictly necessary cookies cannot normally be disabled through our consent tool because they are required for the service to operate.</p>

    <h3 class="auth-h3">7. Changing your preferences</h3>
    <p>You can change or withdraw your cookie choices at any time by selecting <button type="button" class="legal-inline-button" data-cookie-settings>Cookie Settings</button> in the footer of the {{ $brand }} website.</p>
    <p>Changing your choice will apply to future use of relevant technologies.</p>
    <p>Some previously stored cookies may remain on your device until they expire or are deleted through your browser.</p>

    <h3 class="auth-h3">8. Browser controls</h3>
    <p>Most browsers allow you to:</p>
    {!! $list(['view cookies;', 'delete cookies;', 'block cookies;', 'restrict certain cookies.']) !!}
    <p>Blocking all cookies may affect the functionality of {{ $brand }}, particularly features requiring login or security cookies.</p>

    <h3 class="auth-h3">9. Analytics</h3>
    <p>If {{ $brand }} uses analytics services such as Google Analytics, analytics cookies should only be activated in accordance with applicable consent requirements.</p>
    <p>Information collected may help us understand:</p>
    {!! $list(['website traffic;', 'popular pages;', 'conversion activity;', 'errors;', 'general website performance.']) !!}
    <p>We use this information to improve {{ $brand }}.</p>

    <h3 class="auth-h3">10. Advertising and social media technologies</h3>
    <p>We may use advertising technologies from providers such as Google, Meta or LinkedIn.</p>
    <p>These technologies may help us:</p>
    {!! $list(['measure advertising campaigns;', 'understand whether someone reached '.$brand.' through an advertisement;', 'build audiences for advertising;', 'provide relevant marketing.']) !!}
    <p>Where consent is required, these technologies should remain disabled until consent has been provided.</p>

    <h3 class="auth-h3">11. Embedded third-party services</h3>
    <p>Certain pages may contain services supplied by third parties, such as:</p>
    {!! $list(['booking or scheduling tools;', 'video players;', 'maps;', 'support widgets;', 'payment functionality.']) !!}
    <p>Those providers may use their own cookies or similar technologies.</p>
    <p>Where required, these should only load after the relevant cookie permission has been provided.</p>

    <h3 class="auth-h3">12. Consent records</h3>
    <p>Where consent is required, we may maintain a record of your cookie choices.</p>
    <p>This may include:</p>
    {!! $list(['your consent selection;', 'date and time;', 'consent version;', 'technical information required to maintain the preference.']) !!}

    <h3 class="auth-h3">13. Changes to this Cookie Policy</h3>
    <p>We may update this Cookie Policy if:</p>
    {!! $list(['the technologies we use change;', 'our service changes;', 'our suppliers change;', 'applicable law or regulatory guidance changes.']) !!}
    <p>The latest version will be available on the {{ $brand }} website.</p>

    <h3 class="auth-h3">14. Contact us</h3>
    <p>If you have questions about our use of cookies or similar technologies, contact:</p>
    @include('frontend.legal.company')

    @include('frontend.legal.links')
@endsection

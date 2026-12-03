{{-- Pricing before launch: no plans or prices yet, only early-access registration. --}}
@php
    $siteName = trim((string) get_setting('website_name')) ?: 'ResiSquare';
    $companyEmail = trim((string) get_setting('company_email'));
    $companyPhone = trim((string) get_setting('company_phone'));
    $companyAddress = trim((string) get_setting('company_address'));
    $icons = [
        'home' => '<path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
        'coins' => '<ellipse cx="9" cy="7" rx="6" ry="2.5"/><path d="M3 7v4c0 1.4 2.7 2.5 6 2.5s6-1.1 6-2.5V7"/><path d="M3 11v4c0 1.4 2.7 2.5 6 2.5"/><ellipse cx="15" cy="14" rx="6" ry="2.5"/><path d="M9 14v4c0 1.4 2.7 2.5 6 2.5s6-1.1 6-2.5v-4"/>',
        'wrench' => '<path d="M14.7 6.3a4 4 0 0 0 5 5L21 13l-8 8a2.1 2.1 0 0 1-3-3l8-8-1.3-1.3a4 4 0 0 0-5-5l2.6 2.6-1.4 3-3 1.4-2.6-2.6"/>',
        'file' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/>',
        'shield' => '<path d="M12 3l7.5 3v5.5c0 4.6-3.2 8.3-7.5 9.5-4.3-1.2-7.5-4.9-7.5-9.5V6L12 3z"/><path d="M8.6 12.2l2.4 2.4 4.4-4.6"/>',
        'calendar' => '<rect x="3.5" y="5" width="17" height="15" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
        'people' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.6 3.2-5.5 6.5-5.5s5.9 1.9 6.5 5.5"/><circle cx="17" cy="9" r="2.6"/><path d="M16.5 14.6c2.6.2 4.4 1.9 5 5.4"/>',
    ];
    $svg = fn (string $name, int $size = 26) => '<svg viewBox="0 0 24 24" width="'.$size.'" height="'.$size.'" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$icons[$name].'</svg>';
    $features = [
        ['home', 'Properties & Tenancies', 'Keep your portfolio, tenancies and key details in one place.'],
        ['coins', 'Rent Tracking', "Manage rent charges and payments, with a clear view of what's been paid and what's due."],
        ['wrench', 'Repairs & Maintenance', 'Log issues, assign work and track progress from request to completion.'],
        ['file', 'Compliance & Documents', 'Store important documents and keep compliance records organised and up to date.'],
        ['calendar', 'Calendar & Tenant Access', 'Keep key dates in view and give tenants a simple, secure way to stay informed.'],
        ['people', 'Contractor Access', 'Invite trusted contractors, assign jobs and keep updates, visits and invoices together.'],
    ];
    $previewNav = [['home', 'Dashboard'], ['home', 'Properties'], ['calendar', 'Tenancies'], ['coins', 'Rent'], ['wrench', 'Repairs'], ['shield', 'Compliance'], ['calendar', 'Calendar'], ['file', 'Documents'], ['people', 'People']];
    $metrics = [['home', '24', 'Properties'], ['people', '22', 'Tenancies'], ['wrench', '6', 'Open Repairs'], ['calendar', '3', 'This Week']];
    $activity = [
        ['wrench', 'Repair updated – Flat 4, River Point', 'Today'],
        ['coins', 'Rent payment received – Apt 1203, Marina View', 'Today'],
        ['people', 'Tenancy ending – Hudson Apartments', 'Tomorrow'],
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pricing | ResiSquare</title>
    <meta name="description" content="ResiSquare pricing is launching soon. Register for early access and be the first to see our introductory plans. Simple subscription pricing, never a percentage of your rent.">
    <link rel="canonical" href="{{ route('pricing') }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="{{ asset('asset/css/landing.css') }}?v={{ filemtime(public_path('asset/css/landing.css')) }}" rel="stylesheet">
</head>
<body class="landing ea-page">
    <a class="skip" href="#content">Skip to content</a>

    <header class="nav">
        <div class="wrap nav-inner">
            <a class="brand" href="{{ route('home') }}">
                <img src="{{ site_header_logo_url() }}" alt="{{ $siteName }}">
            </a>
            <nav class="nav-links" aria-label="Primary">
                <a href="{{ route('home') }}">Home</a>
                <a href="{{ route('pricing') }}" aria-current="page">Pricing</a>
            </nav>
            <div class="nav-actions">
                <button type="button" class="btn btn-solid" data-demo-open>Book a demo</button>
            </div>
        </div>
    </header>

    <main id="content">
        <section class="ea-hero" aria-labelledby="pricing-title">
            <div class="wrap ea-hero-grid">
                <div class="ea-hero-copy">
                    <p class="ea-pill">Pricing</p>
                    <h1 id="pricing-title">Pricing launching soon</h1>
                    <p class="lede">Register for early access and be the first to see our introductory plans.</p>
                    <div class="hero-actions">
                        <a class="btn btn-solid ea-btn" href="#early-access">Register for early access</a>
                        <button type="button" class="btn btn-line ea-btn" data-demo-open>Book a demo</button>
                    </div>
                </div>

                <div class="ea-preview" aria-hidden="true">
                    <div class="ea-device">
                        <div class="ea-device-bar">
                            <img src="{{ site_header_logo_url() }}" alt="">
                            <span class="ea-device-icons">
                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 16V11a6 6 0 0 1 12 0v5l1.5 2h-15z"/><path d="M10 20.5h4"/></svg>
                                <i></i>
                            </span>
                        </div>
                        <div class="ea-device-body">
                            <aside class="ea-device-side">
                                @foreach($previewNav as [$icon, $label])
                                    <span class="{{ $loop->first ? 'is-active' : '' }}">{!! $svg($icon, 13) !!}{{ $label }}</span>
                                @endforeach
                            </aside>
                            <div class="ea-device-main">
                                <p class="ea-device-heading">Portfolio Overview</p>
                                <div class="ea-metrics">
                                    @foreach($metrics as [$icon, $value, $label])
                                        <div class="{{ $loop->index === 1 ? 'is-green' : '' }}">{!! $svg($icon, 16) !!}<strong>{{ $value }}</strong><span>{{ $label }}</span></div>
                                    @endforeach
                                </div>
                                <div class="ea-activity">
                                    <p>Recent Activity</p>
                                    @foreach($activity as [$icon, $text, $when])
                                        <div>{!! $svg($icon, 13) !!}<span>{{ $text }}</span><em>{{ $when }}</em></div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="ea-features" aria-labelledby="features-title">
            <div class="wrap">
                <h2 id="features-title" class="ea-section-title">What you'll get with ResiSquare</h2>
                <ul class="ea-feature-grid">
                    @foreach($features as [$icon, $title, $body])
                        <li class="ea-feature">
                            <span class="ea-feature-icon">{!! $svg($icon) !!}</span>
                            <h3>{{ $title }}</h3>
                            <p>{{ $body }}</p>
                        </li>
                    @endforeach
                </ul>

                <div class="demo-banner ea-banner">
                    <svg viewBox="0 0 24 24" width="46" height="46" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 3l7.5 3v5.5c0 4.6-3.2 8.3-7.5 9.5-4.3-1.2-7.5-4.9-7.5-9.5V6L12 3z"/>
                        <path d="M8.6 12.2l2.4 2.4 4.4-4.6"/>
                    </svg>
                    <span class="demo-banner-rule" aria-hidden="true"></span>
                    <p>Simple subscription pricing. Never a percentage of your rent.</p>
                </div>
            </div>
        </section>

        <section class="ea-register" id="early-access" aria-labelledby="register-title">
            <div class="wrap">
                <h2 id="register-title" class="ea-section-title">Be first to hear when plans go live</h2>
                <div class="demo-card ea-card">
                    @include('frontend.partials.early-access-form', ['variant' => 'page'])
                </div>
            </div>
        </section>
    </main>

    <footer class="foot">
        <div class="wrap foot-inner">
            <div>
                @include('frontend.partials.legal-footer')
                @if($companyEmail || $companyPhone || $companyAddress)
                    <p class="foot-contact" data-site-footer-contact>
                        @if($companyEmail)<a href="mailto:{{ $companyEmail }}">{{ $companyEmail }}</a>@endif
                        @if($companyPhone)<span>{{ $companyEmail ? ' · ' : '' }}<a href="tel:{{ preg_replace('/[^0-9+]/', '', $companyPhone) }}">{{ $companyPhone }}</a></span>@endif
                        @if($companyAddress)<span>{{ ($companyEmail || $companyPhone) ? ' · ' : '' }}{{ $companyAddress }}</span>@endif
                    </p>
                @endif
            </div>
            <nav aria-label="Footer">
                <a href="{{ route('home') }}">Home</a>
                <a href="{{ route('pricing') }}">Pricing</a>
            </nav>
        </div>
    </footer>

    @include('frontend.partials.demo-dialog')
    @include('frontend.partials.cookie-consent')

    <script src="{{ asset('asset/js/book-demo.js') }}?v={{ filemtime(public_path('asset/js/book-demo.js')) }}" defer></script>
    <script src="{{ asset('asset/js/early-access.js') }}?v={{ filemtime(public_path('asset/js/early-access.js')) }}" defer></script>
</body>
</html>

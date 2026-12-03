@php
    $navItems = ['Properties', 'Tenancies', 'Rent', 'Repairs', 'Documents', 'Calendar'];
    $portfolioRows = [
        ['name' => 'Flat 12, 88 Fulham Road', 'location' => 'London', 'status' => 'Occupied', 'rent' => '£2,450 pcm'],
        ['name' => 'Apartment 1807, Meridian Tower', 'location' => 'Canary Wharf, London', 'status' => 'Occupied', 'rent' => '£3,200 pcm'],
        ['name' => 'Apartment 1204, Marina Heights', 'location' => 'Dubai Marina', 'status' => 'Occupied', 'rent' => 'AED 12,500 pcm'],
        ['name' => 'Apartment 8B, 245 West 72nd Street', 'location' => 'New York', 'status' => 'Occupied', 'rent' => '$4,250 pcm'],
        ['name' => 'Apartment 4, 28 Rue de Charonne', 'location' => 'Paris', 'status' => 'Occupied', 'rent' => '€2,150 pcm'],
    ];
    $chapters = [
        [
            'id' => 'portfolio',
            'index' => '01',
            'title' => 'Portfolio',
            'active' => 'Properties',
            'body' => 'Every property has one connected record. Occupancy, tenancy, rent, repairs and documents stay together.',
        ],
        [
            'id' => 'tenancy',
            'index' => '02',
            'title' => 'Tenancies',
            'active' => 'Tenancies',
            'body' => 'The agreement, the term, and the renewal stay attached to the property they belong to.',
        ],
        [
            'id' => 'rent',
            'index' => '03',
            'title' => 'Rent',
            'active' => 'Rent',
            'body' => 'Rent charges and payments stay connected to the tenancy. ResiSquare charges for the software, never a share of the rent.',
        ],
        [
            'id' => 'repair',
            'index' => '04',
            'title' => 'Repairs',
            'active' => 'Repairs',
            'body' => 'A tenant raises an issue. You appoint a contractor, confirm the visit, then track the work and close the repair from the same property record.',
        ],
        [
            'id' => 'access',
            'index' => '05',
            'title' => 'Access',
            'active' => 'Documents',
            'body' => 'Landlords, tenants, contractors, and staff each see the scope of their role. Access is assigned, not assumed.',
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @php
        $siteName = trim((string) get_setting('website_name')) ?: 'ResiSquare';
        $siteTitle = trim((string) get_setting('meta_title')) ?: $siteName.' — property operations';
        $siteDescription = trim((string) get_setting('meta_description')) ?: 'Manage properties, tenancies, rent, repairs, compliance and documents from one connected workspace. Built for landlords and independent agents.';
        $companyEmail = trim((string) get_setting('company_email'));
        $companyPhone = trim((string) get_setting('company_phone'));
        $companyAddress = trim((string) get_setting('company_address'));
        // PRELAUNCH_MODE: early-access buttons and the Coming soon ribbon. Off: sign-in and free-trial links.
        $prelaunch = (bool) config('prelaunch.enabled');
    @endphp
    <title>{{ $siteTitle }}</title>
    <meta name="description" content="{{ $siteDescription }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="{{ asset('asset/css/landing.css') }}?v={{ filemtime(public_path('asset/css/landing.css')) }}" rel="stylesheet">
</head>
<body class="landing">
    <a class="skip" href="#content">Skip to content</a>

@if($prelaunch)
    <div class="coming-soon-ribbon" role="status">
        <span class="coming-soon-ribbon__tag">Coming soon</span>
        <span>{{ $siteName }} is launching shortly. Register for early access or book a demo to see it first.</span>
    </div>
@endif

    <header class="nav">
        <div class="wrap nav-inner">
            <a class="brand" href="{{ route('home') }}">
                <img src="{{ site_header_logo_url() }}" alt="{{ $siteName }}">
            </a>
            <nav class="nav-links" aria-label="Primary">
@unless($prelaunch)
                <a href="#product">Product</a>
@endunless
                <a href="{{ route('pricing') }}">Pricing</a>
@unless($prelaunch)
                <a href="{{ route('login') }}">Sign in</a>
@endunless
            </nav>
            <div class="nav-actions">
                <button type="button" class="btn btn-ghost" data-demo-open>Book a demo</button>
@if($prelaunch)
                <button type="button" class="btn btn-solid" data-early-access-open>Get early access</button>
@else
                <a class="btn btn-solid" href="{{ route('register') }}">Start free trial</a>
@endif
            </div>
        </div>
    </header>

    <main id="content">
        <section class="hero" aria-labelledby="hero-title">
            <div class="hero-atmosphere" aria-hidden="true"></div>
            <div class="wrap hero-copy">
                <p class="eyebrow">Property operations</p>
                <h1 id="hero-title">One Workspace for Your Entire Portfolio.</h1>
                <p class="lede">Manage properties, tenancies, rent, repairs, compliance and documents from one connected workspace.</p>
                <div class="hero-actions">
@if($prelaunch)
                    <button type="button" class="btn btn-solid" data-early-access-open>Get early access</button>
@else
                    <a class="btn btn-solid" href="{{ route('register') }}">Start free trial</a>
@endif
                    <button type="button" class="btn btn-line" data-demo-open>Book a demo</button>
                </div>
@unless($prelaunch)
                <p class="fine">Start with a free trial. <a href="{{ route('pricing') }}">View pricing</a></p>
@endunless
            </div>

            <div class="hero-stage" aria-hidden="true">
                <aside class="orbit orbit-rent">
                    <p>07:40 · Rent received</p>
                    <strong>£1,250</strong>
                    <span>14 Elm Row · Monthly rent received</span>
                </aside>
                <aside class="orbit orbit-visit">
                    <p>Thursday · 09:30</p>
                    <strong>Visit confirmed</strong>
                    <span>Northline Heating · boiler</span>
                </aside>
                <div class="window hero-window">
                    <div class="window-bar">
                        <span class="hero-live"><i></i> Portfolio</span>
                        <span class="window-meta">updated this morning</span>
                    </div>
                    <div class="app">
                        <aside class="side">
                            <p class="side-label">Portfolio</p>
                            @foreach ($navItems as $item)
                                <span class="{{ $item === 'Properties' ? 'is-active' : '' }}">{{ $item }}</span>
                            @endforeach
                        </aside>
                        <div class="app-main">
                            <div class="hero-metrics">
                                <div>
                                    <p>Properties</p>
                                    <strong>24</strong>
                                    <span>Across 4 cities</span>
                                </div>
                                <div>
                                    <p>Collected</p>
                                    <strong>£18,420</strong>
                                    <span>This month, so far</span>
                                </div>
                                <div>
                                    <p>Open repairs</p>
                                    <strong>3</strong>
                                    <span>1 visit today</span>
                                </div>
                            </div>
                            <div class="occ">
                                <span class="occ-track">
                                    <i class="occ-a"></i>
                                    <i class="occ-b"></i>
                                    <i class="occ-c"></i>
                                </span>
                                <span class="occ-meta"><span>22 occupied</span><span>1 notice</span><span>1 vacant</span></span>
                            </div>
                            <div class="table hero-table">
                                <div class="tr th"><span>Property</span><span>Location</span><span>Status</span><span>Rent</span></div>
                                @foreach ($portfolioRows as $row)
                                    <div class="tr{{ $loop->first ? ' is-fresh' : '' }}"><span>{{ $row['name'] }}</span><span>{{ $row['location'] }}</span><span class="chip">{{ $row['status'] }}</span><span>{{ $row['rent'] }}</span></div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="spec" aria-label="What the workspace covers">
            <div class="wrap">
                <ol>
                    <li><span>01</span> Properties</li>
                    <li><span>02</span> Tenancies</li>
                    <li><span>03</span> Rent</li>
                    <li><span>04</span> Repairs</li>
                    <li><span>05</span> Access</li>
                </ol>
            </div>
        </section>

        <section class="cost" aria-labelledby="cost-title">
            <div class="wrap">
                <header class="section-head">
                    <p class="eyebrow">The problem</p>
                    <h2 id="cost-title">Too Many Systems Cost You Time and Margin</h2>
                </header>
                <ol class="cost-list">
                    <li>
                        <span>01</span>
                        <h3>Records</h3>
                        <p>Tenancy files, repair notes and payment history sit in different places, making it difficult to know which record is current.</p>
                    </li>
                    <li>
                        <span>02</span>
                        <h3>Margin</h3>
                        <p>Tools that take a percentage of rent scale against you. ResiSquare charges a simple subscription — never a percentage of your rent.</p>
                    </li>
                    <li>
                        <span>03</span>
                        <h3>Time</h3>
                        <p>Chasing updates is not the work. The record should already hold the status, the document, and the next action.</p>
                    </li>
                </ol>
            </div>
        </section>

        <section class="product-stage" id="product" aria-labelledby="product-title">
            <div class="wrap stage">
                <div class="stage-copy">
                    <p class="eyebrow">The workspace</p>
                    <h2 id="product-title" class="visually-hidden">ResiSquare workspace</h2>
                    <div class="rail" aria-hidden="true"><span class="rail-fill"></span></div>
                    <div class="steps">
                        @foreach ($chapters as $chapter)
                            <article class="step">
                                <p class="step-index">{{ $chapter['index'] }}</p>
                                <h3>{{ $chapter['title'] }}</h3>
                                <p>{{ $chapter['body'] }}</p>
                            </article>
                        @endforeach
                    </div>
                </div>

                <div class="stage-visual">
                    <div class="window">
                        <div class="window-bar">
                            <span>ResiSquare</span>
                            <span class="window-meta">Workspace</span>
                        </div>
                        <div class="stage-screens">
                            @foreach ($chapters as $chapter)
                                <article class="screen" data-screen="{{ $chapter['id'] }}">
                                    <header class="screen-caption">
                                        <p class="step-index">{{ $chapter['index'] }}</p>
                                        <h3>{{ $chapter['title'] }}</h3>
                                        <p>{{ $chapter['body'] }}</p>
                                    </header>
                                    <div class="app">
                                        <aside class="side" aria-hidden="true">
                                            <p class="side-label">Portfolio</p>
                                            @foreach ($navItems as $item)
                                                <span class="{{ $item === $chapter['active'] ? 'is-active' : '' }}">{{ $item }}</span>
                                            @endforeach
                                        </aside>
                                        <div class="app-main">
                                            @if ($chapter['id'] === 'portfolio')
                                                <div class="sheet-head">
                                                    <h3>Properties</h3>
                                                    <span>24 active</span>
                                                </div>
                                                <div class="table" role="presentation">
                                                    <div class="tr th"><span>Property</span><span>Location</span><span>Status</span><span>Rent</span></div>
                                                    @foreach ($portfolioRows as $row)
                                                        <div class="tr"><span>{{ $row['name'] }}</span><span>{{ $row['location'] }}</span><span class="chip">{{ $row['status'] }}</span><span>{{ $row['rent'] }}</span></div>
                                                    @endforeach
                                                </div>
                                            @elseif ($chapter['id'] === 'tenancy')
                                                <div class="sheet-head">
                                                    <h3>14 Elm Row</h3>
                                                    <span class="chip">Active</span>
                                                </div>
                                                <p class="sheet-sub">Residential tenancy</p>
                                                <dl class="facts">
                                                    <div><dt>Tenant</dt><dd>A. Rahman</dd></div>
                                                    <div><dt>Start</dt><dd>1 Sep 2024</dd></div>
                                                    <div><dt>Status</dt><dd>Current</dd></div>
                                                    <div><dt>Rent</dt><dd>£1,250 monthly</dd></div>
                                                    <div><dt>Deposit</dt><dd>Held</dd></div>
                                                    <div><dt>Record</dt><dd>On this property</dd></div>
                                                </dl>
                                            @elseif ($chapter['id'] === 'rent')
                                                <div class="sheet-head">
                                                    <h3>Invoice RS-10482</h3>
                                                    <span class="chip">Paid</span>
                                                </div>
                                                <p class="amount">£1,250.00</p>
                                                <p class="sheet-sub">Monthly rent · 14 Elm Row</p>
                                                <dl class="facts facts-lines">
                                                    <div><dt>Rent</dt><dd>£1,250.00</dd></div>
                                                    <div><dt>Received</dt><dd>On the due date</dd></div>
                                                    <div><dt>Method</dt><dd>Bank transfer</dd></div>
                                                    <div><dt>Balance</dt><dd>£0.00</dd></div>
                                                </dl>
                                            @elseif ($chapter['id'] === 'repair')
                                                <div class="sheet-head">
                                                    <h3>Boiler pressure loss</h3>
                                                    <span class="chip chip-alert">Visit booked</span>
                                                </div>
                                                <p class="sheet-sub">14 Elm Row · Raised by tenant</p>
                                                <ol class="thread">
                                                    <li><span>Mon</span><strong>Raised</strong><em>Tenant report logged on the property.</em></li>
                                                    <li><span>Mon</span><strong>Assigned</strong><em>Northline Heating, approved contractor.</em></li>
                                                    <li><span>Thu</span><strong>Visit</strong><em>Thursday, 09:30. Confirmed.</em></li>
                                                    <li><span>—</span><strong>Close</strong><em>Work is marked complete on the property record.</em></li>
                                                </ol>
                                            @else
                                                <div class="sheet-head">
                                                    <h3>Access</h3>
                                                    <span>4 roles</span>
                                                </div>
                                                <div class="table roles" role="presentation">
                                                    <div class="tr th"><span>Role</span><span>Sees</span></div>
                                                    <div class="tr"><span>Landlord</span><span>Portfolio, rent, repairs</span></div>
                                                    <div class="tr"><span>Tenant</span><span>Own home, payments, issues</span></div>
                                                    <div class="tr"><span>Contractor</span><span>Assigned jobs only</span></div>
                                                    <div class="tr"><span>Staff</span><span>Set by permission</span></div>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="day" aria-labelledby="day-title">
            <div class="wrap">
                <header class="section-head">
                    <p class="eyebrow">A working day</p>
                    <h2 id="day-title">Your portfolio updates as the day happens.</h2>
                </header>
                <div class="day-track">
                <span class="day-progress" aria-hidden="true"></span>
                <ol class="day-list">
                    <li>
                        <time datetime="07:40">07:40</time>
                        <h3>Rent received</h3>
                        <p>Monthly rent received for 14 Elm Row. £1,250 is recorded against the tenancy.</p>
                    </li>
                    <li>
                        <time datetime="13:10">13:10</time>
                        <h3>Repair assigned</h3>
                        <p>Boiler pressure loss is passed to an approved contractor. The visit is on the property record.</p>
                    </li>
                    <li>
                        <time datetime="18:00">18:00</time>
                        <h3>Portfolio updated</h3>
                        <p>Occupancy, outstanding rent and open repairs are visible in one view before the day ends.</p>
                    </li>
                </ol>
                </div>
            </div>
        </section>

        <section class="close" aria-labelledby="close-title">
            <div class="wrap close-grid">
                <div>
                    <p class="eyebrow">Begin</p>
                    <h2 id="close-title">Bring Your Entire Portfolio Together</h2>
@if($prelaunch)
                    <p class="lede">Register for early access or book a walkthrough of ResiSquare.</p>
@else
                    <p class="lede">Start your free trial or book a walkthrough of ResiSquare.</p>
@endif
                    <div class="hero-actions">
@if($prelaunch)
                        <button type="button" class="btn btn-solid" data-early-access-open>Get early access</button>
@else
                        <a class="btn btn-solid" href="{{ route('register') }}">Start free trial</a>
@endif
                        <button type="button" class="btn btn-line" data-demo-open>Book a demo</button>
                    </div>
                </div>
                <div class="close-model" aria-hidden="true">
                    <div class="elevation elevation-still">
                        @for ($i = 0; $i < 15; $i++)
                            <span class="pane {{ $i === 7 ? 'is-lit' : '' }}"></span>
                        @endfor
                    </div>
                </div>
            </div>
        </section>
    </main>

    <footer class="foot">
        <div class="wrap foot-inner">
            <div>
                <p data-site-footer-name>&copy; {{ date('Y') }} {{ $siteName }}</p>
                @if($companyEmail || $companyPhone || $companyAddress)
                    <p class="foot-contact" data-site-footer-contact>
                        @if($companyEmail)<a href="mailto:{{ $companyEmail }}">{{ $companyEmail }}</a>@endif
                        @if($companyPhone)<span>{{ $companyEmail ? ' · ' : '' }}<a href="tel:{{ preg_replace('/[^0-9+]/', '', $companyPhone) }}">{{ $companyPhone }}</a></span>@endif
                        @if($companyAddress)<span>{{ ($companyEmail || $companyPhone) ? ' · ' : '' }}{{ $companyAddress }}</span>@endif
                    </p>
                @endif
            </div>
            <nav aria-label="Footer">
                <a href="{{ route('pricing') }}">Pricing</a>
                <a href="{{ route('privacy') }}">Privacy</a>
                <a href="{{ route('terms') }}">Terms</a>
@unless($prelaunch)
                <a href="{{ route('login') }}">Sign in</a>
                <a href="{{ route('register') }}">Register</a>
@endunless
            </nav>
        </div>
    </footer>

    @include('frontend.partials.demo-dialog')
@if($prelaunch)
    @include('frontend.partials.early-access-dialog')
@endif

    <script src="https://cdn.jsdelivr.net/npm/gsap@3.13.0/dist/gsap.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/gsap@3.13.0/dist/ScrollTrigger.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/lenis@1.1.20/dist/lenis.min.js" defer></script>
    <script src="{{ asset('asset/js/landing.js') }}?v={{ filemtime(public_path('asset/js/landing.js')) }}" defer></script>
    <script src="{{ asset('asset/js/book-demo.js') }}?v={{ filemtime(public_path('asset/js/book-demo.js')) }}" defer></script>
@if($prelaunch)
    <script src="{{ asset('asset/js/early-access.js') }}?v={{ filemtime(public_path('asset/js/early-access.js')) }}" defer></script>
@endif
</body>
</html>

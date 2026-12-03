@php
    $siteName = trim((string) get_setting('website_name')) ?: 'ResiSquare';
    $companyEmail = trim((string) get_setting('company_email'));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Coming soon · {{ $siteName }}</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="{{ asset('asset/css/landing.css') }}?v={{ filemtime(public_path('asset/css/landing.css')) }}" rel="stylesheet">
</head>
<body class="landing soon">
    <header class="nav">
        <div class="wrap nav-inner">
            <a class="brand" href="{{ route('home') }}">
                <img src="{{ site_header_logo_url() }}" alt="{{ $siteName }}">
            </a>
            <nav class="nav-links" aria-label="Primary">
                <a href="{{ route('home') }}">Home</a>
                <a href="{{ route('pricing') }}">Pricing</a>
            </nav>
        </div>
    </header>

    <main class="soon-main">
        <div class="wrap soon-copy">
            <p class="soon-tag">Coming soon</p>
            <h1>{{ $siteName }} is launching shortly.</h1>
            <p class="lede">Sign in and sign up are not open yet. Book a demo and see the workspace before everyone else.</p>
            <div class="hero-actions">
                <button type="button" class="btn btn-solid" data-demo-open>Book a demo</button>
                <a class="btn btn-line" href="{{ route('home') }}">Back to home</a>
            </div>
        </div>
    </main>

    <footer class="foot">
        <div class="wrap foot-inner">
            <p>&copy; {{ date('Y') }} {{ $siteName }}</p>
            @if($companyEmail)<p><a href="mailto:{{ $companyEmail }}">{{ $companyEmail }}</a></p>@endif
            <p><a href="{{ route('privacy') }}">Privacy</a> · <a href="{{ route('terms') }}">Terms</a></p>
        </div>
    </footer>

    @include('frontend.partials.demo-dialog')

    <script src="{{ asset('asset/js/book-demo.js') }}?v={{ filemtime(public_path('asset/js/book-demo.js')) }}" defer></script>
</body>
</html>

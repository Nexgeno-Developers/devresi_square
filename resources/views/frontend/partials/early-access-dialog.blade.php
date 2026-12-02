{{-- "Get early access" pop-up: shown in place of starting a free trial while trials are not open. Needs asset/js/early-access.js. --}}
<dialog class="demo ea-dialog" id="early-access-dialog" aria-labelledby="early-access-title">
    <div class="ea-dialog-body">
        <button type="button" class="demo-close" data-ea-close aria-label="Close">
            <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        </button>
        <img class="ea-logo" src="{{ site_header_logo_url() }}" alt="ResiSquare">
        <p class="ea-pill">Early access</p>
        <h2 class="ea-title" id="early-access-title">Be the first to try ResiSquare</h2>
        <p class="ea-lede">Trials aren't open just yet. Register your interest and we'll let you know as soon as early access becomes available.</p>
        @include('frontend.partials.early-access-form', ['variant' => 'dialog'])
    </div>
</dialog>

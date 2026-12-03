{{-- Reading layout shared by the privacy policy and terms (same as the contractor terms page). --}}
@push('styles')
    <style>
        .auth-doc .auth-form { gap: 0.7rem; }
        .auth-doc .auth-form p { margin: 0; line-height: 1.55; }
        .auth-doc .auth-form .auth-muted { line-height: 1.45; }
        .auth-doc .auth-h3 { margin-top: 0.9rem; }
        .auth-doc .legal-list { margin: 0; padding-left: 1.15rem; display: grid; gap: 0.4rem; line-height: 1.5; }
        .auth-doc .legal-links { margin-top: 0.6rem; }

        @media (min-width: 801px) {
            .auth-doc { width: min(720px, 100%); }
            .auth-doc .auth-form { padding: 2rem 2.25rem 1.75rem; }
        }

        @media (max-width: 480px) {
            .auth-shell:has(.auth-doc) { padding: 0.75rem; }
        }
    </style>
@endpush

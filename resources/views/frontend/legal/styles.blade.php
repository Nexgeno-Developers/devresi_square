{{-- Reading layout shared by the privacy policy and terms (same as the contractor terms page). --}}
@push('styles')
    <style>
        .auth-doc .auth-form { gap: 0.7rem; }
        .auth-doc .auth-form p { margin: 0; line-height: 1.55; }
        .auth-doc .auth-form .auth-muted { line-height: 1.45; }
        .auth-doc .auth-h3 { margin-top: 0.9rem; }
        .auth-doc .legal-list { margin: 0; padding-left: 1.15rem; display: grid; gap: 0.4rem; line-height: 1.5; }
        .auth-doc .legal-links { margin-top: 1rem; }
        .auth-doc .legal-h4 { margin: 0.5rem 0 0; font-size: 0.95rem; font-weight: 600; }
        .auth-doc .legal-inline-button { padding: 0; border: 0; background: none; font: inherit; color: inherit; text-decoration: underline; text-underline-offset: 2px; cursor: pointer; }
        .auth-doc .legal-table-wrap { overflow-x: auto; }
        .auth-doc .legal-table { width: 100%; border-collapse: collapse; font-size: 0.85rem; }
        .auth-doc .legal-table th, .auth-doc .legal-table td { text-align: left; vertical-align: top; padding: 0.45rem 0.5rem; border-bottom: 1px solid #e6e9ef; }
        .auth-doc .legal-table td:first-child { font-family: ui-monospace, SFMono-Regular, Consolas, monospace; word-break: break-all; }

        @media (min-width: 801px) {
            .auth-doc { width: min(720px, 100%); }
            .auth-doc .auth-form { padding: 2rem 2.25rem 1.75rem; }
        }

        @media (max-width: 480px) {
            .auth-shell:has(.auth-doc) { padding: 0.75rem; }
        }
    </style>
@endpush

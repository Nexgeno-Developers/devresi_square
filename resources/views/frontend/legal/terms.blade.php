@extends('layouts.auth')

@php
    $siteName = trim((string) get_setting('website_name')) ?: 'ResiSquare';
    $companyName = trim((string) get_setting('company_name')) ?: $siteName;
    $companyEmail = trim((string) get_setting('company_email'));
@endphp

@section('title', 'Terms of service · '.$siteName)
@section('shell_class', 'auth-onboard auth-doc')

@include('frontend.legal.styles')

@section('content')
    <p class="auth-mark">{{ $siteName }}</p>
    <h2>Terms of service</h2>
    <p class="auth-muted">Last updated 3 December 2026. These terms apply to landlords and their teams. Contractors also agree to the <a href="{{ route('contractor.terms') }}">contractor terms</a>.</p>

    <h3 class="auth-h3">The service</h3>
    <p>{{ $companyName }} provides {{ $siteName }}, online software for managing rented homes: properties, tenancies, rent, repairs, compliance, documents and messages, a portal for tenants and a marketplace for contractors. By creating an account you agree to these terms and our <a href="{{ route('privacy') }}">privacy policy</a>.</p>

    <h3 class="auth-h3">Your account</h3>
    <ul class="legal-list">
        <li>Give accurate details and keep your password private. You are responsible for what happens under your account and for the people you invite to it.</li>
        <li>You must be 18 or over and use the service for managing property you own or manage.</li>
    </ul>

    <h3 class="auth-h3">Free trial, payment and cancelling</h3>
    <ul class="legal-list">
        <li>Plans and prices are shown on the pricing page and before you sign up. Where a plan has a free trial, nothing is charged during the trial.</li>
        <li>You add a card through Stripe's secure checkout. When the trial ends, the plan price is charged to that card automatically and then every month or year, until you cancel.</li>
        <li>You can cancel at any time in Settings, then Manage billing. If you cancel during the trial you are not charged. If you cancel after a payment, you keep access until the end of that paid period and are not charged again. Payments already made are not refunded unless the law requires it.</li>
        <li>If a payment fails, your account is marked past due and you are asked to update your card. If payment cannot be collected, access to your workspace may be paused. Your data is kept.</li>
        <li>We will tell you before any price change applies to you.</li>
    </ul>

    <h3 class="auth-h3">Rent and contractor payments</h3>
    <p>Tenants can pay rent, and landlords can pay contractor invoices, by card through Stripe. Payments are subject to Stripe's own terms. You remain responsible for checking that rent and invoices are correct.</p>

    <h3 class="auth-h3">Your responsibilities as a landlord</h3>
    <ul class="legal-list">
        <li>You control the information you put into the service about your tenants and others, and you must have a lawful reason to use it and tell them how it is used.</li>
        <li>Reminders, checklists and certificate tracking help you, but they do not replace your legal duties as a landlord, such as safety checks, deposit protection and giving tenants the right documents.</li>
        <li>Contractors on the marketplace are independent businesses, not our employees. We check their documents when they join, but you choose who to instruct and your agreement for the work is with them.</li>
    </ul>

    <h3 class="auth-h3">Fair use</h3>
    <p>Do not misuse the service: no unlawful content, no attempts to reach other customers' data, no interference with the service or its security, and no sending messages people did not ask for. We may suspend accounts that do, and we will tell you why.</p>

    <h3 class="auth-h3">Your data</h3>
    <p>Your data stays yours. You can ask us for a copy of it, and when you close your account we delete it after any period the law requires us to keep records.</p>

    <h3 class="auth-h3">Availability and changes</h3>
    <p>We work to keep the service available and secure, but it may sometimes be unavailable for maintenance or reasons outside our control. We may improve or change features. If we change these terms in a way that affects you, we will tell you in the product or by email before the change applies.</p>

    <h3 class="auth-h3">Liability</h3>
    <p>Nothing in these terms limits liability that cannot be limited by law. Otherwise we are not liable for indirect or unforeseeable losses, and our total liability to you in any year is limited to the subscription fees you paid us in that year.</p>

    <h3 class="auth-h3">Law and contact</h3>
    <p>These terms are governed by the law of England and Wales.
        @if($companyEmail)
            Questions: <a href="mailto:{{ $companyEmail }}">{{ $companyEmail }}</a>.
        @endif
    </p>

    <p class="legal-links"><a href="{{ route('privacy') }}">Privacy policy</a> · <a href="{{ route('home') }}">Back to {{ $siteName }}</a></p>
@endsection

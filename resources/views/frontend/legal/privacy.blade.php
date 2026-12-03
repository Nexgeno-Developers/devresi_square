@extends('layouts.auth')

@php
    $siteName = trim((string) get_setting('website_name')) ?: 'ResiSquare';
    $companyName = trim((string) get_setting('company_name')) ?: $siteName;
    $companyEmail = trim((string) get_setting('company_email'));
    $companyAddress = trim((string) get_setting('company_address'));
@endphp

@section('title', 'Privacy policy · '.$siteName)
@section('shell_class', 'auth-onboard auth-doc')

@include('frontend.legal.styles')

@section('content')
    <p class="auth-mark">{{ $siteName }}</p>
    <h2>Privacy policy</h2>
    <p class="auth-muted">Last updated 3 December 2026.</p>

    <h3 class="auth-h3">Who we are</h3>
    <p>{{ $companyName }} runs {{ $siteName }}, software that landlords use to manage properties, tenancies, rent, repairs, compliance and documents, with a portal for their tenants and a marketplace for contractors. Under UK data protection law (the UK GDPR and the Data Protection Act 2018) we are the controller of the personal data described here.</p>
    <p>When a landlord uses {{ $siteName }} to manage their tenants, contacts and properties, the landlord decides how that information is used and is its controller. We process it on the landlord's behalf. If you are a tenant with a question about your data, you can contact your landlord or us.</p>

    <h3 class="auth-h3">What we collect</h3>
    <ul class="legal-list">
        <li><strong>Account details:</strong> name, email, phone number, role and password (stored scrambled, never readable).</li>
        <li><strong>Property and tenancy details:</strong> addresses, rent, dates, deposit details and the people in a household.</li>
        <li><strong>Payments:</strong> invoices and payment records. Card payments are handled by Stripe; we never see or store full card numbers.</li>
        <li><strong>Documents and photos:</strong> files you upload, such as certificates, tenancy documents and repair photos.</li>
        <li><strong>Messages:</strong> chats, repair reports and requests sent through the service.</li>
        <li><strong>Contractor checks:</strong> business details, insurance and registrations, and photo ID, stored encrypted and opened only by our compliance reviewers.</li>
        <li><strong>Enquiries:</strong> what you send us through the early-access and demo forms.</li>
        <li><strong>Technical data:</strong> IP address, browser and log records, used to keep the service secure.</li>
    </ul>

    <h3 class="auth-h3">Why we use it</h3>
    <ul class="legal-list">
        <li>To provide the service you or your landlord signed up for (performance of a contract).</li>
        <li>To take subscription and rent payments and keep financial records (contract and legal obligation).</li>
        <li>To send the emails and notices the service needs, such as invites, rent and repair updates and reminders.</li>
        <li>To check contractors can do the work they offer, and to keep the service secure and prevent abuse (legitimate interests).</li>
        <li>To reply to enquiries and arrange demos you ask for.</li>
    </ul>
    <p>We do not sell personal data and we do not use it for advertising.</p>

    <h3 class="auth-h3">Who we share it with</h3>
    <ul class="legal-list">
        <li>Stripe, to take card payments.</li>
        <li>Our hosting, email and, where switched on, text message providers, under contracts that protect your data.</li>
        <li>Contractors, only what they need for a job. Before a landlord accepts a contractor they see the area and the problem, not the tenant's name, phone or full address.</li>
        <li>Other users of the same workspace, as the landlord decides (for example co-owners and tenants of a property).</li>
        <li>Authorities, where the law requires it.</li>
    </ul>

    <h3 class="auth-h3">How long we keep it</h3>
    <p>We keep account data while the account is open. Payment and tax records are kept for as long as the law requires. Documents of contractors whose accounts are rejected or removed are deleted after {{ \App\Support\ContractorSettings::get('document_retention_days') }} days. When we no longer need data, we delete or anonymise it.</p>

    <h3 class="auth-h3">Cookies</h3>
    <p>We only use the cookies the site needs to work, such as keeping you signed in and protecting forms. We do not use advertising or tracking cookies.</p>

    <h3 class="auth-h3">Your rights</h3>
    <p>You can ask for a copy of your data, ask us to correct or delete it, or to restrict or object to how we use it, and you can ask to take it elsewhere. We reply within one month. If you are unhappy with how we handle your data you can complain to the Information Commissioner's Office (ico.org.uk).</p>

    <h3 class="auth-h3">Contact</h3>
    <p>
        @if($companyEmail)
            Email <a href="mailto:{{ $companyEmail }}">{{ $companyEmail }}</a> with the subject "Privacy".
        @else
            Use the contact details on our website, with the subject "Privacy".
        @endif
        @if($companyAddress) Post: {{ $companyAddress }}. @endif
    </p>

    <p class="auth-muted">We will tell users in the product or by email before any important change to this policy.</p>
    <p class="legal-links"><a href="{{ route('terms') }}">Terms of service</a> · <a href="{{ route('home') }}">Back to {{ $siteName }}</a></p>
@endsection

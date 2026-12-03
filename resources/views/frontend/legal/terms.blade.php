@extends('layouts.auth')

@php
    $brand = config('legal.brand');
    $company = config('legal.company_name');
    $list = fn (array $items) => '<ul class="legal-list">'.collect($items)->map(fn ($item) => '<li>'.e($item).'</li>')->implode('').'</ul>';
@endphp

@section('title', 'Terms of Service · '.$brand)
@section('shell_class', 'auth-onboard auth-doc')

@include('frontend.legal.styles')

@section('content')
    <p class="auth-mark">{{ $brand }}</p>
    <h2>{{ $brand }} Terms of Service</h2>
    <p class="auth-muted">Last updated: {{ config('legal.last_updated') }}</p>

    <p>These Terms of Service govern your access to and use of {{ $brand }}.</p>
    <p>Please read them carefully before using our website, platform or services.</p>
    <p class="auth-muted">Contractors who join the {{ $brand }} contractor marketplace also agree to the <a href="{{ route('contractor.terms') }}">contractor terms</a>.</p>

    <h3 class="auth-h3">1. About {{ $brand }}</h3>
    <p>{{ $brand }} is operated by:</p>
    @include('frontend.legal.company')
    <p>References to “{{ $brand }}”, “we”, “us” or “our” mean {{ $company }}.</p>

    <h3 class="auth-h3">2. What {{ $brand }} provides</h3>
    <p>{{ $brand }} is a property-management and property-operations software platform.</p>
    <p>The platform is designed to help landlords, independent agents, letting agents, property managers and other authorised users organise and manage property-related information.</p>
    <p>Features may include:</p>
    {!! $list(['properties;', 'tenancies;', 'rent records;', 'repairs and maintenance;', 'compliance;', 'calendars and appointments;', 'people and contacts;', 'documents;', 'tenant access;', 'contractor access;', 'messaging;', 'payment integrations;', 'reporting;', 'other property-management functionality.']) !!}
    <p>Features may be introduced, changed or removed as the platform develops.</p>

    <h3 class="auth-h3">3. {{ $brand }} is a software provider</h3>
    <p>Unless expressly agreed otherwise in writing, {{ $brand }} provides software and technology services.</p>
    <p>By providing the platform, {{ $brand }} does not become your:</p>
    {!! $list(['estate agent;', 'letting agent;', 'property manager;', 'solicitor;', 'accountant;', 'tax adviser;', 'surveyor;', 'insurance broker;', 'mortgage adviser;', 'compliance adviser.']) !!}
    <p>You remain responsible for decisions relating to your properties, tenancies and business.</p>
    <p>Information, reminders, notifications and records within {{ $brand }} are intended to assist with administration and should not be treated as legal, financial, tax or other professional advice.</p>

    <h3 class="auth-h3">4. Eligibility</h3>
    <p>You must be legally capable of entering into a binding agreement to create a commercial {{ $brand }} account.</p>
    <p>You must provide accurate and current information when registering.</p>
    <p>You must not create an account using false information or impersonate another person or organisation.</p>

    <h3 class="auth-h3">5. Accounts and security</h3>
    <p>You are responsible for:</p>
    {!! $list(['keeping your login details secure;', 'maintaining accurate account information;', 'controlling access provided to your team members;', 'ensuring authorised users comply with these Terms;', 'notifying us promptly if you believe your account has been accessed without permission.']) !!}
    <p>You must not knowingly allow unauthorised persons to use your account.</p>

    <h3 class="auth-h3">6. User types and permissions</h3>
    <p>{{ $brand }} may provide different account types and permission levels, including:</p>
    {!! $list(['landlords;', 'owners;', 'independent agents;', 'letting agents;', 'property managers;', 'employees and team members;', 'tenants;', 'contractors;', 'administrators.']) !!}
    <p>Different users may only have access to information relevant to their role.</p>
    <p>Tenants and contractors may receive restricted access to particular properties, tenancies, repairs, documents or communications.</p>
    <p>Customers are responsible for ensuring that people they invite to {{ $brand }} are authorised to receive the access provided.</p>

    <h3 class="auth-h3">7. Your responsibilities</h3>
    <p>You are responsible for the information and records you enter into {{ $brand }}.</p>
    <p>You must ensure that:</p>
    {!! $list(['information you provide is reasonably accurate;', 'you have the right to process and upload relevant information;', 'your use of '.$brand.' complies with applicable law;', 'you maintain any legally required records;', 'you obtain any required permissions or consents;', 'property, tenancy and compliance decisions are made appropriately.']) !!}
    <p>Using {{ $brand }} does not automatically mean that you have satisfied all legal or regulatory requirements applying to your property or business.</p>

    <h3 class="auth-h3">8. Compliance features</h3>
    <p>{{ $brand }} may provide compliance records, reminders, expiry dates, status indicators and document-management functionality.</p>
    <p>These features are administrative tools.</p>
    <p>You remain responsible for determining:</p>
    {!! $list(['which legal requirements apply to you;', 'which certificates, licences or inspections are required;', 'whether a document is valid;', 'applicable deadlines;', 'whether professional advice is required.']) !!}
    <p>A {{ $brand }} status such as Current, Due Soon, Expired, Missing or Not Required is not a legal determination by {{ $brand }}.</p>

    <h3 class="auth-h3">9. Subscription fees</h3>
    <p>Certain {{ $brand }} services may require payment of a subscription fee.</p>
    <p>Pricing may be offered monthly, annually or on another basis.</p>
    <p>The applicable price and billing frequency will be shown to you before you purchase a subscription.</p>
    <p>Unless otherwise stated:</p>
    {!! $list(['subscription charges are payable in advance;', 'subscriptions may renew automatically;', 'applicable taxes may be added;', 'subscription fees are for use of '.$brand.' software.']) !!}
    <p>We may change our pricing from time to time.</p>
    <p>Where appropriate, existing paying customers will receive reasonable notice before a pricing change takes effect.</p>

    <h3 class="auth-h3">10. Early access and trials</h3>
    <p>{{ $brand }} may offer:</p>
    {!! $list(['early access;', 'beta access;', 'introductory pricing;', 'promotional access;', 'free trials.']) !!}
    <p>Registering interest does not guarantee access by a particular date.</p>
    <p>Beta and early-access features may be incomplete, changed, restricted or withdrawn while development continues.</p>
    <p>Specific trial terms may be shown when a trial becomes available.</p>

    <h3 class="auth-h3">11. Payment processing</h3>
    <p>{{ $brand }} may use third-party payment providers, including Stripe and other payment service providers.</p>
    <h4 class="legal-h4">{{ $brand }} subscription payments</h4>
    <p>Payments for {{ $brand }} subscriptions are payments to {{ $company }} for use of the software and may be settled to our business account.</p>
    <h4 class="legal-h4">Rent payments</h4>
    <p>{{ $brand }} may in future provide functionality allowing tenants or other users to make rent-related payments.</p>
    <p>Rent payments are intended to remain separate from {{ $brand }}'s own subscription income.</p>
    <p>Where this functionality is introduced, payments may be processed through an authorised payment provider, connected payment account, client-money structure or another appropriate payment arrangement.</p>
    <p>Additional payment terms may apply.</p>
    <p>{{ $brand }} will not treat a landlord's or agent's rental income as {{ $brand }}'s own business revenue.</p>
    <p>Availability of payment functionality may depend on:</p>
    {!! $list(['payment-provider approval;', 'country;', 'currency;', 'account type;', 'regulatory requirements;', 'verification checks.']) !!}

    <h3 class="auth-h3">12. Payment-provider terms</h3>
    <p>Where payments are processed through a third-party provider, you may also be subject to that provider's terms.</p>
    <p>{{ $brand }} is not responsible for a payment provider's independent systems, decisions, outages, verification procedures or regulatory requirements.</p>

    <h3 class="auth-h3">13. Customer data</h3>
    <p>You retain ownership of information and content you lawfully upload to {{ $brand }}, subject to the rights of any other individual or organisation.</p>
    <p>You grant {{ $brand }} permission to host, process, display, transmit, back up and otherwise use that information only as reasonably necessary to provide, secure and improve the service.</p>
    <p>{{ $brand }} does not acquire ownership of your property, tenancy or business records merely because they are stored on the platform.</p>

    <h3 class="auth-h3">14. Personal information</h3>
    <p>You must only enter personal information into {{ $brand }} where you have a lawful basis to do so.</p>
    <p>Where you enter information about tenants, owners, contractors or other individuals, you may act as the data controller and {{ $brand }} may process that information on your behalf.</p>
    <p>Our handling of personal information is explained further in the <a href="{{ route('privacy') }}">{{ $brand }} Privacy Policy</a>.</p>

    <h3 class="auth-h3">15. Messaging</h3>
    <p>{{ $brand }} may provide internal messaging between landlords, agents, tenants, contractors and other authorised users.</p>
    <p>You must not use messaging functionality to:</p>
    {!! $list(['harass another person;', 'threaten another person;', 'send abusive or discriminatory content;', 'commit or facilitate fraud;', 'impersonate another person;', 'distribute malware;', 'send illegal material;', 'unlawfully send unsolicited marketing.']) !!}
    <p>Messages may be reported by users.</p>
    <p>Authorised {{ $brand }} personnel may access communications where reasonably necessary for:</p>
    {!! $list(['customer support;', 'investigating a complaint;', 'security;', 'preventing fraud or abuse;', 'resolving platform disputes;', 'complying with legal requirements;', 'enforcing these Terms.']) !!}
    <p>This does not mean that {{ $brand }} routinely monitors or reads every conversation.</p>

    <h3 class="auth-h3">16. Repairs and contractors</h3>
    <p>{{ $brand }} may allow landlords or agents to create repair records, assign work and communicate with contractors.</p>
    <p>Unless expressly stated otherwise, {{ $brand }} does not guarantee:</p>
    {!! $list(['that contractors will be available;', 'the quality of contractor work;', 'contractor qualifications;', 'pricing;', 'insurance;', 'workmanship;', 'suitability for a particular job.']) !!}
    <p>Users remain responsible for checking and appointing contractors.</p>

    <h3 class="auth-h3">17. Third-party integrations</h3>
    <p>{{ $brand }} may integrate with third-party services, including:</p>
    {!! $list(['payment providers;', 'property-data services;', 'address services;', 'email providers;', 'messaging providers;', 'analytics providers;', 'identity services;', 'calendar services.']) !!}
    <p>Third-party services may have their own terms and privacy policies.</p>
    <p>We are not responsible for third-party services outside our reasonable control.</p>

    <h3 class="auth-h3">18. Acceptable use</h3>
    <p>You must not:</p>
    {!! $list(['use '.$brand.' unlawfully;', 'interfere with the operation or security of the platform;', 'attempt unauthorised access;', 'introduce malicious software;', 'scrape or copy substantial parts of the service without permission;', 'reverse-engineer the service except where permitted by law;', "use another person's account without authorisation;", "infringe another person's intellectual-property rights;", 'upload information you are not authorised to process;', 'deliberately provide false or misleading information;', 'use '.$brand.' to facilitate fraud or illegal activity.']) !!}
    <p>We may restrict or suspend access where we reasonably believe there has been serious misuse.</p>

    <h3 class="auth-h3">19. Intellectual property</h3>
    <p>{{ $brand }}'s software, platform, interface, branding, designs, databases and proprietary material are owned by or licensed to {{ $company }}.</p>
    <p>Your subscription gives you a limited right to use {{ $brand }} in accordance with these Terms.</p>
    <p>It does not transfer ownership of {{ $brand }}'s intellectual property to you.</p>

    <h3 class="auth-h3">20. Service availability</h3>
    <p>We aim to provide a reliable service but cannot guarantee that {{ $brand }} will always be available without interruption.</p>
    <p>The platform may occasionally be unavailable because of:</p>
    {!! $list(['maintenance;', 'upgrades;', 'technical faults;', 'third-party outages;', 'security events;', 'circumstances outside our reasonable control.']) !!}
    <p>We may modify or improve the platform as the service develops.</p>

    <h3 class="auth-h3">21. Data backups and exports</h3>
    <p>We may maintain backups as part of operating {{ $brand }}.</p>
    <p>However, where information must legally or commercially be retained, customers should maintain appropriate independent records where necessary.</p>
    <p>Where technically available, we may provide functionality allowing customers to export certain data.</p>

    <h3 class="auth-h3">22. Suspension</h3>
    <p>We may temporarily suspend access where reasonably necessary because of:</p>
    {!! $list(['unpaid fees;', 'suspected fraud;', 'security concerns;', 'unlawful activity;', 'serious breach of these Terms;', 'legal or regulatory requirements.']) !!}
    <p>Where appropriate and reasonably possible, we will try to notify you.</p>

    <h3 class="auth-h3">23. Cancellation</h3>
    <p>You may cancel a paid subscription using the cancellation process available within your account or by contacting us where applicable.</p>
    <p>Cancellation normally prevents future renewals but does not automatically refund fees already paid unless required by law or expressly agreed.</p>
    <p>Any specific cancellation terms shown when purchasing your subscription will also apply.</p>

    <h3 class="auth-h3">24. Account termination</h3>
    <p>We may terminate an account where:</p>
    {!! $list(['there has been a serious or repeated breach of these Terms;', 'the service is being used unlawfully;', 'continued access creates a material security risk;', 'we are legally required to terminate access.']) !!}

    <h3 class="auth-h3">25. What happens when an account ends</h3>
    <p>After cancellation or termination:</p>
    {!! $list(['access to paid functionality may end;', 'customer information may become unavailable after the applicable retention period;', 'outstanding charges remain payable;', 'provisions intended to survive termination will continue.']) !!}
    <p>You should export important records before closing your account where appropriate.</p>

    <h3 class="auth-h3">26. Disclaimer</h3>
    <p>{{ $brand }} is designed to assist with property administration and operations.</p>
    <p>We do not guarantee that:</p>
    {!! $list(['information entered by users is accurate;', 'every legal requirement relevant to a property has been identified;', 'every reminder will prevent a missed deadline;', 'third-party data will always be complete or accurate;', 'use of '.$brand.' will produce a particular financial or business result.']) !!}
    <p>Users remain responsible for their own professional and commercial decisions.</p>

    <h3 class="auth-h3">27. Liability</h3>
    <p>Nothing in these Terms excludes or limits liability where it would be unlawful to do so.</p>
    <p>Subject to applicable law, {{ $brand }} is not responsible for losses caused solely by:</p>
    {!! $list(['inaccurate information entered by users;', 'decisions made by landlords, agents, tenants or contractors;', 'failure by a user to meet their own legal obligations;', "unauthorised account access caused by a user's failure to secure their credentials;", 'third-party services outside our reasonable control.']) !!}
    <p>For business customers, we will not be liable for indirect or consequential losses, loss of profit, loss of business, loss of opportunity or loss of anticipated savings except where such liability cannot lawfully be excluded.</p>
    <p>Any further financial limitation of liability applying to paid services may be stated in the applicable subscription agreement or plan terms.</p>

    <h3 class="auth-h3">28. Changes to these Terms</h3>
    <p>We may update these Terms as {{ $brand }} develops or where legal or regulatory requirements change.</p>
    <p>The latest version will be published on our website.</p>
    <p>Where material changes affect paying customers, we will provide reasonable notice where required.</p>

    <h3 class="auth-h3">29. Governing law</h3>
    <p>These Terms are governed by the laws of England and Wales.</p>
    <p>For business customers, the courts of England and Wales will have jurisdiction over disputes arising from these Terms unless otherwise agreed.</p>
    <p>Nothing in these Terms removes rights that cannot lawfully be excluded.</p>

    <h3 class="auth-h3">30. Contact us</h3>
    <p>For questions about these Terms, contact:</p>
    @include('frontend.legal.company')

    @include('frontend.legal.links')
@endsection

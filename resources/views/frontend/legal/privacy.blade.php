@extends('layouts.auth')

@php
    $brand = config('legal.brand');
    $company = config('legal.company_name');
    $email = config('legal.email');
@endphp

@section('title', 'Privacy Policy · '.$brand)
@section('shell_class', 'auth-onboard auth-doc')

@include('frontend.legal.styles')

@section('content')
    <p class="auth-mark">{{ $brand }}</p>
    <h2>{{ $brand }} Privacy Policy</h2>
    <p class="auth-muted">Last updated: {{ config('legal.last_updated') }}</p>

    <p>{{ $brand }} is committed to protecting your privacy and handling your personal information responsibly.</p>
    <p>This Privacy Policy explains what information we collect, how we use it, who we may share it with, and the rights available to you.</p>

    <h3 class="auth-h3">1. Who we are</h3>
    <p>{{ $brand }} is operated by:</p>
    @include('frontend.legal.company')
    <p>References to “{{ $brand }}”, “we”, “us” or “our” mean {{ $company }}.</p>

    <h3 class="auth-h3">2. About {{ $brand }}</h3>
    <p>{{ $brand }} is a property-management and property-operations software platform designed for landlords, independent agents, property managers and other authorised property professionals.</p>
    <p>The platform may also provide restricted access to tenants, contractors and other invited users.</p>
    <p>{{ $brand }} helps users organise information relating to properties, tenancies, rent, repairs, compliance, documents, contacts, calendars and other property-related activity.</p>

    <h3 class="auth-h3">3. Information we collect</h3>
    <p>Depending on how you interact with {{ $brand }}, we may collect:</p>
    <h4 class="legal-h4">Contact and account information</h4>
    <p>This may include:</p>
    <ul class="legal-list">
        <li>your name;</li>
        <li>email address;</li>
        <li>telephone number;</li>
        <li>business name;</li>
        <li>account type or user role;</li>
        <li>login and authentication information.</li>
    </ul>
    <h4 class="legal-h4">Early-access information</h4>
    <p>If you register your interest in {{ $brand }}, we may collect:</p>
    <ul class="legal-list">
        <li>your name;</li>
        <li>email address;</li>
        <li>type of user or business;</li>
        <li>approximate number of properties;</li>
        <li>any message or information you provide voluntarily.</li>
    </ul>
    <h4 class="legal-h4">Property and tenancy information</h4>
    <p>Information entered into {{ $brand }} may include:</p>
    <ul class="legal-list">
        <li>property addresses;</li>
        <li>landlord or owner information;</li>
        <li>tenant and occupant information;</li>
        <li>tenancy details;</li>
        <li>rent records;</li>
        <li>repair and maintenance information;</li>
        <li>contractor details;</li>
        <li>compliance records;</li>
        <li>documents;</li>
        <li>appointments and calendar events.</li>
    </ul>
    <h4 class="legal-h4">Subscription and payment information</h4>
    <p>If you purchase a {{ $brand }} subscription, payments may be processed by third-party payment providers such as Stripe.</p>
    <p>We may receive information such as:</p>
    <ul class="legal-list">
        <li>subscription plan;</li>
        <li>payment status;</li>
        <li>billing history;</li>
        <li>transaction reference;</li>
        <li>payment method type.</li>
    </ul>
    <p>We do not intend to store full debit or credit card details ourselves where payments are handled by a payment provider.</p>
    <h4 class="legal-h4">Rent-payment information</h4>
    <p>If {{ $brand }} introduces rent-payment functionality, rent transactions may be processed separately through an appropriate payment provider or payment infrastructure.</p>
    <p>Rent payments are intended to remain separate from {{ $brand }}'s own software-subscription income.</p>
    <p>Additional terms may apply when this functionality becomes available.</p>
    <h4 class="legal-h4">Communications</h4>
    <p>If {{ $brand }} provides internal messaging, we may process:</p>
    <ul class="legal-list">
        <li>messages;</li>
        <li>attachments;</li>
        <li>timestamps;</li>
        <li>sender and recipient details;</li>
        <li>reports or complaints relating to messages.</li>
    </ul>
    <p>Authorised {{ $brand }} personnel may access communications where reasonably necessary for customer support, platform security, fraud or abuse prevention, dispute handling, legal compliance or enforcement of our Terms.</p>
    <p>This does not mean that {{ $brand }} routinely reads every message.</p>
    <h4 class="legal-h4">Technical information</h4>
    <p>When you use our website or platform, we may collect information such as:</p>
    <ul class="legal-list">
        <li>IP address;</li>
        <li>browser type;</li>
        <li>device type;</li>
        <li>operating system;</li>
        <li>pages visited;</li>
        <li>login activity;</li>
        <li>referral source;</li>
        <li>security and diagnostic information.</li>
    </ul>

    <h3 class="auth-h3">4. How we use your information</h3>
    <p>We may use personal information to:</p>
    <ul class="legal-list">
        <li>provide and operate {{ $brand }};</li>
        <li>create and manage user accounts;</li>
        <li>register early-access interest;</li>
        <li>communicate with prospective users;</li>
        <li>manage subscriptions and billing;</li>
        <li>provide customer support;</li>
        <li>provide tenant and contractor access;</li>
        <li>maintain platform security;</li>
        <li>prevent fraud and misuse;</li>
        <li>investigate complaints;</li>
        <li>improve {{ $brand }};</li>
        <li>analyse use of our website and platform;</li>
        <li>comply with legal obligations;</li>
        <li>send marketing communications where permitted.</li>
    </ul>

    <h3 class="auth-h3">5. Our lawful basis for using personal information</h3>
    <p>Depending on the circumstances, we may rely on:</p>
    <h4 class="legal-h4">Contract</h4>
    <p>Where processing is necessary to provide {{ $brand }} services to you or to take steps before entering into a contract.</p>
    <h4 class="legal-h4">Legitimate interests</h4>
    <p>Where necessary for legitimate business purposes such as:</p>
    <ul class="legal-list">
        <li>operating and improving {{ $brand }};</li>
        <li>customer support;</li>
        <li>platform security;</li>
        <li>fraud prevention;</li>
        <li>understanding how our service is used.</li>
    </ul>
    <h4 class="legal-h4">Legal obligations</h4>
    <p>Where we are required to process information to comply with applicable law.</p>
    <h4 class="legal-h4">Consent</h4>
    <p>Where consent is required, including certain marketing communications and non-essential cookies.</p>
    <p>Where we rely on consent, you can withdraw it at any time.</p>

    <h3 class="auth-h3">6. Information entered by landlords and agents</h3>
    <p>Landlords, agents and other {{ $brand }} customers may enter personal information relating to tenants, owners, contractors and other individuals.</p>
    <p>In these circumstances, the customer may be the data controller, while {{ $brand }} may process the information on their behalf as a data processor.</p>
    <p>Customers are responsible for ensuring they have a lawful basis for personal information they upload to {{ $brand }}.</p>

    <h3 class="auth-h3">7. Who we may share information with</h3>
    <p>We may share information with trusted service providers where reasonably necessary to operate {{ $brand }}.</p>
    <p>These may include:</p>
    <ul class="legal-list">
        <li>payment providers such as Stripe;</li>
        <li>cloud-hosting providers;</li>
        <li>email providers;</li>
        <li>communications providers;</li>
        <li>analytics services;</li>
        <li>security providers;</li>
        <li>customer-support services;</li>
        <li>professional advisers;</li>
        <li>accountants and auditors.</li>
    </ul>
    <p>We may also disclose information where required by law, regulation, court order or a lawful request from an appropriate authority.</p>
    <p>We do not sell your personal information.</p>

    <h3 class="auth-h3">8. International data transfers</h3>
    <p>Some technology providers we use may process information outside the United Kingdom.</p>
    <p>Where personal information is transferred internationally, we will take appropriate steps required by applicable data-protection law to protect it.</p>

    <h3 class="auth-h3">9. How long we keep your information</h3>
    <p>We keep personal information only for as long as reasonably necessary for the purpose for which it was collected.</p>
    <p>Retention periods may depend on:</p>
    <ul class="legal-list">
        <li>how long you remain a {{ $brand }} user;</li>
        <li>contractual requirements;</li>
        <li>accounting requirements;</li>
        <li>legal obligations;</li>
        <li>security and fraud-prevention requirements.</li>
    </ul>
    <p>Early-access information may be kept until the information is no longer required for launch communications or you ask us to stop contacting you.</p>

    <h3 class="auth-h3">10. Security</h3>
    <p>We use appropriate technical and organisational measures intended to protect personal information from:</p>
    <ul class="legal-list">
        <li>unauthorised access;</li>
        <li>accidental loss;</li>
        <li>misuse;</li>
        <li>alteration;</li>
        <li>disclosure;</li>
        <li>destruction.</li>
    </ul>
    <p>However, no online service can guarantee complete security.</p>
    <p>You are responsible for keeping your {{ $brand }} login details secure.</p>

    <h3 class="auth-h3">11. Your rights</h3>
    <p>Depending on applicable law and the circumstances, you may have rights including:</p>
    <ul class="legal-list">
        <li>access to your personal information;</li>
        <li>correction of inaccurate information;</li>
        <li>deletion of your information;</li>
        <li>restriction of processing;</li>
        <li>objection to certain processing;</li>
        <li>data portability;</li>
        <li>withdrawal of consent.</li>
    </ul>
    <p>To exercise any of these rights, contact: <a href="mailto:{{ $email }}">{{ $email }}</a></p>
    <p>We may need to confirm your identity before responding.</p>
    <p>Where {{ $brand }} is processing your information on behalf of a landlord or agent, we may refer your request to the relevant customer.</p>

    <h3 class="auth-h3">12. Marketing communications</h3>
    <p>If you register your interest or otherwise agree to receive updates, we may send information relating to:</p>
    <ul class="legal-list">
        <li>{{ $brand }}'s launch;</li>
        <li>early access;</li>
        <li>pricing;</li>
        <li>product updates;</li>
        <li>new features;</li>
        <li>relevant offers.</li>
    </ul>
    <p>You can unsubscribe from marketing emails at any time using the unsubscribe link provided or by contacting us at <a href="mailto:{{ $email }}">{{ $email }}</a>.</p>
    <p>Account and service communications may still be sent where necessary.</p>

    <h3 class="auth-h3">13. Cookies</h3>
    <p>Our website may use cookies and similar technologies.</p>
    <p>Some cookies are necessary for the website and platform to operate.</p>
    <p>Other cookies, including analytics and advertising cookies, should only be used where permitted and, where required, after you have given your consent.</p>
    <p>You can change your cookie preferences through our <button type="button" class="legal-inline-button" data-cookie-settings>cookie controls</button>.</p>
    <p>For more information, please see our <a href="{{ route('cookie.policy') }}">Cookie Policy</a>.</p>

    <h3 class="auth-h3">14. Children's information</h3>
    <p>{{ $brand }} is not intended for children to create independent commercial accounts.</p>
    <p>Where information relating to children is legitimately required as part of a tenancy or property record, the relevant landlord, agent or other customer is responsible for ensuring that information is processed lawfully.</p>

    <h3 class="auth-h3">15. Changes to this Privacy Policy</h3>
    <p>We may update this Privacy Policy as {{ $brand }} develops or where legal requirements change.</p>
    <p>The latest version will be published on our website with the date it was last updated.</p>

    <h3 class="auth-h3">16. Complaints</h3>
    <p>If you have concerns about how we use your personal information, please contact us first at: <a href="mailto:{{ $email }}">{{ $email }}</a></p>
    <p>You also have the right to raise a complaint with the Information Commissioner's Office (ICO) in the United Kingdom.</p>

    <h3 class="auth-h3">17. Contact us</h3>
    <p>For questions about this Privacy Policy or your personal information, contact:</p>
    @include('frontend.legal.company', ['withNumber' => false])

    @include('frontend.legal.links')
@endsection

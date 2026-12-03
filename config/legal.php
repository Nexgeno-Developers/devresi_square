<?php

// The company behind ResiSquare, as shown on the Privacy Policy, Terms, Cookie Policy and the public footer.
return [
    'company_name' => env('LEGAL_COMPANY_NAME', 'RESISQUARE LTD'),
    'company_number' => env('LEGAL_COMPANY_NUMBER', '14713050'),
    'registered_office' => env('LEGAL_REGISTERED_OFFICE', '128 City Road, London, United Kingdom, EC1V 2NX'),
    'email' => env('LEGAL_EMAIL', 'hello@resisquare.co.uk'),
    'brand' => env('LEGAL_BRAND', 'ResiSquare'),

    // Shown as "Last updated" on the three policies. Change it whenever their wording changes.
    'last_updated' => env('LEGAL_LAST_UPDATED', '3 December 2026'),

    // Bump when the cookie categories or wording change, so visitors are asked again.
    'cookie_consent_version' => env('COOKIE_CONSENT_VERSION', '1'),
];

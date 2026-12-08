<?php

return [
    // Pre-release: sign-in and sign-up pages show "Coming soon". Only Super Admins can sign in, at /admin/login.
    'enabled' => (bool) env('PRELAUNCH_MODE', false),

    // Public pricing. Until plans are decided /pricing shows the early-access page; set PRICING_PUBLIC=true to show the plans.
    'pricing_public' => (bool) env('PRICING_PUBLIC', false),

    // Who is emailed each early-access registration, demo request and booked meeting.
    // Both take one address or several separated by commas. Live: hello@ with rai@ in CC.
    'demo_notify_email' => env('DEMO_NOTIFY_EMAIL'),
    'demo_notify_cc' => env('DEMO_NOTIFY_CC'),
];

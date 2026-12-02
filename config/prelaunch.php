<?php

return [
    // Pre-release: sign-in and sign-up pages show "Coming soon". Only Super Admins can sign in, at /admin/login.
    'enabled' => (bool) env('PRELAUNCH_MODE', false),

    // Public pricing. Until plans are decided /pricing shows the early-access page; set PRICING_PUBLIC=true to show the plans.
    'pricing_public' => (bool) env('PRICING_PUBLIC', false),

    // Optional: this address is emailed each new demo request and booked meeting.
    'demo_notify_email' => env('DEMO_NOTIFY_EMAIL'),
];

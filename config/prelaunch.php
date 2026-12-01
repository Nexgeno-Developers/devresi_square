<?php

return [
    // Pre-release: sign-in and sign-up pages show "Coming soon". Only Super Admins can sign in, at /admin/login.
    'enabled' => (bool) env('PRELAUNCH_MODE', false),

    // Optional: this address is emailed each new demo request and booked meeting.
    'demo_notify_email' => env('DEMO_NOTIFY_EMAIL'),
];

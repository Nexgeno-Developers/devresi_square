<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** The public Calendly event used by "Book a demo" (CALENDLY_URL). */
class Calendly
{
    /**
     * The configured event link, or null when it is empty or not a Calendly address.
     * The Content-Security-Policy only allows calendly.com, so nothing else would load.
     */
    public static function url(): ?string
    {
        $url = trim((string) config('services.calendly.url'));

        return str_starts_with($url, 'https://calendly.com/') ? $url : null;
    }

    /** The event link, opened on the visitor's preferred day when they gave one. */
    public static function link(?CarbonInterface $preferred = null): ?string
    {
        $url = self::url();

        if (! $url || ! $preferred || $preferred->lt(today())) {
            return $url;
        }

        return $url.(str_contains($url, '?') ? '&' : '?')
            .http_build_query(['month' => $preferred->format('Y-m'), 'date' => $preferred->format('Y-m-d')]);
    }
}

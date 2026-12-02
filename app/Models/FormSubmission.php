<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FormSubmission extends Model
{
    /** Choices for "Approximate number of properties" on the early-access and Book a demo forms. */
    public const PROPERTY_COUNTS = ['1-3', '4-10', '11-25', '26-50', '51-100', '100+'];

    /** Choices for "I am a..." on the early-access and Book a demo forms. */
    public const ROLES = [
        'landlord' => 'Landlord',
        'independent_agent' => 'Independent agent',
        'letting_agent' => 'Letting agent',
        'property_manager' => 'Property manager',
        'short_stay_host' => 'Short-stay host',
        'other' => 'Other',
    ];

    /** Roles the older Book a demo form sent; still accepted from it. */
    public const LEGACY_ROLES = ['owner', 'freelancing_agent', 'contractor'];

    protected $fillable = [
        'property_count',
        'message',
        'form_type',
        'first_name',
        'last_name',
        'email',
        'phone',
        'user_role',
        'demo_date',
        'demo_time',
        'hear_about',
        'subscribe',
        'attachment',
        'ip',
        'ip_data',
        'ref_url',
        'email_sent',
        'w_countrycode',
        'w_phone',
        'wati_response',
        'meeting_booked_at',
        'calendly_event_uri',
        'calendly_invitee_uri',
    ];

    protected $casts = [
        'subscribe'  => 'boolean',
        'email_sent' => 'boolean',
        'demo_date'  => 'date',
        'demo_time'  => 'datetime:H:i',
        'meeting_booked_at' => 'datetime',
    ];
}

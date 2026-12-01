<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FormSubmission extends Model
{
    /** Choices for "Approximate number of properties" on the Book a demo form. */
    public const PROPERTY_COUNTS = ['1', '2-5', '6-10', '11-25', '26-50', '51-100', '100+'];

    protected $fillable = [
        'property_count',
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

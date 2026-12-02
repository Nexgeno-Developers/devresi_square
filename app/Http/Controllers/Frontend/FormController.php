<?php

namespace App\Http\Controllers\Frontend;

use App\Mail\MailManager;
use App\Models\FormSubmission;
use App\Support\Calendly;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

class FormController
{
    public function show($type)
    {
        // No standalone form pages exist (forms are embedded, e.g. the book-a-demo modal),
        // so an unknown type is a missing page, not a server error.
        abort_unless(is_string($type) && preg_match('/^[a-z0-9_-]+$/i', $type) && view()->exists("forms.$type"), 404);

        return view("forms.$type", ['formType' => $type]);
    }

    /** Public forms that may be submitted. Anything else is a missing page. */
    private const SUBMITTABLE_TYPES = ['book_demo', 'early_access'];

    public const EARLY_ACCESS_THANKS = "Thanks - your interest has been registered. We'll let you know when ResiSquare plans go live.";

    public function submit(Request $request, $type)
    {
        abort_unless(in_array($type, self::SUBMITTABLE_TYPES, true), 404);

        // The dialogs send one "Full name"; it is stored as first and last name.
        if ($request->filled('full_name') && ! $request->filled('first_name')) {
            $parts = preg_split('/\s+/', trim((string) $request->input('full_name')), 2);
            $request->merge(['first_name' => $parts[0], 'last_name' => $parts[1] ?? null]);
        }

        if ($type === 'early_access') {
            return $this->earlyAccess($request);
        }

        $validated = $request->validate([
            'first_name' => 'required|string|max:191',
            'last_name'  => 'nullable|string|max:191',
            'email'      => 'required|email|max:191',
            'phone'      => 'nullable|string|max:20',
            'user_role'  => ['nullable', 'in:'.implode(',', [...array_keys(FormSubmission::ROLES), ...FormSubmission::LEGACY_ROLES])],
            'property_count' => ['nullable', 'in:'.implode(',', FormSubmission::PROPERTY_COUNTS)],
            'demo_date'  => 'nullable|date',
            'demo_time'  => 'nullable',
            'hear_about' => 'nullable|string|max:255',
            'subscribe'  => 'sometimes',
            'attachment' => 'nullable|file|max:2048',
            'ip'         => 'nullable|string',
            'ip_data'    => 'nullable|string',
            'ref_url'    => 'nullable|string',
        ]);

        if ($request->hasFile('attachment')) {
            $validated['attachment'] = $request->file('attachment')->store('form_uploads');
        }

        $validated['form_type'] = $type;
        $validated['subscribe'] = $request->has('subscribe') ? true : false;

        $validated['ip'] = $request->ip();
        // Request headers are not stored: they hold cookies and do not fit the 191-character column.
        unset($validated['ip_data']);
        $validated['ref_url'] = mb_substr((string) $request->headers->get('referer'), 0, 191) ?: null;

        $submission = FormSubmission::create($validated);
        $this->notifyTeam($submission, 'New demo request');

        // Return JSON for AJAX
        if ($request->ajax()) {
            return response()->json(
                ['success' => true, 'message' => 'Form submitted successfully.'] + $this->scheduling($submission)
            );
        }

        return back()->with('success', 'Form submitted successfully!');
    }

    /**
     * Early access (pricing page and the "Get early access" dialog). One lead per email:
     * registering again updates the earlier entry instead of adding another.
     */
    private function earlyAccess(Request $request)
    {
        $validated = $request->validate([
            'first_name' => 'required|string|max:120',
            'last_name' => 'nullable|string|max:120',
            'email' => 'required|email|max:191',
            'phone' => 'nullable|string|max:20',
            'user_role' => ['required', 'in:'.implode(',', array_keys(FormSubmission::ROLES))],
            'property_count' => ['nullable', 'in:'.implode(',', FormSubmission::PROPERTY_COUNTS)],
            'message' => 'nullable|string|max:2000',
        ], [
            'first_name.required' => 'Please enter your full name.',
            'user_role.required' => 'Please tell us which best describes you.',
        ]);

        $email = mb_strtolower(trim($validated['email']));
        $submission = FormSubmission::query()->firstOrNew(['form_type' => 'early_access', 'email' => $email]);
        $isNew = ! $submission->exists;
        $submission->fill([
            ...$validated,
            'email' => $email,
            'ip' => $request->ip(),
            'ref_url' => mb_substr((string) $request->headers->get('referer'), 0, 191) ?: null,
        ])->save();

        $this->notifyTeam($submission, $isNew ? 'New early access registration' : 'Early access registration updated');

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'message' => self::EARLY_ACCESS_THANKS]);
        }

        return redirect()->to(url()->previous().'#early-access')->with('early_access_success', self::EARLY_ACCESS_THANKS);
    }

    /**
     * The visitor picked a time in Calendly. Calendly sends the invite and notifications itself;
     * this only notes against the enquiry that a meeting was booked.
     */
    public function booked(Request $request, FormSubmission $submission)
    {
        $uri = ['required', 'string', 'max:191', 'starts_with:https://api.calendly.com/'];
        $validated = $request->validate(['event_uri' => $uri, 'invitee_uri' => $uri]);

        if (! $submission->meeting_booked_at) {
            $submission->forceFill([
                'meeting_booked_at' => now(),
                'calendly_event_uri' => $validated['event_uri'],
                'calendly_invitee_uri' => $validated['invitee_uri'],
            ])->save();
            $this->notifyTeam($submission, 'Demo meeting booked');
        }

        return response()->json(['success' => true]);
    }

    /** What the browser needs to open Calendly for this enquiry; empty when Calendly is not set up. */
    private function scheduling(FormSubmission $submission): array
    {
        if (! Calendly::url()) {
            return [];
        }

        return ['calendly' => [
            'url' => Calendly::link($submission->demo_date),
            'prefill' => [
                'name' => trim($submission->first_name.' '.$submission->last_name),
                'firstName' => (string) $submission->first_name,
                'lastName' => (string) $submission->last_name,
                'email' => $submission->email,
            ],
            'booked_url' => URL::temporarySignedRoute('form.demo.booked', now()->addHours(2), ['submission' => $submission->id], false),
        ]];
    }

    /** Optional heads-up to the team (DEMO_NOTIFY_EMAIL). A mail problem never loses the enquiry. */
    private function notifyTeam(FormSubmission $submission, string $heading): void
    {
        $to = trim((string) config('prelaunch.demo_notify_email'));
        if ($to === '') {
            return;
        }

        $name = trim($submission->first_name.' '.$submission->last_name);
        $rows = array_filter([
            'Name' => $name,
            'Email' => $submission->email,
            'Phone' => $submission->phone,
            'Type' => $submission->user_role
                ? (FormSubmission::ROLES[$submission->user_role] ?? ucwords(str_replace('_', ' ', $submission->user_role)))
                : null,
            'Properties' => $submission->property_count,
            'Message' => $submission->message,
            'Preferred date' => $submission->demo_date ? rs_date($submission->demo_date) : null,
            'Preferred time' => $submission->demo_time?->format('H:i'),
            'Heard about us' => $submission->hear_about,
        ]);

        try {
            Mail::to($to)->send(new MailManager([
                'subject' => $heading.': '.$name,
                'content' => '<p><strong>'.e($heading).'</strong></p><ul>'
                    .collect($rows)->map(fn ($value, $label) => '<li>'.e($label).': '.e($value).'</li>')->implode('')
                    .'</ul>',
                'reply_to' => $submission->email,
                'reply_name' => $name,
                'attachments' => [],
            ]));
        } catch (\Throwable $exception) {
            Log::error('Demo request notification failed', [
                'form_submission_id' => $submission->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

}

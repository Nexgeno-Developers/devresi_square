<?php

namespace App\Mail;

use App\Models\FormSubmission;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the team (DEMO_NOTIFY_EMAIL) about an early-access registration, a demo request or a booked
 * demo. Replying goes straight to the visitor.
 */
class TeamLeadMail extends Mailable
{
    use Queueable, SerializesModels;

    /** Label, accent colour and the line under the heading for each kind of notice. */
    public const KINDS = [
        'early_access' => ['Early access', '#e85a0c', 'Someone registered for early access.'],
        'early_access_updated' => ['Early access · updated', '#b45309', 'Someone already on the early-access list registered again. Their details are updated.'],
        'book_demo' => ['Demo request', '#0f173a', 'Someone asked for a demo of ResiSquare.'],
        'demo_booked' => ['Demo booked', '#15803d', 'A demo meeting was booked in Calendly.'],
    ];

    public function __construct(public FormSubmission $submission, public string $kind)
    {
    }

    public function name(): string
    {
        return trim($this->submission->first_name.' '.$this->submission->last_name);
    }

    public function heading(): string
    {
        return match ($this->kind) {
            'early_access' => 'New early access registration',
            'early_access_updated' => 'Early access registration updated',
            'demo_booked' => 'Demo meeting booked',
            default => 'New demo request',
        };
    }

    public function build()
    {
        $submission = $this->submission;
        [$label, $accent, $intro] = self::KINDS[$this->kind] ?? self::KINDS['book_demo'];

        $details = array_filter([
            'Phone' => $submission->phone,
            'I am a' => $submission->user_role
                ? (FormSubmission::ROLES[$submission->user_role] ?? ucwords(str_replace('_', ' ', $submission->user_role)))
                : null,
            'Properties' => $submission->property_count,
            'Preferred date' => $submission->demo_date ? rs_date($submission->demo_date) : null,
            'Preferred time' => $submission->demo_time?->format('H:i'),
            'Meeting booked' => $submission->meeting_booked_at
                ? $submission->meeting_booked_at->timezone(config('app.timezone'))->format('j M Y, H:i')
                : null,
            'Heard about us' => $submission->hear_about,
        ], fn ($value) => filled($value));

        // Replies go to the visitor only, not also to the default reply address.
        $visitor = new \Symfony\Component\Mime\Address($submission->email, $this->name());
        $this->withSymfonyMessage(fn (\Symfony\Component\Mime\Email $message) => $message->replyTo($visitor));

        return $this->subject($this->heading().': '.$this->name())
            ->from(config('mail.from.address'), config('mail.from.name'))
            ->replyTo($submission->email, $this->name())
            ->view('emails.team-lead', [
                'heading' => $this->heading(),
                'label' => $label,
                'accent' => $accent,
                'intro' => $intro,
                'name' => $this->name(),
                'details' => $details,
                'note' => $submission->message,
                'email' => $submission->email,
                'received' => now()->timezone(config('app.timezone'))->format('j M Y, H:i'),
                'source' => $submission->ref_url,
                'replySubject' => str_starts_with($this->kind, 'early_access') ? 'Your ResiSquare early access' : 'Your ResiSquare demo',
            ]);
    }
}

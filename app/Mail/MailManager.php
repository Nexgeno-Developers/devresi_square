<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Contracts\Queue\ShouldQueue;

class MailManager  extends Mailable
{
    use Queueable, SerializesModels;
    /**
     * Create a new message instance.
     *
     * @return void
     */
    public $array;

    public function __construct($array)
    {
        $this->array = $array;
    }
    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $mail = $this->view('emails.index')
                    ->from(config('mail.from.address'), config('mail.from.name'))
                    ->subject($this->array['subject'])
                    ->with(['content' => $this->array['content']]);

        if (! empty($this->array['reply_to'])) {
            $mail->replyTo($this->array['reply_to'], $this->array['reply_name'] ?? null);
            // Laravel adds the default reply address too; keep only this email's own.
            $address = new \Symfony\Component\Mime\Address($this->array['reply_to'], (string) ($this->array['reply_name'] ?? ''));
            $mail->withSymfonyMessage(fn (\Symfony\Component\Mime\Email $message) => $message->replyTo($address));
        }

        foreach (($this->array['attachments'] ?? []) as $attachment) {
            if (($attachment['type'] ?? null) === 'data') {
                $mail->attachData(
                    $attachment['data'],
                    $attachment['name'],
                    $attachment['options'] ?? []
                );
            }
        }

        return $mail;
    }
}

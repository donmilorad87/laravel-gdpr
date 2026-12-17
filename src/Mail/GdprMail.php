<?php

namespace BlazingSun\Gdpr\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Every GDPR e-mail of spec §9; $template picks the Markdown view gdpr::mail.{template}:
 * request-verification, request-received, request-new, request-extended, request-closed,
 * overdue-digest, account-deleted, inactive-warning, breach-notification.
 * Data holds plain values only (models may be deleted before a queued mail is sent).
 */
class GdprMail extends Mailable
{
    use Queueable;

    public const TEMPLATES = [
        'request-verification', 'request-received', 'request-new', 'request-extended', 'request-closed',
        'overdue-digest', 'account-deleted', 'inactive-warning', 'breach-notification',
    ];

    public function __construct(public readonly string $template, public readonly string $subjectLine, public readonly array $data = [])
    {
        if (! in_array($template, self::TEMPLATES, true)) {
            throw new \InvalidArgumentException("Unknown GDPR mail template [{$template}].");
        }
    }

    public function envelope(): Envelope
    {
        $address = config('gdpr.mail.from_address');

        return new Envelope(
            from: $address ? new Address($address, config('gdpr.mail.from_name') ?? config('mail.from.name')) : null,
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'gdpr::mail.'.$this->template, with: $this->data + ['siteName' => config('app.name')]);
    }
}

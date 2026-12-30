<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use SensitiveParameter;

/**
 * The one mail of Laradar. Sent by MailService only, because its link must not reach a log.
 */
final class BrandedMail extends Mailable
{
    public function __construct(
        public readonly string $title,
        public readonly string $heading,
        public readonly string $paragraph,
        public readonly string $button,
        #[SensitiveParameter] public readonly string $link,
        public readonly string $note,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.branded');
    }
}

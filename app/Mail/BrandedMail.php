<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use SensitiveParameter;

/**
 * The one mail of Laradar. Sent by MailService only, because its link must not reach a log.
 *
 * Alerts add a list of entries.
 */
final class BrandedMail extends Mailable
{
    /**
     * @param  string|null  $link  where the button leads. Without one there is no button
     * @param  list<array{label: string, text: string, time: string, link: string|null, message: string|null}>  $entries
     * @param  string|null  $more  what is left out of them
     */
    public function __construct(
        public readonly string $title,
        public readonly string $heading,
        public readonly string $paragraph,
        public readonly ?string $button,
        #[SensitiveParameter] public readonly ?string $link,
        public readonly string $note,
        public readonly array $entries = [],
        public readonly ?string $more = null,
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

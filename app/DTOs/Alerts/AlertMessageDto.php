<?php

declare(strict_types=1);

namespace App\DTOs\Alerts;

/**
 * What one message says, whoever gets it.
 */
final readonly class AlertMessageDto
{
    /**
     * @param  string  $subject  names and numbers only, because mail programs and servers show and log it
     * @param  list<array{label: string, text: string, time: string, link: string|null, message: string|null}>  $entries
     * @param  string|null  $more  what is left out of the entries
     * @param  string|null  $link  where the button leads. Without one there is no button
     */
    public function __construct(
        public string $subject,
        public string $heading,
        public string $paragraph,
        public array $entries,
        public ?string $more,
        public ?string $button,
        public ?string $link,
        public string $note,
    ) {}
}

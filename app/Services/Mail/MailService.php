<?php

declare(strict_types=1);

namespace App\Services\Mail;

use App\Mail\BrandedMail;
use Illuminate\Contracts\Mail\Factory;
use Illuminate\Support\Facades\Log;
use SensitiveParameter;
use Throwable;

/**
 * Every mail holds a secret link, so none is sent through a mailer that could write it to the log, and nothing that a
 * mail server answers is logged.
 */
final readonly class MailService
{
    public function __construct(private Factory $mail) {}

    /**
     * Whether mail reaches people. The pages say what to do instead while it does not.
     */
    public function isOn(): bool
    {
        return $this->reachesPeople((string) config('mail.default'), []);
    }

    /**
     * An address on APP_URL. That of the request could be a stranger's, sent in its Host header.
     *
     * @param  array<string, mixed>  $parameters
     */
    public function link(string $route, #[SensitiveParameter] array $parameters = []): string
    {
        return rtrim((string) config('app.url'), '/').route($route, $parameters, absolute: false);
    }

    /**
     * @return bool whether the mail was handed over
     */
    public function send(
        string $to,
        string $subject,
        string $heading,
        string $paragraph,
        string $button,
        #[SensitiveParameter] string $link,
        string $note,
    ): bool {
        if (! $this->isOn()) {
            return false;
        }

        try {
            $this->mail->mailer()->to($to)->send(new BrandedMail($subject, $heading, $paragraph, $button, $link, $note));
        } catch (Throwable $exception) {
            // Its message can quote the recipient.
            Log::error('A mail could not be sent.', ['error' => $exception::class]);

            return false;
        }

        return true;
    }

    /**
     * Goes by the transport, because any mailer may be named anything. A `failover` that ends in `log` would write the
     * whole mail there as soon as the server is away.
     *
     * @param  list<string>  $within  the mailers that led to this one. One within itself could never be built
     */
    private function reachesPeople(string $mailer, array $within): bool
    {
        if (in_array($mailer, $within, true)) {
            return false;
        }

        $config = config("mail.mailers.{$mailer}");
        // Null for a mailer that nobody defined.
        $transport = $config['transport'] ?? null;

        if (in_array($transport, ['failover', 'roundrobin'], true)) {
            $mailers = $config['mailers'] ?? [];

            return $mailers !== []
                && array_all($mailers, fn (string $name): bool => $this->reachesPeople($name, [...$within, $mailer]));
        }

        return ! in_array($transport, [null, 'log', 'array'], true);
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Mail;

use App\DTOs\Alerts\AlertMessageDto;
use App\Enums\DeliveryOutcome;
use App\Mail\BrandedMail;
use Illuminate\Contracts\Mail\Factory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use SensitiveParameter;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Throwable;

/**
 * Mails hold secret links, and those about alerts what happened in an app. So none is sent through a mailer that could write
 * it to the log, and nothing that a mail server answers is logged.
 */
final readonly class MailService
{
    /**
     * How messages of Symfony begin where the server cannot have taken the mail: no connection, no encryption, no login.
     */
    private const array REFUSALS = [
        'Connection could not be established', 'Unable to connect with STARTTLS', 'TLS required', 'Failed to authenticate',
        'Failed to find an authenticator',
    ];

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
     * Sends an alert. Unlike for the others it matters what happened when it fails, because it is tried again.
     */
    public function sendAlert(string $to, AlertMessageDto $message): DeliveryOutcome
    {
        if (! $this->isOn()) {
            return DeliveryOutcome::Refused;
        }

        try {
            $this->mail->mailer()->to($to)->send(new BrandedMail(
                $message->subject, $message->heading, $message->paragraph, $message->button, $message->link, $message->note,
                $message->entries, $message->more,
            ));
        } catch (Throwable $exception) {
            $outcome = $this->isRefusal($exception) ? DeliveryOutcome::Refused : DeliveryOutcome::Uncertain;
            Log::warning('An alert could not be sent. It is tried again later.', ['error' => $exception::class, 'outcome' => $outcome->name]);

            return $outcome;
        }

        return DeliveryOutcome::Sent;
    }

    /**
     * Ends the connection to the mail server, for a process that goes on. Servers close idle ones.
     */
    public function disconnect(): void
    {
        Mail::purge();
    }

    /**
     * Only what is known for certain. An empty answer has the code 0, and so has silence: both can come after the server has
     * taken the mail.
     */
    private function isRefusal(Throwable $exception): bool
    {
        return ($exception instanceof UnexpectedResponseException && $exception->getCode() !== 0)
            || ($exception instanceof TransportExceptionInterface && Str::startsWith($exception->getMessage(), self::REFUSALS));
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

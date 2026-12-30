<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\DTOs\Auth\SendResetLinkDto;
use App\Models\User;
use App\Services\Mail\MailService;
use Illuminate\Auth\Passwords\PasswordBroker;
use SensitiveParameter;

/**
 * Mails a link to the account with this address, if there is one and it got none within the last minute. Call it after
 * the response: neither what it finds nor the time it takes may be seen from outside.
 */
final readonly class SendResetLinkAction
{
    public function __construct(private PasswordBroker $passwords, private MailService $mail) {}

    public function __invoke(SendResetLinkDto $dto): void
    {
        $this->passwords->sendResetLink(
            ['email' => $dto->email],
            function (User $user, #[SensitiveParameter] string $token): void {
                $this->mail->send(
                    to: $user->email,
                    subject: 'Reset your Laradar password',
                    heading: 'Choose a new password',
                    paragraph: "Somebody asked to reset the password of {$user->email}. Use this link to choose a new one.",
                    button: 'Choose a new password',
                    link: $this->mail->link('password.reset', ['token' => $token, 'email' => $user->email]),
                    note: 'The link works once, for 60 minutes. If you did not ask for it, you can ignore this mail.',
                );
            },
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\DTOs\Auth\TwoFactorSetupDto;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;
use SensitiveParameter;

/**
 * Makes a new secret. Two-factor login stays off until ConfirmTwoFactorAction has seen a code of it.
 */
final readonly class StartTwoFactorAction
{
    private const int SECRET_CHARACTERS = 32;

    private const int QR_CODE_PIXELS = 180;

    public function __construct(private Google2FA $google2fa, private StringEncrypter $encrypter) {}

    /**
     * @throws ValidationException if two-factor login is on: the secret in use must not be replaced
     */
    public function __invoke(User $user): TwoFactorSetupDto
    {
        $secret = $this->google2fa->generateSecretKey(self::SECRET_CHARACTERS);

        // Eloquent would first decrypt a secret from an earlier start to compare it, which fails when APP_KEY is lost.
        $isStarted = DB::table('users')->where('id', $user->id)->whereNull('two_factor_confirmed_at')->update([
            'two_factor_secret' => $this->encrypter->encryptString($secret),
            'two_factor_recovery_codes' => null,
            'two_factor_last_step' => null,
            'updated_at' => now(),
        ]);

        if ($isStarted === 0) {
            throw ValidationException::withMessages(['password' => 'Two-factor login is already on.']);
        }

        return new TwoFactorSetupDto($secret, $this->draw($this->google2fa->getQRCodeUrl(config('app.name'), $user->email, $secret)));
    }

    /**
     * Drawn here, so that the secret goes to nobody else.
     */
    private function draw(#[SensitiveParameter] string $text): string
    {
        $renderer = new ImageRenderer(new RendererStyle(self::QR_CODE_PIXELS, margin: 2), new SvgImageBackEnd);

        // Within a page the XML declaration would be wrong.
        return trim((string) preg_replace('/^<\?xml.*?\?>/', '', (new Writer($renderer))->writeString($text)));
    }
}

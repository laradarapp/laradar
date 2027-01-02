<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Environments;

use App\Actions\Alerts\FindRulesAction;
use App\DTOs\Alerts\RuleDto;
use App\Http\Controllers\Controller;
use App\Http\Resources\EnvironmentResource;
use App\Http\Resources\TeamResource;
use App\Models\AlertSetting;
use App\Models\Environment;
use App\Models\User;
use App\Services\Mail\MailService;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\RouteAttributes\Attributes\Get;

#[Middleware('auth')]
#[Authorize('view', 'environment')]
final class ShowEnvironmentSettingsController extends Controller
{
    public function __construct(private readonly FindRulesAction $findRules, private readonly MailService $mail) {}

    #[Get('/environments/{environment}/settings', name: 'environments.settings')]
    public function __invoke(Environment $environment, #[CurrentUser] User $user): Response
    {
        return Inertia::render('Environments/Settings', [
            'team' => new TeamResource($environment->team),
            'environment' => new EnvironmentResource($environment),
            'can_delete' => $user->can('delete', $environment),
            'token' => $environment->readableToken(),
            'rotation' => $environment->token_rotated_at === null ? null : [
                'at' => $environment->token_rotated_at->toJSON(),
                // Null once their account is gone.
                'by' => $environment->tokenRotator?->name,
            ],
            // For the app. Not the host of this request, which a proxy may have changed.
            'server_url' => rtrim(config('app.url'), '/'),
            'alerts' => $this->alerts($environment, $user),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function alerts(Environment $environment, User $user): array
    {
        $setting = AlertSetting::query()->find($environment->id);

        return [
            'is_subscribed' => DB::table('alert_subscriptions')
                ->where(['environment_id' => $environment->id, 'user_id' => $user->id])->exists(),
            'is_mail_on' => $this->mail->isOn(),
            'includes_messages' => $setting->includes_messages ?? false,
            'rules' => array_map(fn (RuleDto $rule): array => [
                'trigger' => $rule->trigger->value,
                'is_on' => $rule->isOn,
                'threshold' => $rule->threshold,
            ], array_values(($this->findRules)($environment->id, $setting?->created_at))),
        ];
    }
}

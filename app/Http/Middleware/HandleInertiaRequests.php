<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Alerts\FindLastCheckAction;
use App\Actions\Alerts\FindOperatorAction;
use App\Actions\Environments\FindLastEventAction;
use App\Actions\Events\DeferFiguresAction;
use App\Actions\Ingest\FindMissingTablesAction;
use App\Http\Resources\EnvironmentResource;
use App\Http\Resources\TeamResource;
use App\Models\Environment;
use App\Services\ClickHouse\ClickHouse;
use App\Services\ClickHouse\EventScope;
use App\Services\Spool\SpoolStatus;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Facades\DB;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class HandleInertiaRequests extends Middleware
{
    private const int BEHIND_AFTER_SECONDS = 300;

    /** Under steady traffic some batch always waits for a moment. One that waits for its tables soon waits for longer. */
    private const int WAITING_AFTER_SECONDS = 30;

    /** Keeps the cost of a page flat when an outage has filled the spool: about 21 ms for each 10,000 files. */
    private const int MOST_COUNTED = 10_000;

    protected $rootView = 'app';

    public function __construct(
        private readonly SpoolStatus $spool,
        private readonly DeferFiguresAction $deferFigures,
        private readonly FindLastEventAction $findLastEvent,
        private readonly FindMissingTablesAction $findMissingTables,
        private readonly FindLastCheckAction $findLastCheck,
        private readonly FindOperatorAction $findOperator,
    ) {}

    /**
     * The browser keeps the props of every visited page, such as ingest tokens. Encrypted, they are unreadable
     * once logging out has discarded the key.
     *
     * Browsers can only encrypt over HTTPS. Over plain HTTP Inertia would throw, and no page would open.
     */
    public function handle(Request $request, Closure $next): Response
    {
        Inertia::encryptHistory($request->isSecure());

        return parent::handle($request, $next);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'user' => fn (): ?array => $request->user()?->only('name', 'email'),
            'switcher' => fn (): ?array => $request->user() === null ? null : $this->switcher($request),
            'pipeline' => fn (): ?array => $request->user() === null ? null : $this->pipelineWarning(),
            'unchecked' => fn (): ?string => $request->user() === null ? null : $this->uncheckedWarning(),
            ...($request->route()?->hasParameter('environment') ? $this->receiving($request) : []),
        ];
    }

    /**
     * When events of the environment were last stored, in a request of its own, so that it holds up neither the page nor
     * its figures.
     *
     * This runs before the policy, and possibly before the environment has been looked up. The read runs only once a page
     * is rendered, which is after both.
     *
     * @return array<string, DeferProp>
     */
    private function receiving(Request $request): array
    {
        return ($this->deferFigures)(
            ['receiving' => fn (): array => [
                'last_event_at' => ($this->findLastEvent)(EventScope::forEnvironment($request->route('environment'))),
            ]],
            'receiving',
        );
    }

    /**
     * What the menus of the rail and the sidebar lead to: the user's teams and, on a page of an environment, those of the same team.
     *
     * @return array{teams: ResourceCollection, environments: ResourceCollection|null}
     */
    private function switcher(Request $request): array
    {
        $environment = $request->route('environment');

        return [
            'teams' => TeamResource::collection($request->user()->teams()->orderBy('name')->orderBy('teams.id')->get()),
            'environments' => $environment instanceof Environment
                ? EnvironmentResource::collection(
                    $environment->team->environments()->orderBy('name')->orderBy('classification')->get(),
                )
                : null,
        ];
    }

    /**
     * What waits for longer than usual may wait for its tables. Whether any are missing is a question to ClickHouse, so it
     * is asked in a request of its own, after the page.
     *
     * @return array{behind: string|null, quarantined: int, isFull: bool, missing: DeferProp}|null null when nothing waits for long or is in quarantine
     */
    private function pipelineWarning(): ?array
    {
        try {
            $status = $this->spool->read(self::MOST_COUNTED);
        } catch (Throwable $exception) {
            // A warning must never break the page it is shown on. laradar:status says what is wrong.
            report($exception);

            return null;
        }

        if ($status->oldestAgeSeconds <= self::WAITING_AFTER_SECONDS && $status->quarantined === 0) {
            return null;
        }

        return [
            'behind' => $status->oldestAgeSeconds > self::BEHIND_AFTER_SECONDS ? $status->oldestAge : null,
            'quarantined' => $status->quarantined,
            'isFull' => $status->isFull === true,
            ...($this->deferFigures)(['missing' => fn (): array => ($this->findMissingTables)(ClickHouse::ASIDE_SECONDS)], 'pipeline'),
        ];
    }

    /**
     * Whoever relies on alerts has to know when nobody looks. Everybody else need not run the process that does.
     *
     * @return string|null when alerts were last checked, in words, or null when there is nothing to say
     */
    private function uncheckedWarning(): ?string
    {
        try {
            $check = ($this->findLastCheck)();

            if (! $check->isOverdue) {
                return null;
            }

            $isNeeded = ($this->findOperator)() !== null || DB::table('alert_subscriptions')->exists();

            return $isNeeded ? $check->age : null;
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Spool\SpoolStatus;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class HandleInertiaRequests extends Middleware
{
    private const int BEHIND_AFTER_SECONDS = 300;

    /** Keeps the cost of a page flat when an outage has filled the spool: about 21 ms for each 10,000 files. */
    private const int MOST_COUNTED = 10_000;

    protected $rootView = 'app';

    public function __construct(private readonly SpoolStatus $spool) {}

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
            'user' => fn (): ?array => $request->user()?->only('name'),
            'pipeline' => fn (): ?array => $request->user() === null ? null : $this->pipelineWarning(),
        ];
    }

    /**
     * @return array{behind: string|null, quarantined: int}|null null when there is nothing to warn about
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

        $behind = $status->oldestAgeSeconds > self::BEHIND_AFTER_SECONDS ? $status->oldestAge : null;

        return $behind === null && $status->quarantined === 0
            ? null
            : ['behind' => $behind, 'quarantined' => $status->quarantined];
    }
}

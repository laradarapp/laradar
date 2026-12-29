<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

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
        ];
    }
}

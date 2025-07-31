<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Environment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'route' => Route::currentRouteName(),
            'app' => [
                'url' => config('app.url'),
            ],
            'auth' => [
                'user' => $request->user(),
                'environments' => auth()->user() !== null
                    ? Environment::get(['id', 'name', 'classification'])->toArray()
                    : [],
            ],

            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'successDescription' => fn () => $request->session()->get('successDescription'),
                'error' => fn () => $request->session()->get('error'),
                'errorDescription' => fn () => $request->session()->get('errorDescription'),
                'warning' => fn () => $request->session()->get('warning'),
                'warningDescription' => fn () => $request->session()->get('warningDescription'),
                'info' => fn () => $request->session()->get('info'),
                'infoDescription' => fn () => $request->session()->get('infoDescription'),
            ],
        ];
    }
}

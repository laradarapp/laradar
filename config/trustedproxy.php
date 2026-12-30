<?php

declare(strict_types=1);

return [
    // Laravel's TrustProxies middleware reads this. Addresses and ranges, separated by commas, of the proxies whose
    // X-Forwarded headers are believed. Nobody by default: whoever is trusted chooses the address by which attempts are
    // limited, and whether a request counts as HTTPS. An empty text would become a list with one empty address.
    'proxies' => env('LARADAR_TRUSTED_PROXIES') ?: null,
];

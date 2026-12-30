<?php

declare(strict_types=1);

$proxies = array_filter(array_map(trim(...), explode(',', (string) env('LARADAR_TRUSTED_PROXIES'))));

// To Laravel these three mean whoever connects.
$named = array_diff($proxies, ['*', '**', 'REMOTE_ADDR']);

if ($named !== $proxies) {
    // The configuration is read before there is a log. This is written each time it is loaded,
    // which is twice when a container starts for the first time.
    error_log('LARADAR_TRUSTED_PROXIES must name addresses or ranges. "*", "**" and "REMOTE_ADDR" are ignored.');
}

return [
    // Laravel's TrustProxies middleware reads this. Addresses and ranges, separated by commas, of the proxies whose
    // X-Forwarded headers are believed. Nobody by default: whoever is trusted chooses the address by which attempts are
    // limited, and whether a request counts as HTTPS.
    'proxies' => array_values($named) ?: null,
];

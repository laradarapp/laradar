<?php

declare(strict_types=1);

return [
    /*
     * Laravel's own default is `log`, which would write reset and invitation links into the log file. `array` sends
     * nothing. See MailService for when mail counts as off.
     */
    'default' => env('MAIL_MAILER', 'array'),

    'mailers' => [
        // Without a `url`, because its scheme would replace the transport.
        'smtp' => [
            'transport' => 'smtp',
            // Empty to use TLS when the server offers it, `smtps` to insist on it.
            'scheme' => env('MAIL_SCHEME'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 587),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            // Seconds. Invitations are sent while somebody waits for the page.
            'timeout' => 10,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],
    ],

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'laradar@example.com'),
        'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Laradar')),
    ],
];

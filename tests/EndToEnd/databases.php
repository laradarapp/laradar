<?php

declare(strict_types=1);

/*
 * Throwaway databases on this machine's own PostgreSQL and ClickHouse, for the scripts in tests/EndToEnd and
 * tests/Load. The servers and credentials are those of the server's .env file, as for the test suite.
 *
 *   php databases.php address <postgres|clickhouse>   prints host:port
 *   php databases.php create <name>                   on both servers, empty
 *   php databases.php query <name> <sql>              asks ClickHouse, and prints tab-separated values
 *   php databases.php drop <name>                     on both servers
 *   php databases.php laravel <name>                  prints a PHP file with the PostgreSQL connection for Laravel
 *
 * It refuses any name that is not one of those scripts' own, because other projects share these servers.
 */

require __DIR__.'/../../vendor/autoload.php';

$settings = [
    'DB_HOST' => '127.0.0.1', 'DB_PORT' => '5432', 'DB_USERNAME' => 'postgres', 'DB_PASSWORD' => '',
    'CLICKHOUSE_HOST' => '127.0.0.1', 'CLICKHOUSE_PORT' => '8123', 'CLICKHOUSE_USERNAME' => 'default', 'CLICKHOUSE_PASSWORD' => '',
    ...array_filter(
        Dotenv\Dotenv::parse((string) file_get_contents(__DIR__.'/../../.env')),
        fn (?string $value): bool => $value !== null,
    ),
];

$fail = function (string $message): never {
    fwrite(STDERR, "{$message}\n");
    exit(1);
};

$postgres = fn (string $sql): int|false => (new PDO(
    "pgsql:host={$settings['DB_HOST']};port={$settings['DB_PORT']};dbname=postgres",
    $settings['DB_USERNAME'],
    $settings['DB_PASSWORD'],
))->exec($sql);

$clickHouse = function (string $sql, string $database = 'default') use ($settings): string {
    $request = curl_init("http://{$settings['CLICKHOUSE_HOST']}:{$settings['CLICKHOUSE_PORT']}/?database={$database}");
    curl_setopt_array($request, [
        CURLOPT_POSTFIELDS => $sql,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_HTTPHEADER => [
            "X-ClickHouse-User: {$settings['CLICKHOUSE_USERNAME']}",
            "X-ClickHouse-Key: {$settings['CLICKHOUSE_PASSWORD']}",
        ],
    ]);
    $answer = curl_exec($request);

    if ($answer === false || curl_getinfo($request, CURLINFO_RESPONSE_CODE) !== 200) {
        throw new RuntimeException('ClickHouse: '.($answer ?: curl_error($request)));
    }

    return $answer;
};

[, $command, $name] = [...$argv, '', ''];

if ($command === 'address') {
    echo match ($name) {
        'postgres' => "{$settings['DB_HOST']}:{$settings['DB_PORT']}\n",
        'clickhouse' => "{$settings['CLICKHOUSE_HOST']}:{$settings['CLICKHOUSE_PORT']}\n",
        default => $fail("Unknown server \"{$name}\"."),
    };
    exit;
}

if (preg_match('/^laradar_(e2e|load)_[a-z0-9_]+$/D', $name) !== 1) {
    $fail("Refusing the database \"{$name}\": its name must start with laradar_e2e_ or laradar_load_.");
}

// Fails when either exists, and leaves nothing of its own behind then, so a run never drops what is not its own.
$create = function () use ($name, $postgres, $clickHouse): void {
    $postgres("CREATE DATABASE {$name}");

    try {
        $clickHouse("CREATE DATABASE {$name}");
    } catch (RuntimeException $exception) {
        $postgres("DROP DATABASE {$name}");

        throw $exception;
    }
};

// Tries both, whatever happens to the first.
$drop = function () use ($name, $postgres, $clickHouse, $fail): void {
    $failures = [];

    foreach ([
        fn () => $clickHouse("DROP DATABASE IF EXISTS {$name} SYNC"),
        fn () => $postgres("DROP DATABASE IF EXISTS {$name} WITH (FORCE)"),
    ] as $statement) {
        try {
            $statement();
        } catch (PDOException|RuntimeException $exception) {
            $failures[] = $exception->getMessage();
        }
    }

    if ($failures !== []) {
        $fail(implode("\n", $failures));
    }
};

try {
    match ($command) {
        'create' => $create(),
        'query' => print $clickHouse($argv[3] ?? '', $name),
        'drop' => $drop(),
        'laravel' => print '<?php return '.var_export([
            'driver' => 'pgsql',
            'host' => $settings['DB_HOST'],
            'port' => $settings['DB_PORT'],
            'database' => $name,
            'username' => $settings['DB_USERNAME'],
            'password' => $settings['DB_PASSWORD'],
        ], true).";\n",
        default => $fail("Unknown command \"{$command}\"."),
    };
} catch (PDOException|RuntimeException $exception) {
    $fail($exception->getMessage());
}

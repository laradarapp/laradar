<?php

declare(strict_types=1);

/*
 * What can be read off the files of the release without running a container. compose.yaml is read as text, because no
 * package here parses YAML.
 */

beforeEach(function (): void {
    $this->compose = file_get_contents(base_path('compose.yaml'));
    // With what follows the name: ":?" and a text, or ":-" and the default.
    preg_match_all('/\$\{([A-Z_]+)([^}]*)\}/', $this->compose, $matches);
    $this->uses = $matches;
    $this->used = array_combine($matches[1], $matches[2]);

    preg_match_all('/^(# )?([A-Z_]+)=(.*)$/m', file_get_contents(base_path('compose.env.example')), $matches, PREG_SET_ORDER);
    $this->offered = $matches;
});

it('names the published image and files of one version', function (): void {
    preg_match_all('/^  image: (.+)$/m', $this->compose, $images);
    preg_match_all('/^(?:VERSION|RELEASE)=.*$/m', file_get_contents(base_path('GUIDE.md')), $guide);

    expect($images[1])->toHaveCount(1)
        ->and($images[1][0])->toMatch('~^ghcr\.io/laradarapp/laradar:\d+\.\d+\.\d+$~')
        ->and($guide[0])->toBe([
            'VERSION='.explode(':', $images[1][0])[1],
            'RELEASE="https://raw.githubusercontent.com/laradarapp/laradar/v$VERSION"',
        ]);
});

it('describes the image as Laradar and not as its base image', function (): void {
    preg_match_all('/org\.opencontainers\.image\.([a-z]+)="([^"]*)"/', file_get_contents(base_path('Dockerfile')), $matches);
    $labels = array_combine($matches[1], $matches[2]);
    $package = json_decode(file_get_contents(base_path('composer.json')), true);

    // All that the base image sets. One that is missing here would keep its value from there.
    expect(array_keys($labels))->toEqualCanonicalizing(
        ['title', 'description', 'licenses', 'source', 'url', 'vendor', 'version', 'revision', 'created'],
    )
        ->and($labels['description'])->toBe($package['description'])
        ->and($labels['licenses'])->toBe($package['license'])
        ->and($labels['source'])->toBe('https://github.com/laradarapp/laradar')
        ->and($labels['version'])->toBe('${LARADAR_VERSION}')
        ->and(file_get_contents(base_path('.github/workflows/release.yml')))
        ->toContain('--build-arg "LARADAR_VERSION=${GITHUB_REF_NAME#v}"');
});

it('lets the web server pass on the largest batch', function (): void {
    preg_match('/^\s*max_size (\d+)([A-Za-z]*)$/m', file_get_contents(base_path('Caddyfile')), $size);

    // As Caddy reads them: MB is a million bytes, which would refuse batches that Laradar accepts.
    $units = ['' => 1, 'KB' => 1_000, 'MB' => 1_000 ** 2, 'KiB' => 1_024, 'MiB' => 1_024 ** 2];

    expect($size)->toHaveCount(3)
        ->and((int) $size[1] * $units[$size[2]])->toBeGreaterThanOrEqual(9 * 1_024 ** 2);
});

it('ends a request that does not arrive before PHP gives up on it', function (): void {
    $caddyfile = file_get_contents(base_path('Caddyfile'));
    preg_match('/^\s*read_body (\d+)s$/m', $caddyfile, $arrival);
    $php = parse_ini_file(base_path('docker-php.ini'));

    // The rate ends slow and silent clients, those that wait for a thread included. The other is the longest that anything
    // may take to arrive, and PHP needs its usual 30 seconds on top of it.
    expect($caddyfile)->toMatch('/^\ttimeouts \{\n\t\tread_timeout 30s 16384\n\t\}$/m')
        ->and($arrival)->toHaveCount(2)
        ->and((int) $php['max_execution_time'])->toBe((int) $arrival[1] + 30);
});

it('offers HTTP/3 only if its port is published', function (): void {
    expect(file_get_contents(base_path('Caddyfile')))->toMatch('/^\s*protocols h1 h2$/m')
        ->and($this->compose)->not->toContain('/udp');
});

it('keeps addresses out of the logs of the web server', function (): void {
    $lines = array_map(trim(...), file(base_path('Caddyfile')));

    // One "log" with this in it. Any other would be an access log.
    expect($lines)->toContain('request>uri delete', 'request>headers delete')
        ->and(preg_grep('/^log\b/', $lines))->toHaveCount(1);
});

it('leaves everything in the build that the Dockerfile copies', function (): void {
    $ignored = array_filter(
        file(base_path('.dockerignore'), FILE_IGNORE_NEW_LINES),
        fn (string $line): bool => $line !== '' && ! str_starts_with($line, '#'),
    );
    preg_match_all('/^COPY (?!--from)(.+) \S+$/m', file_get_contents(base_path('Dockerfile')), $copies);
    $sources = array_map(fn (string $source): string => rtrim($source, '/'), explode(' ', implode(' ', $copies[1])));

    expect($sources)->toContain('.', 'Caddyfile', 'composer.lock', 'resources')
        // Exceptions would need more than the comparison below.
        ->and(preg_grep('/^!/', $ignored))->toBe([]);

    foreach ($sources as $source) {
        expect(file_exists(base_path($source)))->toBeTrue($source);

        foreach ($ignored as $pattern) {
            expect(fnmatch(str_replace('**/', '', $pattern), $source))->toBeFalse("{$source} is excluded by {$pattern}");
        }
    }
});

it('offers exactly the settings that the Compose file reads, each with its default', function (): void {
    $required = [];
    $optional = [];

    foreach ($this->offered as [, $comment, $name, $value]) {
        if ($comment === '') {
            $required[$name] = $value;
        } else {
            $optional[$name] = ":-{$value}";
        }
    }

    $isRequired = fn (string $use): bool => str_starts_with($use, ':?');

    expect($required)->toEqual(array_fill_keys(['APP_KEY', 'APP_URL', 'LARADAR_ADDRESS', 'DB_PASSWORD', 'CLICKHOUSE_PASSWORD'], ''))
        ->and(array_keys($required))->toEqualCanonicalizing(array_keys(array_filter($this->used, $isRequired)))
        // With neither ":?" nor ":-", a line that is missing would become an empty text, which Laradar refuses.
        ->and($optional)->toEqual(array_filter($this->used, fn (string $use): bool => ! $isRequired($use)));
});

it('has the same defaults as the application', function (): void {
    $settings = require config_path('laradar.php');

    expect($this->used['LARADAR_RETENTION_DAYS'])->toBe(":-{$settings['retention_days']}")
        ->and($this->used['LARADAR_SPOOL_MIN_FREE_BYTES'])->toBe(":-{$settings['spool']['min_free_bytes']}")
        ->and($this->used['LARADAR_OPERATOR_EMAIL'])->toBe(":-{$settings['operator_email']}");
});

it('forgets exactly the migrations of ClickHouse when it is restored empty', function (): void {
    // The guide's pattern for PostgreSQL means the same here, as it is nothing but words and bars.
    preg_match_all("/WHERE migration ~ '([^']+)'/", file_get_contents(base_path('GUIDE.md')), $patterns);

    // With Docker and without.
    expect($patterns[1])->toHaveCount(2)
        ->and(array_unique($patterns[1]))->toHaveCount(1)
        ->and($patterns[1][0])->toMatch('/^[a-z_|]+$/');

    foreach (glob(database_path('migrations/*.php')) as $file) {
        $name = basename($file, '.php');
        $content = file_get_contents($file);
        $isClickHouse = str_contains($content, 'ClickHouse::class');

        // Every migration is of one of the two, or this comparison says nothing about it.
        expect($isClickHouse)->not->toBe(str_contains($content, 'Schema::'), $name)
            ->and(preg_match("/{$patterns[1][0]}/", $name) === 1)->toBe($isClickHouse, $name);
    }
});

it('limits the logs of every service', function (): void {
    // Each image stands beside its own limit. The three services of Laradar share theirs.
    expect(preg_match_all('/^ +image: .+$/m', $this->compose))->toBe(3)
        ->and(preg_match_all('/^( +)image: .+\n\1logging: \*logging$/m', $this->compose))->toBe(3);
});

it('lets no container gain rights, and the web server open its ports all the same', function (): void {
    // Beside each image, as with the logs.
    expect($this->compose)->toMatch('/^x-security: &security\n  - no-new-privileges:true$/m')
        ->and(preg_match_all('/^( +)image: .+\n\1logging: \*logging\n\1security_opt: \*security$/m', $this->compose))->toBe(3)
        // A service with one of its own would lose the shared one.
        ->and(substr_count($this->compose, 'security_opt:'))->toBe(3);

    preg_match('/^  app:\n(.*?)\n\n/ms', $this->compose, $app);

    // Without it the web server of the image may not open port 80 under that option, and ends at once.
    expect($app[1])->toStartWith('    <<: *laradar')
        ->and($app[1])->toMatch('/^    sysctls:\n      net\.ipv4\.ip_unprivileged_port_start: 0$/m');
});

it('runs the notifier as the drainer, with time to finish a mail', function (): void {
    preg_match_all('/^  (drain|notify):\n(.*?)\n\n/ms', $this->compose, $services);
    [$drain, $notify] = array_map(
        fn (string $service): array => array_values(preg_grep('/^ *#/', explode("\n", $service), PREG_GREP_INVERT)),
        $services[2],
    );

    expect($services[1])->toBe(['drain', 'notify'])
        ->and($notify)->toBe([
            $drain[0],
            '    command: ["php", "artisan", "laradar:notify"]',
            '    stop_grace_period: 30s',
            ...array_slice($drain, 2),
        ])
        ->and($drain[0])->toBe('    <<: *laradar');
});

it('reads a setting in the same way wherever it is used', function (): void {
    [$uses, $names] = $this->uses;

    // Two defaults for the spool would give two of the processes a spool each.
    expect(array_count_values($names)['LARADAR_SPOOL_VOLUME'])->toBe(3)
        ->and(array_unique($uses))->toHaveCount(count(array_unique($names)));
});

it('does not take the set-up of ClickHouse for its start', function (): void {
    preg_match('/^  clickhouse:\n.*?^      test: ([^\n]+)$/ms', $this->compose, $check);

    // Its image has no other program, so a check with curl, wget or a shell would never succeed.
    expect(json_decode($check[1]))->toContain('--host=clickhouse', '--database=laradar')
        ->and(json_decode($check[1])[1])->toBe('clickhouse-client');
});

it('tells visitors over IPv6 apart', function (): void {
    // Otherwise Docker gives them all the address of its gateway, and one of them can use up the attempts of everybody.
    expect($this->compose)->toMatch('/^networks:\n  default:\n(?:    #.*\n)*    enable_ipv6: true$/m');
});

it('gives Laradar only variables that are read', function (): void {
    preg_match('/^x-laradar:.*?^  environment:\n(.*?)\n\n/ms', $this->compose, $block);
    preg_match_all('/^    ([A-Z_]+):/m', $block[1], $names);

    $configuration = implode('', array_map(file_get_contents(...), [
        ...glob(config_path('*.php')),
        ...glob(base_path('vendor/laravel/framework/config/*.php')),
    ]));
    preg_match_all("/env\(\s*'([A-Z_]+)'/", $configuration, $read);

    expect($names[1])->toContain('APP_KEY', 'LARADAR_SPOOL_PATH')
        // The Caddyfile reads this one.
        ->and(array_values(array_diff($names[1], $read[1])))->toBe(['LARADAR_ADDRESS'])
        ->and(file_get_contents(base_path('Caddyfile')))->toContain('{$LARADAR_ADDRESS}');
});

it('gives an install without Docker what the image has', function (): void {
    preg_match('/^## Without Docker$.*?(?=^## )/ms', file_get_contents(base_path('GUIDE.md')), $section);
    // Blocks inside a list are indented.
    $guide = preg_replace('/^ {2,3}/m', '', $section[0]);
    $image = parse_ini_file(base_path('docker-php.ini'));
    $package = json_decode(file_get_contents(base_path('composer.json')), true);

    preg_match('/^php_admin_flag\[enable_post_data_reading\] = (\w+)$/m', $guide, $reading);
    preg_match_all('/^php_admin_value\[(\w+)\] = (\w+)$/m', $guide, $values);

    expect(filter_var($reading[1], FILTER_VALIDATE_BOOL))->toBe(filter_var($image['enable_post_data_reading'], FILTER_VALIDATE_BOOL))
        // Every setting of the image but the time limit, which means something else under PHP-FPM.
        ->and(array_combine($values[1], $values[2]))->toBe(array_diff_key($image, ['enable_post_data_reading' => 1, 'max_execution_time' => 1]))
        // nginx counts in units of 1,024, so its "m" is a MiB.
        ->and(preg_match('/^ *client_max_body_size (\d+)m;$/m', $guide, $size))->toBe(1)
        ->and((int) $size[1])->toBeGreaterThanOrEqual((int) $image['post_max_size']);

    preg_match('~clickhouse/clickhouse-server:(\S+)~', $this->compose, $clickHouse);
    preg_match('~image: postgres:(\d+)~', $this->compose, $postgres);

    expect($guide)->toContain("\nCLICKHOUSE={$clickHouse[1]}\n", "apt-get install -y postgresql-{$postgres[1]}\n")
        // Of the other extensions, zlib and pcntl are part of php8.4-cli and php8.4-fpm.
        ->and(array_keys($package['require']))->toContain('ext-intl', 'ext-pdo_pgsql')
        ->and($guide)->toContain('php8.4-fpm', 'php8.4-intl', 'php8.4-pgsql');

    // The same limits for slow clients in both files of Caddy, which would differ only by mistake.
    $caddyfile = file_get_contents(base_path('Caddyfile'));

    foreach (['/^\s*max_size \S+$/m', '/^\s*read_timeout .+$/m', '/^\s*read_body \S+$/m', '/^\s*request>\w+ delete$/m'] as $line) {
        preg_match_all($line, $caddyfile, $inImage);
        preg_match_all($line, $guide, $inGuide);

        expect($inImage[0])->not->toBe([])
            ->and(array_map(trim(...), $inGuide[0]))->toBe(array_map(trim(...), $inImage[0]));
    }
});

it('runs the drainer and the notifier without Docker as the image does', function (string $command): void {
    $guide = file_get_contents(base_path('GUIDE.md'));

    // It ends with 0 every hour, so "unexpected" and "on-failure" would leave it stopped.
    expect($guide)->toMatch('/^command=php \S+artisan '.$command.'\n(?:.+\n)*numprocs=1\n(?:.+\n)*autorestart=true$/m')
        ->and($guide)->toMatch('/^ExecStart=\S+ \S+artisan '.$command.'\nRestart=always$/m')
        ->and($this->compose)->toContain('"'.$command.'"]');
})->with(['laradar:drain', 'laradar:notify']);

it('gives an install without Docker only variables that are read', function (): void {
    preg_match('/cat >\.env <<ENV\n(.*?)\n *ENV$/ms', file_get_contents(base_path('GUIDE.md')), $block);
    preg_match_all('/^ *([A-Z_]+)=/m', $block[1], $names);
    $compose = file_get_contents(base_path('compose.yaml'));

    expect($names[1])->toContain('APP_KEY', 'LARADAR_SPOOL_PATH');

    // The image gets the same ones, and the test of its variables knows which are read.
    foreach ($names[1] as $name) {
        expect($compose)->toMatch("/^    {$name}:/m", $name);
    }
});

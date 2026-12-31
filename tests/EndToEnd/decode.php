<?php

declare(strict_types=1);

/*
 * Fails unless another release of Laradar would store every one of some records. Only decoding can differ, because ingest
 * never reads a batch.
 *
 *   php decode.php <directory with the app/ of that release> <file with one record on each line>
 */

use App\DTOs\Events\UnreadableRecordException;
use App\Services\Spool\RecordDecoder;

[, $release, $file] = $argv;

// Not Composer's, which would load the classes of this release. The decoder needs nothing else.
spl_autoload_register(function (string $class) use ($release): void {
    $path = $release.'/app/'.str_replace(['App\\', '\\'], ['', '/'], $class).'.php';

    if (is_file($path)) {
        require $path;
    }
});

$decoder = new RecordDecoder;
$types = [];

foreach (file($file, FILE_IGNORE_NEW_LINES) as $number => $line) {
    try {
        $row = $decoder->decode($line, '00000000-0000-4000-8000-000000000000', (int) (microtime(true) * 1_000_000))?->toRow();
    } catch (UnreadableRecordException $exception) {
        fwrite(STDERR, 'Line '.($number + 1).": {$exception->getMessage()}\n");
        exit(1);
    }

    if ($row === null) {
        fwrite(STDERR, 'Line '.($number + 1)." would not be stored.\n");
        exit(1);
    }

    $types[json_decode($line, true)['type']] = true;
}

echo count($types), "\n";

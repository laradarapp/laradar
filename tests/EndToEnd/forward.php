<?php

declare(strict_types=1);

/*
 * Forwards a local port to a server, so that a script can make that server unreachable for Laradar alone:
 *
 *   php forward.php <port> <host:port>   until it is killed, which also drops every open connection
 *   php forward.php <port> hold          accepts connections but never answers, like a server that hangs
 */

const BYTES = 65_536;

[, $port, $target] = $argv;

$server = stream_socket_server("tcp://127.0.0.1:{$port}") ?: exit(1);
$held = [];

/** @var array<int, array{from: resource, to: int, waiting: string, ended: bool}> $sides both ends of each connection */
$sides = [];

while (true) {
    // An end is not read while the other one still has to take what it sent before.
    $read = [$server, ...array_column(array_filter(
        $sides,
        fn (array $side): bool => ! $side['ended'] && $side['waiting'] === '',
    ), 'from')];
    $write = [];

    foreach ($sides as $side) {
        if ($side['waiting'] !== '') {
            $write[] = $sides[$side['to']]['from'];
        }
    }

    $except = null;
    stream_select($read, $write, $except, null);

    foreach ($read as $socket) {
        if ($socket === $server) {
            $client = @stream_socket_accept($server, 0);

            if ($client === false) {
                continue;
            }

            if ($target === 'hold') {
                $held[] = $client;

                continue;
            }

            $upstream = @stream_socket_client("tcp://{$target}", timeout: 3);

            if ($upstream === false) {
                fclose($client);

                continue;
            }

            foreach ([[$client, $upstream], [$upstream, $client]] as [$from, $to]) {
                stream_set_blocking($from, false);
                stream_set_read_buffer($from, 0);
                $sides[(int) $from] = ['from' => $from, 'to' => (int) $to, 'waiting' => '', 'ended' => false];
            }

            continue;
        }

        $id = (int) $socket;
        $bytes = @fread($socket, BYTES);

        if (is_string($bytes) && $bytes !== '') {
            $sides[$id]['waiting'] = $bytes;
        } elseif ($bytes === false || feof($socket)) {
            $sides[$id]['ended'] = true;
            @stream_socket_shutdown($sides[$sides[$id]['to']]['from'], STREAM_SHUT_WR);
        }
    }

    foreach ($write as $socket) {
        $id = (int) $socket;
        $sender = $sides[$id]['to'];
        $sent = @fwrite($socket, $sides[$sender]['waiting']);

        if ($sent === false) {
            // The receiver is gone, so neither end has anything left to say.
            foreach ([$id, $sender] as $end) {
                $sides[$end]['ended'] = true;
                $sides[$end]['waiting'] = '';
            }
        } else {
            $sides[$sender]['waiting'] = substr($sides[$sender]['waiting'], $sent);
        }
    }

    foreach (array_keys($sides) as $id) {
        if (! isset($sides[$id])) {
            continue;
        }

        $pair = [$id, $sides[$id]['to']];

        if (array_all($pair, fn (int $end): bool => $sides[$end]['ended'] && $sides[$end]['waiting'] === '')) {
            foreach ($pair as $end) {
                fclose($sides[$end]['from']);
                unset($sides[$end]);
            }
        }
    }
}

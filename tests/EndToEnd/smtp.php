<?php

declare(strict_types=1);

/*
 * A mail server for tests: php smtp.php <port, or 0 for a free one> <directory> [mode]
 *
 * Prints its port and runs until it is killed. Each mail it takes becomes a file in the directory. The modes:
 * accept; refuse: says no to every recipient; drop: takes the mail and closes the connection without an answer;
 * late: takes it and answers after three seconds.
 */

[, $port, $directory] = $argv;
$mode = $argv[3] ?? 'accept';
$server = stream_socket_server("tcp://127.0.0.1:{$port}") ?: exit(1);
echo parse_url('tcp://'.stream_socket_get_name($server, false), PHP_URL_PORT), "\n";

while (true) {
    $client = @stream_socket_accept($server, -1);

    if ($client === false) {
        continue;
    }

    fwrite($client, "220 test\r\n");

    while (($line = fgets($client)) !== false) {
        $command = strtoupper(substr(trim($line), 0, 4));

        if ($command === 'DATA') {
            fwrite($client, "354 go on\r\n");
            $mail = '';

            while (($line = fgets($client)) !== false && $line !== ".\r\n") {
                $mail .= $line;
            }

            file_put_contents("{$directory}/".hrtime(true).'.eml', $mail);

            if ($mode === 'drop') {
                break;
            }

            if ($mode === 'late') {
                sleep(3);
            }
        }

        if ($command === 'RCPT' && $mode === 'refuse') {
            fwrite($client, "550 nobody here\r\n");
        } else {
            fwrite($client, $command === 'QUIT' ? "221 bye\r\n" : "250 ok\r\n");
        }

        if ($command === 'QUIT') {
            break;
        }
    }

    fclose($client);
}

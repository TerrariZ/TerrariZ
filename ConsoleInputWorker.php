<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| TerrariZ asynchronous console input worker
|--------------------------------------------------------------------------
|
| Started automatically by ConsoleManager. This process reads terminal
| input, but never creates a Server or executes commands.
|
*/

$token = $argv[1] ?? '';

if (preg_match('/^[a-f0-9]{32}$/D', $token) !== 1) {
    fwrite(STDERR, "[CONSOLE] Invalid input worker session.\n");
    exit(1);
}

$directory = __DIR__ . '/.terrariz-console';
$activeFile = $directory . '/active';
$queue = $directory . '/commands-' . $token . '.txt';

if (@file_get_contents($activeFile) !== $token || !is_file($queue)) {
    fwrite(STDERR, "[CONSOLE] Input worker session is no longer active.\n");
    exit(1);
}

while (($line = fgets(STDIN)) !== false) {
    // fgets blocks only this child process, not the game server.
    // Do not send commands to a new server if the old one has stopped.
    if (@file_get_contents($activeFile) !== $token) {
        break;
    }

    $line = trim($line);

    if ($line === '') {
        continue;
    }

    if (
        strlen($line) > 1024
        || preg_match('/[\x00-\x1F\x7F]/', $line) !== 0
    ) {
        fwrite(STDERR, "[CONSOLE] Invalid command.\n");
        continue;
    }

    // Open only an existing queue: never recreate one that the server
    // has removed during shutdown.
    $file = @fopen($queue, 'r+b');

    if ($file === false) {
        break;
    }

    try {
        if (!flock($file, LOCK_EX)) {
            fwrite(STDERR, "[CONSOLE] Unable to lock command queue.\n");
            continue;
        }

        if (@file_get_contents($activeFile) !== $token) {
            break;
        }

        fseek($file, 0, SEEK_END);

        $offset = ftell($file);
        $command = $line . "\n";

        if ($offset === false || $offset + strlen($command) > 65536) {
            fwrite(STDERR, "[CONSOLE] Command queue is full.\n");
            continue;
        }

        $written = fwrite($file, $command);

        if ($written !== strlen($command)) {
            // Do not leave a truncated command for the server.
            ftruncate($file, $offset);
            fwrite(STDERR, "[CONSOLE] Unable to queue command.\n");
        }

        fflush($file);
    } finally {
        flock($file, LOCK_UN);
        fclose($file);
    }
}

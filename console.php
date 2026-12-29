<?php

declare(strict_types=1);

// Run from a second terminal while start.php is running.
$directory = __DIR__ . '/.terrariz-console';

echo "TerrariZ local console\n";
echo "Type help for commands, quit to leave this console.\n";
echo "Command results appear in the server window.\n";

while (true) {
    echo "TerrariZ> ";
    $line = fgets(STDIN);

    if ($line === false || strtolower(trim($line)) === 'quit') {
        break;
    }

    $line = trim($line);
    if ($line === '') {
        continue;
    }

    if (strlen($line) > 1024 || preg_match('/[\x00-\x1F\x7F]/', $line) !== 0) {
        echo "Invalid command.\n";
        continue;
    }

    $token = @file_get_contents($directory . '/active');

    if ($token === false || preg_match('/^[a-f0-9]{32}$/D', $token) !== 1) {
        echo "No active TerrariZ server console.\n";
        continue;
    }

    $queue = $directory . '/commands-' . $token . '.txt';
    if (!is_file($queue) || @file_put_contents(
        $queue, $line . "\n", FILE_APPEND | LOCK_EX
    ) === false) {
        echo "Unable to submit command.\n";
    } else {
        echo "Queued.\n";
    }
}

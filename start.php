<?php

declare(strict_types=1);

require_once __DIR__ . '/autoload.php';

/*
|--------------------------------------------------------------------------
| Boot TerrariZ
|--------------------------------------------------------------------------
*/

try {

    echo "====================================" . PHP_EOL;
    echo "           TerrariZ Server          " . PHP_EOL;
    echo "====================================" . PHP_EOL;

    if (!extension_loaded('sockets')) {
        throw new RuntimeException(
            'PHP sockets extension is not enabled.'
        );
    }

    // Verify autoloading.
    if (!interface_exists(\TerrariZ\Network\PacketInterface::class)) {
        throw new RuntimeException(
            'Could not load TerrariZ\\Network\\PacketInterface.'
        );
    }

    echo "[BOOT] Native autoloader initialized." . PHP_EOL;

    $server = new \TerrariZ\Server\Server();

  $plugins = $server->getPluginManager();

try {
    $plugins->start();
    $network = new \TerrariZ\Network\NetworkManager($server);
    $network->start();
} finally {
    $plugins->shutdown();
}
echo "[SERVER] Server stopped." . PHP_EOL;
} catch (Throwable $exception) {

    echo "[FATAL] " . $exception->getMessage() . PHP_EOL;

    echo $exception->getTraceAsString() . PHP_EOL;

    exit(1);
}

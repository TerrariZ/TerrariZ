<?php

declare(strict_types=1);

define('TERRARIZ_ROOT', __DIR__);
define('TERRARIZ_SRC', TERRARIZ_ROOT . '/src/TerrariZ');

spl_autoload_register(function (string $class): void {

    $prefix = 'TerrariZ\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relativeClass = substr($class, strlen($prefix));

    $file = TERRARIZ_SRC . '/'
        . str_replace('\\', '/', $relativeClass)
        . '.php';

    if (is_file($file)) {
        require_once $file;
    }
});

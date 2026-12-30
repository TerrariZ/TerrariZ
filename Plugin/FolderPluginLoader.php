<?php

declare(strict_types=1);

namespace TerrariZ\Plugin;

use ReflectionClass;
use RuntimeException;
use TerrariZ\Server\Server;

final class FolderPluginLoader implements PluginLoader
{
    /** @var array<string, string> */
    private array $namespaces = [];

    public function __construct()
    {
        spl_autoload_register([$this, 'autoload']);
    }

    public function autoload(string $class): void
    {
        $parts = explode('\\', $class);
        $prefix = strtolower($parts[0]);
        if (!isset($this->namespaces[$prefix])) {
            return;
        }
        foreach ($parts as $part) {
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $part)) {
                return;
            }
        }
        $root = $this->namespaces[$prefix];
        $path = realpath($root . '/' . implode('/', $parts) . '.php');
        if ($path !== false && str_starts_with($path, $root . DIRECTORY_SEPARATOR) && is_file($path)) {
            require_once $path;
        }
    }

    public function load(Server $server, PluginDescription $description, string $folder, string $dataFolder): PluginBase
    {
        $prefix = strtolower(explode('\\', $description->main)[0]);
        if (isset($this->namespaces[$prefix])) {
            throw new RuntimeException("Plugin namespace already reserved: {$prefix}");
        }

        $root = realpath($folder . '/src');
        if ($root === false || !is_dir($root)) {
            throw new RuntimeException('Plugin src directory missing.');
        }

        $mainPath = realpath($root . '/' . str_replace('\\', '/', $description->main) . '.php');
        if ($mainPath === false || !is_file($mainPath)
            || !str_starts_with($mainPath, $root . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Plugin main class file missing.');
        }
        if (class_exists($description->main, false)) {
            throw new RuntimeException('Plugin main class already exists.');
        }

        $this->namespaces[$prefix] = $root;
        // Keep namespaces reserved until process exit, even after failed loading.
        // PHP cannot unload classes that may already have been declared.
        require_once $mainPath;
        $class = new ReflectionClass($description->main);
        if (!$class->isSubclassOf(PluginBase::class) || !$class->isInstantiable()
            || realpath($class->getFileName() ?: '') !== $mainPath) {
            throw new RuntimeException('Plugin main must be a concrete PluginBase defined in its own file.');
        }

        if (!is_dir($dataFolder) && !mkdir($dataFolder, 0775, true) && !is_dir($dataFolder)) {
            throw new RuntimeException('Unable to create plugin data folder.');
        }

        return $class->newInstance($server, $description, $folder, $dataFolder);
    }
}

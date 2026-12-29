<?php

declare(strict_types=1);

namespace TerrariZ\Command;

use RuntimeException;
use Throwable;

/**
 * Windows-safe local command transport.
 * A separate console.php process submits commands to this session's queue.
 * The server never blocks on STDIN or opens a remote admin port.
 */
final class ConsoleManager
{
    private string $directory;
    private string $token;
    private string $queue;
    private float $lastPoll = 0.0;

    public function __construct(private readonly CommandManager $commands)
    {
        $this->directory = \TERRARIZ_ROOT . '/.terrariz-console';

        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true)) {
            throw new RuntimeException('Unable to create local console directory.');
        }

        $this->token = bin2hex(random_bytes(16));
        $this->queue = $this->directory . '/commands-' . $this->token . '.txt';

        if (file_put_contents($this->queue, '') === false ||
            file_put_contents($this->directory . '/active', $this->token, LOCK_EX) === false) {
            throw new RuntimeException('Unable to initialize console queue.');
        }

        echo "[CONSOLE] Open a second terminal and run php console.php\n";
    }

    public function poll(): bool
    {
        $now = hrtime(true) / 1_000_000_000;
        if ($now - $this->lastPoll < 0.1) {
            return false;
        }
        $this->lastPoll = $now;

        $file = @fopen($this->queue, 'c+b');
        if ($file === false) {
            return false;
        }

        $data = '';

        try {
            if (!flock($file, LOCK_EX | LOCK_NB)) {
                return false;
            }

            // Commands are local but keep the event loop bounded.
            $size = fstat($file)['size'] ?? 0;
            if ($size > 65536) {
                ftruncate($file, 0);
                echo "[CONSOLE] Oversized command queue discarded.\n";
                return false;
            }

            rewind($file);
            $data = stream_get_contents($file) ?: '';
            ftruncate($file, 0);
            fflush($file);
            flock($file, LOCK_UN);
        } finally {
            fclose($file);
        }

        foreach (explode("\n", $data) as $line) {
            try {
                if ($this->commands->execute($line)) {
                    return true;
                }
            } catch (Throwable $exception) {
                echo "[COMMAND ERROR] " . $exception->getMessage() . "\n";
            }
        }
        return false;
    }

    public function close(): void
    {
        $active = $this->directory . '/active';
        if (@file_get_contents($active) === $this->token) {
            @unlink($active);
        }
        @unlink($this->queue);
    }
}

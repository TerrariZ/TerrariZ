<?php

declare(strict_types=1);

namespace TerrariZ\Command;

use RuntimeException;
use Throwable;

/**
 * Windows-safe local command transport.
 * A child PHP process reads the same terminal's STDIN.
 * The main server only polls its local queue and executes commands.
 */
final class ConsoleManager
{
    private string $directory;
    private string $token;
    private string $queue;
    private float $lastPoll = 0.0;

    /** @var resource|null */
    private $inputProcess = null;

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

        $this->startInputWorker();
    }

    /*
    |--------------------------------------------------------------------------
    | Asynchronous terminal input
    |--------------------------------------------------------------------------
    */

    private function startInputWorker(): void
    {
        $worker = \TERRARIZ_ROOT . '/ConsoleInputWorker.php';

        if (
            !function_exists('proc_open')
            || !is_file($worker)
            || !defined('STDIN')
            || !defined('STDOUT')
            || !defined('STDERR')
        ) {
            echo "[CONSOLE] Input worker unavailable. Use php console.php as a fallback.\n";
            return;
        }

        $options = [];

        if (PHP_OS_FAMILY === 'Windows') {
            $options = [
                'bypass_shell' => true,
                'create_new_console' => false,
            ];
        }

        try {
            // Inherit the existing terminal handles. No additional
            // command prompt window, shell or blocking stdout pipe.
            $process = @proc_open(
                [PHP_BINARY, $worker, $this->token],
                [
                    0 => STDIN,
                    1 => STDOUT,
                    2 => STDERR,
                ],
                $pipes,
                \TERRARIZ_ROOT,
                null,
                $options
            );

            if (!is_resource($process)) {
                throw new RuntimeException('Unable to launch the console input worker.');
            }

            $this->inputProcess = $process;

            echo "[CONSOLE] Asynchronous console enabled. Type help.\n";
        } catch (Throwable $exception) {
            echo "[CONSOLE] " . $exception->getMessage() . "\n";
            echo "[CONSOLE] Fallback: run php console.php in a second terminal.\n";
        }
    }

    private function checkInputWorker(): void
    {
        if (!is_resource($this->inputProcess)) {
            return;
        }

        $status = proc_get_status($this->inputProcess);

        if (!$status['running']) {
            proc_close($this->inputProcess);
            $this->inputProcess = null;

            echo "[CONSOLE] Input worker ended. Server is still running.\n";
            echo "[CONSOLE] Fallback: run php console.php in a second terminal.\n";
        }
    }

    public function poll(): bool
    {
        $now = hrtime(true) / 1_000_000_000;
        if ($now - $this->lastPoll < 0.1) {
            return false;
        }
        $this->lastPoll = $now;

        $this->checkInputWorker();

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
        // The worker may be blocked waiting for Enter. It is a direct
        // PHP child (not a shell), so terminate it before removing the queue.
        if (is_resource($this->inputProcess)) {
            $status = proc_get_status($this->inputProcess);

            if ($status['running']) {
                @proc_terminate($this->inputProcess);

                $deadline = microtime(true) + 0.5;

                do {
                    usleep(20000);
                    $status = proc_get_status($this->inputProcess);
                } while ($status['running'] && microtime(true) < $deadline);
            }

            if ($status['running']) {
                @proc_terminate($this->inputProcess, 9);

                $deadline = microtime(true) + 0.5;

                do {
                    usleep(20000);
                    $status = proc_get_status($this->inputProcess);
                } while ($status['running'] && microtime(true) < $deadline);
            }

            // proc_close waits for the child. Only call it after it exits.
            if (!$status['running']) {
                proc_close($this->inputProcess);
                $this->inputProcess = null;
            } else {
                echo "[CONSOLE] Warning: input worker did not exit.\n";
            }
        }

        @unlink($this->queue);
    }
}

<?php
declare(strict_types=1);

namespace TerrariZ\Command;

use InvalidArgumentException;

final class CommandLine
{
    public static function name(string $name): string
    {
        $name = strtolower($name);
        if (preg_match('/\A[a-z0-9][a-z0-9_-]{0,31}\z/', $name) !== 1) {
            throw new InvalidArgumentException('Invalid command name.');
        }
        return $name;
    }

    /** @return array{0:string,1:string[]} */
    public static function parse(string $line, int $limit = 1024): array
    {
        if (strlen($line) > $limit || preg_match('//u', $line) !== 1
            || preg_match('/[\x00-\x1F\x7F]/', $line) !== 0) {
            throw new InvalidArgumentException('Invalid command text.');
        }
        $line = trim($line);
        if (str_starts_with($line, '/')) {
            $line = substr($line, 1);
        }
        $tokens = [];
        $token = '';
        $quoted = false;
        $started = false;
        $length = strlen($line);
        for ($i = 0; $i < $length; ++$i) {
            $char = $line[$i];
            if ($char === '"' ) {
                $quoted = !$quoted;
                $started = true;
            } elseif ($char === '\\' && $i + 1 < $length
                && ($line[$i + 1] === '"' || $line[$i + 1] === '\\')) {
                $token .= $line[++$i];
                $started = true;
            } elseif ($char === ' ' && !$quoted) {
                if ($started) {
                    $tokens[] = $token;
                    $token = '';
                    $started = false;
                }
            } else {
                $token .= $char;
                $started = true;
            }
        }
        if ($quoted) {
            throw new InvalidArgumentException('Unclosed command quote.');
        }
        if ($started) {
            $tokens[] = $token;
        }
        if ($tokens === [] || count($tokens) > 65) {
            throw new InvalidArgumentException('Invalid command arguments.');
        }
        return [self::name(array_shift($tokens)), $tokens];
    }

    /** Encode arguments for the existing console-only permission adapter. */
    public static function join(array $args): string
    {
        $parts = [];
        foreach ($args as $arg) {
            // PermissionCommands uses str_getcsv without an escape character.
            $parts[] = '"' . str_replace('"', '""', $arg) . '"';
        }
        return implode(' ', $parts);
    }
}

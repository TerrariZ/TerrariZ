<?php

declare(strict_types=1);

namespace TerrariZ\Permission;

use InvalidArgumentException;
use RuntimeException;

final class PermissionStore
{
    /** @var array<string, array{operator:bool, permissions:array<string,bool>}> */
    private array $accounts = [];

    public function __construct(private readonly string $path)
    {
        if (file_exists($path)) {
            $this->load();
        } else {
            $this->write([]);
        }
    }

    public static function validateAccountId(string $id): string
    {
        // A stable, server-verified principal, not a player name or client UUID.
        if (preg_match('/\A[a-z][a-z0-9_.-]{0,31}:[A-Za-z0-9_.@-]{1,128}\z/', $id) !== 1) {
            throw new InvalidArgumentException('Account ID must be provider:subject.');
        }
        return $id;
    }

    /** @return array{operator:bool, permissions:array<string,bool>} */
    public function getAccount(string $id): array
    {
        return $this->accounts[self::validateAccountId($id)]
            ?? ['operator' => false, 'permissions' => []];
    }

    /** @return string[] */
    public function getAccountIds(): array
    {
        return array_keys($this->accounts);
    }

    public function setOperator(string $id, bool $value): void
    {
        $account = $this->getAccount($id);
        $account['operator'] = $value;
        $this->update($id, $account);
    }

    public function setPermission(string $id, string $node, ?bool $value): void
    {
        $account = $this->getAccount($id);
        $node = Permission::normalize($node);
        if ($value === null) {
            unset($account['permissions'][$node]);
        } else {
            $account['permissions'][$node] = $value;
        }
        $this->update($id, $account);
    }

    /** @param array{operator:bool, permissions:array<string,bool>} $account */
    private function update(string $id, array $account): void
    {
        $next = $this->accounts;
        $next[$id] = $account;
        // Only publish the new state after the disk write succeeds.
        $this->write($next);
        $this->accounts = $next;
    }

    private function load(): void
    {
        $json = file_get_contents($this->path);
        if ($json === false) {
            throw new RuntimeException("Unable to read permissions: {$this->path}");
        }
        try {
            $data = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
            if (!is_object($data)
                || ($data->version ?? null) !== 1
                || !isset($data->accounts)
                || !is_object($data->accounts)) {
                throw new RuntimeException('Invalid permissions file schema.');
            }
            $loaded = [];
            foreach (get_object_vars($data->accounts) as $id => $account) {
                self::validateAccountId($id);
                if (!is_object($account)
                    || !is_bool($account->operator ?? null)
                    || !isset($account->permissions)
                    || !is_object($account->permissions)) {
                    throw new RuntimeException("Invalid permissions account: {$id}");
                }
                $rules = [];
                foreach (get_object_vars($account->permissions) as $node => $value) {
                    if (!is_bool($value)) {
                        throw new RuntimeException("Permission value must be boolean: {$node}");
                    }
                    $normalized = Permission::normalize((string) $node);
                    if (array_key_exists($normalized, $rules)) {
                        throw new RuntimeException("Duplicate normalized permission: {$node}");
                    }
                    $rules[$normalized] = $value;
                }
                $loaded[$id] = ['operator' => $account->operator, 'permissions' => $rules];
            }
            $this->accounts = $loaded;
        } catch (\Throwable $error) {
            // Never silently erase or replace malformed permission data.
            throw new RuntimeException("Invalid permissions file {$this->path}: " . $error->getMessage(), 0, $error);
        }
    }

    private function write(array $accounts): void
    {
        $directory = dirname($this->path);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException("Unable to create permissions directory: {$directory}");
        }
        ksort($accounts);
        $encodedAccounts = [];
        foreach ($accounts as $id => $account) {
            ksort($account['permissions']);
            $encodedAccounts[$id] = [
                'operator' => $account['operator'],
                'permissions' => (object) $account['permissions'],
            ];
        }
        $json = json_encode([
            'version' => 1,
            'accounts' => (object) $encodedAccounts,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;

        // Same-directory temporary file; never delete the working permissions file.
        $temp = tempnam($directory, '.permissions-');
        if ($temp === false) {
            throw new RuntimeException('Unable to create temporary permissions file.');
        }
        try {
            if (realpath(dirname($temp)) !== realpath($directory)) {
                throw new RuntimeException('Temporary permissions file is outside the data directory.');
            }
            if (file_put_contents($temp, $json, LOCK_EX) !== strlen($json)) {
                throw new RuntimeException('Unable to write permission data.');
            }
            if (!rename($temp, $this->path)) {
                throw new RuntimeException('Unable to replace permissions file.');
            }
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }
}

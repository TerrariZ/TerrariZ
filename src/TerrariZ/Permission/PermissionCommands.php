<?php

declare(strict_types=1);

namespace TerrariZ\Permission;

use RuntimeException;
use TerrariZ\Player\Player;
use TerrariZ\Server\Server;

/** Local console adapter. In-game exposure belongs in the future Command API. */
final class PermissionCommands
{
    public static function execute(Server $server, string $command, string $args): void
    {
        $manager = $server->getPermissionManager();

        if ($command === 'op' || $command === 'deop') {
            $player = self::findPlayer($server, trim($args, " \t\""));
            $manager->setOperator($player, $command === 'op');
            echo "[PERMISSION] Session operator for #{$player->getId()}: "
                . ($command === 'op' ? 'true' : 'false') . PHP_EOL;
            return;
        }

        $parts = array_values(array_filter(
            str_getcsv($args, ' ', '"', ''),
            static fn ($part): bool => $part !== null && $part !== ''
        ));
        $action = strtolower(array_shift($parts) ?? '');

        switch ($action) {
            case 'set':
                self::requireCount($parts, 3);
                $manager->setPlayerPermission(
                    self::findPlayer($server, $parts[0]),
                    $parts[1],
                    self::boolean($parts[2])
                );
                break;
            case 'unset':
                self::requireCount($parts, 2);
                $manager->unsetPlayerPermission(self::findPlayer($server, $parts[0]), $parts[1]);
                break;
            case 'check':
                self::requireCount($parts, 2);
                $player = self::findPlayer($server, $parts[0]);
                $allowed = $manager->hasPermission($player, $parts[1]);
                echo "[PERMISSION] " . Permission::normalize($parts[1], false)
                    . ' = ' . ($allowed ? 'true' : 'false') . PHP_EOL;
                return;
            case 'bind':
                self::requireCount($parts, 2);
                // The trusted console must verify who owns this account first.
                $manager->bindAuthenticatedAccount(self::findPlayer($server, $parts[0]), $parts[1]);
                break;
            case 'account-set':
                self::requireCount($parts, 3);
                $manager->setAccountPermission($parts[0], $parts[1], self::boolean($parts[2]));
                break;
            case 'account-unset':
                self::requireCount($parts, 2);
                $manager->setAccountPermission($parts[0], $parts[1], null);
                break;
            case 'account-op':
                self::requireCount($parts, 2);
                $manager->setAccountOperator($parts[0], self::boolean($parts[1]));
                break;
            case 'op-reset':
                self::requireCount($parts, 1);
                $manager->clearOperatorOverride(self::findPlayer($server, $parts[0]));
                break;
            case 'accounts':
                self::requireCount($parts, 0);
                foreach ($manager->getAccountIds() as $id) {
                    $account = $manager->getAccountPermissions($id);
                    echo "[PERMISSION] {$id} | operator: " . ($account['operator'] ? 'true' : 'false') . PHP_EOL;
                }
                return;
            default:
                echo "[PERMISSION] Commands:" . PHP_EOL
                    . "  op <player> | deop <player>" . PHP_EOL
                    . "  perm set <player> <node> <true|false>" . PHP_EOL
                    . "  perm unset <player> <node> | perm check <player> <node>" . PHP_EOL
                    . "  perm bind <player> <provider:subject>" . PHP_EOL
                    . "  perm account-set <account> <node> <true|false>" . PHP_EOL
                    . "  perm account-unset <account> <node>" . PHP_EOL
                    . "  perm account-op <account> <true|false>" . PHP_EOL
                    . "  perm op-reset <player> | perm accounts" . PHP_EOL;
                return;
        }

        echo "[PERMISSION] Updated successfully." . PHP_EOL;
    }

    private static function requireCount(array $parts, int $expected): void
    {
        if (count($parts) !== $expected) {
            throw new RuntimeException('Invalid permission command arguments. Type perm for help.');
        }
    }

    private static function boolean(string $value): bool
    {
        return match (strtolower($value)) {
            'true' => true,
            'false' => false,
            default => throw new RuntimeException('Expected true or false.'),
        };
    }

    private static function findPlayer(Server $server, string $name): Player
    {
        $matches = [];
        foreach ($server->getOnlinePlayers() as $slot => $client) {
            $player = $client->getPlayer();
            if ($player !== null && ($name === "#{$slot}" || strcasecmp($player->getName(), $name) === 0)) {
                $matches[] = $player;
            }
        }
        if (count($matches) !== 1) {
            throw new RuntimeException('Player not found or ambiguous. Use players, then #slot.');
        }
        return $matches[0];
    }
}

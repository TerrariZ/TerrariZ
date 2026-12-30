<?php
declare(strict_types=1);

namespace TerrariZ\Item;

use RuntimeException;

/** Plan a grant without modifying the player. Ordinary inventory only. */
final class InventoryGrant
{
    /**
     * @param array<int,array{stack:int,prefix:int,netId:int,favoritedFlags:int}> $inventory
     * @return array<int,array{stack:int,prefix:int,netId:int,favoritedFlags:int}>
     */
    public static function plan(array $inventory, int $id, int $amount, int $limit): array
    {
        if ($id < 1 || $id > 32767 || $amount < 1 || $amount > 9999
            || $limit < 1 || $limit > 9999) {
            throw new RuntimeException('Invalid item grant amount or stack limit.');
        }
        $changes = [];
        $remaining = $amount;
        // First fill matching, unprefixed existing stacks, honoring flags.
        for ($slot = 0; $slot < 50 && $remaining > 0; ++$slot) {
            $item = $inventory[$slot] ?? null;
            if ($item === null || ($item['favoritedFlags'] & 2) !== 0
                || $item['netId'] !== $id || $item['prefix'] !== 0
                || $item['stack'] < 1 || $item['stack'] >= $limit) {
                continue;
            }
            $add = min($remaining, $limit - $item['stack']);
            $item['stack'] += $add;
            $changes[$slot] = $item;
            $remaining -= $add;
        }
        // Only use synced empty slots; never overwrite an unknown slot.
        for ($slot = 0; $slot < 50 && $remaining > 0; ++$slot) {
            $item = $inventory[$slot] ?? null;
            if ($item === null || isset($changes[$slot]) || ($item['favoritedFlags'] & 2) !== 0
                || ($item['stack'] > 0 && $item['netId'] !== 0)) {
                continue;
            }
            $add = min($remaining, $limit);
            $changes[$slot] = ['stack' => $add, 'prefix' => 0, 'netId' => $id, 'favoritedFlags' => 0];
            $remaining -= $add;
        }
        if ($remaining !== 0) {
            throw new RuntimeException("Not enough eligible inventory space for all {$amount} items (max stack {$limit}). Nothing was granted.");
        }
        return $changes;
    }
}

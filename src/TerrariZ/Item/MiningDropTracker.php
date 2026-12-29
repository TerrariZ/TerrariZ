<?php

declare(strict_types=1);

namespace TerrariZ\Item;

use TerrariZ\Network\ClientSession;
use TerrariZ\World\TerrainDropTable;
use WeakMap;

/**
 * Correlates client-created mining item notifications with confirmed
 * server terrain mutations. Ordinary kills generate the server drop
 * immediately. A NoItem kill needs a matching notification before it
 * may generate a drop. Both packet arrival orders are supported.
 */
final class MiningDropTracker
{
    private const WINDOW = 2.0;
    private const LIMIT = 64;

    /** @var WeakMap<ClientSession, array> */
    private WeakMap $hints;

    /** @var WeakMap<ClientSession, array> */
    private WeakMap $pending;

    public function __construct(private readonly ItemManager $items)
    {
        $this->hints = new WeakMap();
        $this->pending = new WeakMap();
    }

    public function notify(
        ClientSession $client,
        int $netId,
        int $stack,
        int $prefix,
        float $x,
        float $y
    ): void {
        $player = $client->getPlayer();
        if ($player === null || !$player->hasSpawned() || $client->isClosing()
            || !TerrainDropTable::supportsDrop($netId)
            || !ItemManager::validStack($netId, $stack) || $prefix !== 0
            || !is_finite($x) || !is_finite($y)
            || $x < 0 || $y < 0
            || hypot($player->getPositionX() - $x, $player->getPositionY() - $y) > 1600.0) {
            return;
        }

        $now = self::now();
        $pending = self::fresh($this->pending[$client] ?? [], $now);
        foreach ($pending as $index => $drop) {
            if (self::matches($drop, $netId, $x, $y)) {
                unset($pending[$index]);
                $this->pending[$client] = array_values($pending);
                $this->items->spawn($drop['type'], $drop['stack'], $drop['x'], $drop['y']);
                return;
            }
        }
        $this->pending[$client] = $pending;

        $hints = self::fresh($this->hints[$client] ?? [], $now);
        $hints[] = ['type' => $netId, 'x' => $x, 'y' => $y, 'expires' => $now + self::WINDOW];
        $this->hints[$client] = array_slice($hints, -self::LIMIT);
    }

    /**
     * Call only after an actual terrain edit has succeeded.
     */
    public function confirmed(
        ClientSession $client,
        int $netId,
        int $stack,
        float $x,
        float $y,
        bool $noItem,
        float $matchRadius = 48.0
    ): void {
        if (!TerrainDropTable::supportsDrop($netId) || !ItemManager::validStack($netId, $stack)) {
            return;
        }

        $now = self::now();
        $drop = [
            'type' => $netId, 'stack' => $stack, 'x' => $x, 'y' => $y,
            'radius' => $matchRadius, 'expires' => $now + self::WINDOW,
        ];

        $hints = self::fresh($this->hints[$client] ?? [], $now);
        $matched = false;
        foreach ($hints as $index => $hint) {
            if (self::matches($drop, $hint['type'], $hint['x'], $hint['y'])) {
                unset($hints[$index]);
                $matched = true;
                // A normal kill consumes its nearby hints too. A tree
                // may produce several notifications for one chop.
                if ($noItem && $matchRadius <= 48.0) {
                    break;
                }
            }
        }
        $this->hints[$client] = array_values($hints);

        if (!$noItem || $matched) {
            $this->items->spawn($netId, $stack, $x, $y);
            return;
        }

        // A true NoItem action without an item request remains drop-free.
        $pending = self::fresh($this->pending[$client] ?? [], $now);
        $pending[] = $drop;
        $this->pending[$client] = array_slice($pending, -self::LIMIT);
    }

    private static function matches(array $drop, int $type, float $x, float $y): bool
    {
        return $type === $drop['type']
            && hypot($x - $drop['x'], $y - $drop['y']) <= $drop['radius'];
    }

    private static function fresh(array $entries, float $now): array
    {
        return array_values(array_filter(
            $entries, static fn (array $entry): bool => $entry['expires'] >= $now
        ));
    }

    private static function now(): float
    {
        return hrtime(true) / 1_000_000_000;
    }
}

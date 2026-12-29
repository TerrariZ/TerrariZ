<?php

declare(strict_types=1);

namespace TerrariZ\Item;

use TerrariZ\Network\ClientSession;
use TerrariZ\NetworkProtocol\ItemDropPacket;
use TerrariZ\Server\Server;

final class ItemManager
{
    public const MAX_ITEMS = 400;

    // Conservative compatibility range for console-issued items.
    public const MAX_ITEM_TYPE = 6144;

    private const PICKUP_DISTANCE = 256.0;
    private const REUSE_DELAY = 3.0;

    /** @var array<int, ItemEntity> */
    private array $items = [];

    /** @var array<int, float> */
    private array $retiredAt = [];

    private int $nextId = 0;

    public function __construct(private readonly Server $server) {}

    public function getCount(): int
    {
        return count($this->items);
    }

    public static function validStack(int $netId, int $stack): bool
    {
        // Only dirt and stone have verified stack limits in this initial
        // registry. Other console-issued items are limited to one.
        return $netId > 0
            && $netId <= self::MAX_ITEM_TYPE
            && $stack >= 1
            && $stack <= (in_array($netId, [2, 3], true) ? 9999 : 1);
    }

    public function spawn(
        int $netId,
        int $stack,
        float $x,
        float $y,
        int $prefix = 0
    ): ?ItemEntity {
        $world = $this->server->getWorld();

        if (
            !self::validStack($netId, $stack)
            || $prefix < 0 || $prefix > 255
            || !is_finite($x) || !is_finite($y)
            || $x < 0 || $y < 0
            || $x >= $world->getWidth() * 16
            || $y >= $world->getHeight() * 16
        ) {
            return null;
        }

        $now = hrtime(true) / 1_000_000_000;

        // Avoid immediately reusing a removed index: delayed client
        // packets must not accidentally remove a newly spawned item.
        for ($i = 0; $i < self::MAX_ITEMS; $i++) {
            $id = $this->nextId;
            $this->nextId = ($id + 1) % self::MAX_ITEMS;

            if (
                isset($this->items[$id])
                || (isset($this->retiredAt[$id])
                    && $now - $this->retiredAt[$id] < self::REUSE_DELAY)
            ) {
                continue;
            }

            unset($this->retiredAt[$id]);

            $item = new ItemEntity($id, $netId, $stack, $prefix, $x, $y);
            $this->items[$id] = $item;
            $this->server->broadcastToPlayers(ItemDropPacket::create($item));

            echo "[ITEM] Spawned #{$id} | NetID {$netId} x{$stack}\n";
            return $item;
        }

        echo "[ITEM] No available item entity slots.\n";
        return null;
    }

    public function synchronize(ClientSession $client): void
    {
        foreach ($this->items as $item) {
            $client->queuePacket(ItemDropPacket::create($item));
        }
    }

    /**
     * Prototype client-assisted pickup: vanilla applies the inventory
     * change locally and sends #5. Do not award a second stack here.
     */
    public function requestPickup(ClientSession $client, int $itemId): bool
    {
        $item = $this->items[$itemId] ?? null;
        $player = $client->getPlayer();

        if ($item === null || $player === null || !$player->hasSpawned()
            || $client->isClosing()) {
            return false;
        }

        $distance = hypot(
            $player->getPositionX() - $item->x,
            $player->getPositionY() - $item->y
        );

        if (!is_finite($distance) || $distance > self::PICKUP_DISTANCE) {
            // Reassert server existence to a client outside the allowed area.
            $client->queuePacket(ItemDropPacket::create($item));
            return false;
        }

        // This mutation occurs before broadcasting, so two pickup messages
        // cannot claim the same live entity within the server event loop.
        unset($this->items[$itemId]);
        $this->retiredAt[$itemId] = hrtime(true) / 1_000_000_000;

        $this->server->broadcastToPlayers(ItemDropPacket::createRemoval($item));
        echo "[ITEM] {$player->getName()} collected entity #{$itemId}.\n";

        return true;
    }
}

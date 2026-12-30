<?php

declare(strict_types=1);

namespace TerrariZ\Item;

use TerrariZ\Network\ClientSession;
use TerrariZ\NetworkProtocol\ItemDropPacket;
use TerrariZ\NetworkProtocol\ItemOwnerPacket;
use TerrariZ\Server\Server;

final class ItemManager
{
    public const MAX_ITEMS = 400;

    // Conservative compatibility range for console-issued items.
    public const MAX_ITEM_TYPE = 6144;

    private const PICKUP_DISTANCE = 256.0;
    private const REUSE_DELAY = 3.0;
    private const OWNER_POLL_INTERVAL = 0.20;
    private const OWNER_REFRESH_INTERVAL = 1.0;

    /** @var array<int, ClientSession> */
    private array $owners = [];

    /** @var array<int, float> */
    private array $ownerSentAt = [];

    /** @var array<int,array{target:ClientSession,expires:float}> */
    private array $commandGrants = [];

    private float $lastOwnerPoll = 0.0;

    /** @var array<int, ItemEntity> */
    private array $items = [];

    /** @var array<int, float> */
    private array $retiredAt = [];

    private int $nextId = 0;

    private readonly MiningDropTracker $miningDrops;

    public function __construct(private readonly Server $server)
    {
        $this->miningDrops = new MiningDropTracker($this);
    }

    public function getMiningDrops(): MiningDropTracker
    {
        return $this->miningDrops;
    }

    public function getCount(): int
    {
        return count($this->items);
    }

    public static function validStack(int $netId, int $stack): bool
    {
        // Known stackable terrain materials; unverified equipment and
        // other item types remain limited to a stack of one.
        return $netId > 0
            && $netId <= self::MAX_ITEM_TYPE
            && $stack >= 1
            && $stack <= (in_array($netId, [2, 3, 9, 176, 183, 619, 620, 621, 911, 2503, 2504, 5215], true) ? 9999 : 1);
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
            $this->updateOwner($item, $this->server->getOnlinePlayers(), $now);

            echo "[ITEM] Spawned #{$id} | NetID {$netId} x{$stack}\n";
            return $item;
        }

        echo "[ITEM] No available item entity slots.\n";
        return null;
    }

    /**
     * Queue a private reservation for a command grant. The caller must
     * validate the item against the catalog and preflight inventory space.
     * Vanilla performs pickup; do not also inject inventory slot packets.
     */
    public function spawnCommandGrant(ClientSession $target, int $netId, int $amount, int $maxStack): int
    {
        $player = $target->getPlayer();
        $slot = $target->getPlayerSlot();
        $world = $this->server->getWorld();
        if ($player === null || $slot === null || $target->isClosing()
            || ($this->server->getOnlinePlayers()[$slot] ?? null) !== $target
            || $player->blocksItemPickup()) {
            throw new \RuntimeException('Recipient cannot currently pick up items.');
        }
        if ($netId < 1 || $netId > 32767 || $amount < 1 || $amount > 9999
            || $maxStack < 1 || $maxStack > 9999) {
            throw new \RuntimeException('Invalid command item grant.');
        }
        $x = $player->getPositionX();
        $y = $player->getPositionY() + 16.0;
        if (!is_finite($x) || !is_finite($y) || $x < 0 || $y < 0
            || $x >= $world->getWidth() * 16 || $y >= $world->getHeight() * 16) {
            throw new \RuntimeException('Recipient position is not valid for item pickup.');
        }

        $now = hrtime(true) / 1_000_000_000;
        $required = intdiv($amount + $maxStack - 1, $maxStack);
        $ids = [];
        $cursor = $this->nextId;
        for ($i = 0; $i < self::MAX_ITEMS && count($ids) < $required; ++$i) {
            $id = $cursor;
            $cursor = ($cursor + 1) % self::MAX_ITEMS;
            if (!isset($this->items[$id])
                && (!isset($this->retiredAt[$id])
                    || $now - $this->retiredAt[$id] >= self::REUSE_DELAY)) {
                $ids[] = $id;
            }
        }
        if (count($ids) !== $required) {
            throw new \RuntimeException('Not enough world item slots. Nothing was granted.');
        }

        // Preflight the recipient queue before committing any entities.
        $prepared = [];
        $bytes = 0;
        $remaining = $amount;
        foreach ($ids as $id) {
            $count = min($remaining, $maxStack);
            $remaining -= $count;
            $item = new ItemEntity($id, $netId, $count, 0, $x, $y);
            $dropPacket = ItemDropPacket::create($item);
            $ownerPacket = ItemOwnerPacket::create($id, $slot, $x, $y);
            $bytes += strlen($dropPacket->encode()) + strlen($ownerPacket->encode());
            $prepared[$id] = [$item, $dropPacket, $ownerPacket];
        }
        if (strlen($target->getOutgoingData()) + $bytes > 1048576) {
            throw new \RuntimeException('Recipient network queue is full. Try again.');
        }
        $this->nextId = $cursor;

        foreach ($prepared as $id => [$item, $dropPacket, $ownerPacket]) {
            unset($this->retiredAt[$id]);
            $this->items[$id] = $item;
            $this->owners[$id] = $target;
            $this->ownerSentAt[$id] = $now;
            $this->commandGrants[$id] = ['target' => $target, 'expires' => $now + 20.0];

            $this->server->broadcastToPlayers($dropPacket);
            $this->server->broadcastToPlayers($ownerPacket);
        }
        return count($prepared);
    }

    private function expireCommandGrant(ItemEntity $item, float $now): void
    {
        $id = $item->id;
        unset($this->items[$id], $this->owners[$id], $this->ownerSentAt[$id], $this->commandGrants[$id]);
        $this->retiredAt[$id] = $now;
        $this->server->broadcastToPlayers(ItemDropPacket::createRemoval($item));
    }

    public function synchronize(ClientSession $client): void
    {
        foreach ($this->items as $item) {
            $client->queuePacket(ItemDropPacket::create($item));
            $client->queuePacket(ItemOwnerPacket::create(
                $item->id,
                ($this->owners[$item->id] ?? null)?->getPlayerSlot() ?? ItemOwnerPacket::NO_OWNER,
                $item->x,
                $item->y
            ));
        }
    }

    public function tick(): void
    {
        $now = hrtime(true) / 1_000_000_000;
        if ($now - $this->lastOwnerPoll < self::OWNER_POLL_INTERVAL) {
            return;
        }

        $this->lastOwnerPoll = $now;
        if ($this->items === []) {
            return;
        }

        $players = $this->server->getOnlinePlayers();

        foreach ($this->items as $item) {
            $this->updateOwner($item, $players, $now);
        }
    }

    private function distance(ClientSession $client, ItemEntity $item): float
    {
        $player = $client->getPlayer();

        return $player === null ? INF : hypot(
            $player->getPositionX() - $item->x,
            $player->getPositionY() - $item->y
        );
    }

    private function eligible(ClientSession $client, ItemEntity $item): bool
    {
        $player = $client->getPlayer();
        return $player !== null && $player->hasSpawned() && !$client->isClosing()
            && !$player->blocksItemPickup()
            && $this->distance($client, $item) <= self::PICKUP_DISTANCE;
    }

    private function mayFit(ClientSession $client, ItemEntity $item): bool
    {
        $player = $client->getPlayer();
        // Ordinary inventory slots only. Let the vanilla client decide
        // the exact stacking limit, special slots and pickup behaviour.
        for ($slot = 0; $slot < 50; $slot++) {
            $entry = $player->getInventorySlot($slot);
            if ($player->isInventorySlotBlocked($slot)) {
                continue;
            }
            if ($entry === null || $entry['stack'] <= 0 || $entry['netId'] === 0
                || ($entry['netId'] === $item->netId
                    && $entry['prefix'] === $item->prefix
                    && $entry['stack'] < 9999)) {
                return true;
            }
        }
        return false;
    }

    private function updateOwner(ItemEntity $item, array $players, float $now): void
    {
        $id = $item->id;
        $grant = $this->commandGrants[$id] ?? null;
        if ($grant !== null) {
            $recipient = $grant['target'];
            $slot = $recipient->getPlayerSlot();
            if ($now >= $grant['expires'] || $recipient->isClosing()
                || $slot === null || ($players[$slot] ?? null) !== $recipient) {
                $this->expireCommandGrant($item, $now);
                return;
            }
            $this->owners[$id] = $recipient;
            if ($now - ($this->ownerSentAt[$id] ?? 0.0) >= self::OWNER_REFRESH_INTERVAL) {
                $this->ownerSentAt[$id] = $now;
                $this->server->broadcastToPlayers(ItemOwnerPacket::create(
                    $id, $slot, $item->x, $item->y
                ));
            }
            return;
        }

        $old = $this->owners[$id] ?? null;
        $owner = null;

        // Keep a valid reservation stable while the client draws the item
        // toward itself. Do not reassign in the middle of a pickup.
        if ($old !== null && $this->eligible($old, $item)
            && ($this->mayFit($old, $item)
                || $now - ($this->ownerSentAt[$id] ?? 0.0) < self::OWNER_REFRESH_INTERVAL)) {
            $owner = $old;
        } else {
            $nearest = self::PICKUP_DISTANCE;
            foreach ($players as $candidate) {
                $distance = $this->distance($candidate, $item);
                if ($distance <= self::PICKUP_DISTANCE
                    && ($owner === null || $distance < $nearest)
                    && $this->eligible($candidate, $item)
                    && $this->mayFit($candidate, $item)) {
                    $nearest = $distance;
                    $owner = $candidate;
                }
            }
        }

        if ($owner !== null) {
            $this->owners[$id] = $owner;
        } else {
            unset($this->owners[$id]);
        }

        if (!isset($this->ownerSentAt[$id]) || $old !== $owner
            || ($owner !== null && $now - $this->ownerSentAt[$id] >= self::OWNER_REFRESH_INTERVAL)) {
            $this->ownerSentAt[$id] = $now;
            $this->server->broadcastToPlayers(ItemOwnerPacket::create(
                $id,
                $owner?->getPlayerSlot() ?? ItemOwnerPacket::NO_OWNER,
                $item->x,
                $item->y
            ));
            if ($old !== $owner) {
                $ownerSlot = $owner?->getPlayerSlot() ?? ItemOwnerPacket::NO_OWNER;
                echo "[ITEM] Entity #{$id} reserved for player {$ownerSlot}." . PHP_EOL;
            }
        }
    }

    public function updateReservedItem(
        ClientSession $client,
        int $id,
        int $netId,
        int $stack,
        int $prefix,
        float $x,
        float $y
    ): void {
        $item = $this->items[$id] ?? null;

        $grant = $this->commandGrants[$id] ?? null;
        if ($grant !== null && ($grant['target'] !== $client
            || hrtime(true) / 1_000_000_000 >= $grant['expires'])) {
            return;
        }

        if ($item === null || ($this->owners[$id] ?? null) !== $client
            || !$this->eligible($client, $item)
            || $netId !== $item->netId || $prefix !== $item->prefix
            || $stack < 1 || $stack > $item->stack
            || !is_finite($x) || !is_finite($y)
            || hypot($x - $item->x, $y - $item->y) > self::PICKUP_DISTANCE) {
            return;
        }

        $world = $this->server->getWorld();
        if ($x < 0 || $y < 0 || $x >= $world->getWidth() * 16 || $y >= $world->getHeight() * 16) {
            return;
        }
        if ($x === $item->x && $y === $item->y && $stack === $item->stack) {
            return;
        }

        $updated = new ItemEntity($id, $netId, $stack, $prefix, $x, $y);
        $this->items[$id] = $updated;
        $this->server->broadcastToPlayers(ItemDropPacket::create($updated), $client);
        $this->server->broadcastToPlayers(ItemOwnerPacket::create(
            $id, $client->getPlayerSlot(), $updated->x, $updated->y
        ), $client);
    }

    /**
     * Vanilla owns the pickup animation and places the item in inventory,
     * then synchronizes the resulting slots through #5. Never add the
     * stack a second time when accepting #21/#151.
     */
    public function requestPickup(ClientSession $client, int $itemId): bool
    {
        $item = $this->items[$itemId] ?? null;
        if ($item === null) {
            return false;
        }

        $grant = $this->commandGrants[$itemId] ?? null;
        if ($grant !== null) {
            $now = hrtime(true) / 1_000_000_000;
            $target = $grant['target'];
            $slot = $target->getPlayerSlot();
            if ($now >= $grant['expires'] || $target->isClosing()
                || $slot === null || ($this->server->getOnlinePlayers()[$slot] ?? null) !== $target) {
                $this->expireCommandGrant($item, $now);
                return false;
            }
            if ($target !== $client) {
                return false;
            }
        }

        if (($this->owners[$itemId] ?? null) !== $client || !$this->eligible($client, $item)) {
            $this->updateOwner($item, $this->server->getOnlinePlayers(), hrtime(true) / 1_000_000_000);
            if (!$client->isClosing()) {
                $client->queuePacket(ItemDropPacket::create($item));
                $client->queuePacket(ItemOwnerPacket::create(
                    $itemId,
                    ($this->owners[$itemId] ?? null)?->getPlayerSlot() ?? ItemOwnerPacket::NO_OWNER,
                    $item->x,
                    $item->y
                ));
            }
            return false;
        }

        unset($this->items[$itemId], $this->owners[$itemId], $this->ownerSentAt[$itemId], $this->commandGrants[$itemId]);
        $this->retiredAt[$itemId] = hrtime(true) / 1_000_000_000;

        $this->server->broadcastToPlayers(ItemDropPacket::createRemoval($item));
        echo "[ITEM] {$client->getPlayer()->getName()} collected entity #{$itemId}.\n";

        return true;
    }
}

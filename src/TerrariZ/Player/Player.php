<?php

declare(strict_types=1);

namespace TerrariZ\Player;

use TerrariZ\Permission\Permissible;
use TerrariZ\Permission\PermissionAttachment;
use TerrariZ\Permission\PermissionManager;
use TerrariZ\Plugin\Plugin;


final class Player implements Permissible
{
    private ?PermissionManager $permissionManager = null;

    private string $name = '';

    private int $skinVariant = 0;
    private int $hair = 0;
    private int $hairDye = 0;

    private int $voiceVariant = 0;
    private float $voicePitchOffset = 0.0;

    private int $accessoryVisibility = 0;

    private int $loadoutId = 0;

    private int $hideMisc = 0;

    private int $consumableFlags = 0;
    private int $difficultyFlags = 0;
    private int $torchFlags = 0;

    private int $health = 100;
    private int $maxHealth = 100;

    private int $mana = 20;
    private int $maxMana = 400;

    private int $platformId = 0;
    private string $platformIdentifier = '';
    private bool $isHost = false;

    private string $uuid = '';

    private bool $spawned = false;

    private float $positionX = 0.0;
    private float $positionY = 0.0;
    private int $selectedItem = 0;
    private string $zoneFlags = "\x00\x00\x00\x00\x00\x00";

private int $spawnX = -1;
private int $spawnY = -1;

private int $respawnTime = 0;

private int $pveDeaths = 0;
private int $pvpDeaths = 0;

private int $team = 0;
private int $spawnContext = 0;
    /** @var array<int, array{
     *     stack: int,
     *     prefix: int,
     *     netId: int,
     *     favoritedFlags: int
     * }> */
    private array $inventory = [];

    /** @var int[] */
    private array $buffs = [];

    /** @var array<int, int> Buff ID => Duration */
    private array $buffTimes = [];

    /** @var array{0:int,1:int,2:int} */
    private array $hairColor = [0, 0, 0];

    /** @var array{0:int,1:int,2:int} */
    private array $skinColor = [0, 0, 0];

    /** @var array{0:int,1:int,2:int} */
    private array $eyeColor = [0, 0, 0];

    /** @var array{0:int,1:int,2:int} */
    private array $shirtColor = [0, 0, 0];

    /** @var array{0:int,1:int,2:int} */
    private array $underShirtColor = [0, 0, 0];

    /** @var array{0:int,1:int,2:int} */
    private array $pantsColor = [0, 0, 0];

    /** @var array{0:int,1:int,2:int} */
    private array $shoeColor = [0, 0, 0];

    public function __construct(
        private readonly int $id
    ) {}

    // ==============================
    // Permissions
    // ==============================

    /** @internal Called once by Server when the player slot is allocated. */
    public function initializePermissions(PermissionManager $manager): void
    {
        if ($this->permissionManager !== null) {
            if ($this->permissionManager !== $manager) {
                throw new \LogicException('Player already has a permission manager.');
            }
            return;
        }

        $manager->attachPlayer($this);
        $this->permissionManager = $manager;
    }

    public function hasPermission(string $permission): bool
    {
        return $this->permissionManager?->hasPermission($this, $permission) ?? false;
    }

    public function isOp(): bool
    {
        return $this->permissionManager?->isOperator($this) ?? false;
    }

    public function setOp(bool $value): void
    {
        $this->requirePermissionManager()->setOperator($this, $value);
    }

    public function addAttachment(
        Plugin $plugin,
        ?string $permission = null,
        bool $value = true
    ): PermissionAttachment {
        return $this->requirePermissionManager()->addAttachment($this, $plugin, $permission, $value);
    }

    public function removeAttachment(PermissionAttachment $attachment): void
    {
        $this->requirePermissionManager()->removeAttachment($this, $attachment);
    }

    private function requirePermissionManager(): PermissionManager
    {
        return $this->permissionManager
            ?? throw new \LogicException('Player has no permission manager.');
    }

    // ==============================
    // Player Identity
    // ==============================

    public function getId(): int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setUuid(string $uuid): void
    {
        $this->uuid = $uuid;
    }

    public function getUuid(): string
    {
        return $this->uuid;
    }

    // ==============================
    // Player Health
    // ==============================

    public function setHealth(
        int $health,
        int $maxHealth
    ): void {
        $this->health = $health;
        $this->maxHealth = $maxHealth;
    }

    public function getHealth(): int
    {
        return $this->health;
    }

    public function getMaxHealth(): int
    {
        return $this->maxHealth;
    }

    // ==============================
    // Player Mana
    // ==============================

    public function setMana(
        int $mana,
        int $maxMana
    ): void {
        $this->mana = $mana;
        $this->maxMana = $maxMana;
    }

    public function getMana(): int
    {
        return $this->mana;
    }

    public function getMaxMana(): int
    {
        return $this->maxMana;
    }

    // ==============================
    // Player Buffs
    // Packet 50 - Update Player Buff
    // Packet 55 - Add Player Buff
    // ==============================

    /**
     * Synchronize the player's active buff IDs.
     *
     * Packet 50 does not include durations.
     *
     * @param int[] $buffs
     */
    public function setBuffs(array $buffs): void
    {
        $this->buffs = array_values($buffs);

        // Remove duration data for buffs that
        // are no longer active.
        $this->buffTimes = array_intersect_key(
            $this->buffTimes,
            array_flip($this->buffs)
        );
    }

    /**
     * Get all active buff IDs.
     *
     * @return int[]
     */
    public function getBuffs(): array
    {
        return $this->buffs;
    }

    /**
     * Add or refresh an individual player buff.
     *
     * Packet 55 supplies both the buff ID
     * and its duration.
     */
    public function addBuff(
        int $buffType,
        int $buffTime
    ): void {
        if ($buffType <= 0 || $buffTime <= 0) {
            return;
        }

        // Avoid duplicate buff IDs.
        if (!$this->hasBuff($buffType)) {
            $this->buffs[] = $buffType;
        }

        // Preserve the longer known duration.
        $this->buffTimes[$buffType] = max(
            $this->buffTimes[$buffType] ?? 0,
            $buffTime
        );
    }

    /**
     * Check whether the player has a buff.
     */
    public function hasBuff(int $buffType): bool
    {
        return in_array(
            $buffType,
            $this->buffs,
            true
        );
    }

    /**
     * Get the known duration of a buff.
     *
     * Returns 0 when no duration is known.
     */
    public function getBuffTime(int $buffType): int
    {
        return $this->buffTimes[$buffType] ?? 0;
    }

    /**
     * Get all known buff durations.
     *
     * @return array<int, int>
     */
    public function getBuffTimes(): array
    {
        return $this->buffTimes;
    }

    /**
     * Remove an individual player buff.
     */
    public function removeBuff(int $buffType): void
    {
        $this->buffs = array_values(
            array_filter(
                $this->buffs,
                static fn (int $buff): bool =>
                    $buff !== $buffType
            )
        );

        unset($this->buffTimes[$buffType]);
    }

    /**
     * Remove all active player buffs.
     */
    public function clearBuffs(): void
    {
        $this->buffs = [];
        $this->buffTimes = [];
    }

    /**
     * Get the number of active buffs.
     */
    public function getBuffCount(): int
    {
        return count($this->buffs);
    }

    // ==============================
    // Player Loadouts
    // Packet 147 - Player Set Loadout
    // ==============================

    public function setLoadout(
        int $loadoutId,
        int $accessoryVisibility
    ): void {
        $this->loadoutId = $loadoutId;
        $this->accessoryVisibility = $accessoryVisibility;
    }

    public function getLoadoutId(): int
    {
        return $this->loadoutId;
    }

    public function getAccessoryVisibility(): int
    {
        return $this->accessoryVisibility;
    }

    // ==============================
    // Player Platform Information
    // Packet 164 - Player Platform Info
    // ==============================

    public function setPlatformInfo(
        int $platformId,
        string $platformIdentifier,
        bool $isHost
    ): void {
        $this->platformId = $platformId;
        $this->platformIdentifier = $platformIdentifier;
        $this->isHost = $isHost;
    }

    public function getPlatformId(): int
    {
        return $this->platformId;
    }

    public function getPlatformIdentifier(): string
    {
        return $this->platformIdentifier;
    }

    public function isHost(): bool
    {
        return $this->isHost;
    }

  // ==============================
// Player Inventory
// Packet 5 - Player Inventory Slot
// ==============================

public function setInventorySlot(
    int $slotId,
    int $stack,
    int $prefix,
    int $netId,
    int $favoritedFlags
): void {
    $this->inventory[$slotId] = [
        'stack' => $stack,
        'prefix' => $prefix,
        'netId' => $netId,
        'favoritedFlags' => $favoritedFlags,
    ];
}

public function getInventorySlot(int $slotId): ?array
{
    return $this->inventory[$slotId] ?? null;
}

public function getInventory(): array
{
    return $this->inventory;
}

public function isInventorySlotFavorited(int $slotId): bool
{
    return (($this->inventory[$slotId]['favoritedFlags'] ?? 0) & 1) !== 0;
}

public function isInventorySlotBlocked(int $slotId): bool
{
    return (($this->inventory[$slotId]['favoritedFlags'] ?? 0) & 2) !== 0;
}

    /**
     * Locked Encumbering Stone is item 4346; the unlocked form (5391)
     * is a separate item. Banks, equipment and the trash slot do not count.
     */
    public function blocksItemPickup(): bool
    {
        for ($slot = 0; $slot <= 58; $slot++) {
            $entry = $this->inventory[$slot] ?? null;

            if ($entry !== null && $entry['netId'] === 4346
                && $entry['stack'] > 0) {
                return true;
            }
        }

        return false;
    }

// ==============================
// Player Spawn
// Packet 12 - Spawn Player
// ==============================

public function setSpawnInfo(
    int $spawnX,
    int $spawnY,
    int $respawnTime,
    int $pveDeaths,
    int $pvpDeaths,
    int $team,
    int $spawnContext
): void {

    $this->spawnX = $spawnX;
    $this->spawnY = $spawnY;

    $this->respawnTime = $respawnTime;

    $this->pveDeaths = $pveDeaths;
    $this->pvpDeaths = $pvpDeaths;

    $this->team = $team;
    $this->spawnContext = $spawnContext;

    $this->spawned = true;
    $this->setPosition(($spawnX * 16) - 2, ($spawnY * 16) - 42);
}

public function hasSpawned(): bool
{
    return $this->spawned;
}

public function getSpawnX(): int
{
    return $this->spawnX;
}

public function getSpawnY(): int
{
    return $this->spawnY;
}

public function getRespawnTime(): int
{
    return $this->respawnTime;
}

public function getPveDeaths(): int
{
    return $this->pveDeaths;
}

public function getPvpDeaths(): int
{
    return $this->pvpDeaths;
}

public function getTeam(): int
{
    return $this->team;
}

public function getSpawnContext(): int
{
    return $this->spawnContext;
}
    // ==============================
    // Character Information
    // ==============================

    public function setCharacterInfo(array $data): void
    {
        $this->name = $data['name'];
        $this->skinVariant = $data['skinVariant'];

        $this->voiceVariant = $data['voiceVariant'];
        $this->voicePitchOffset = $data['voicePitchOffset'];

        $this->hair = $data['hair'];
        $this->hairDye = $data['hairDye'];

        $this->accessoryVisibility = $data['accessoryVisibility'];
        $this->hideMisc = $data['hideMisc'];

        $this->hairColor = $data['hairColor'];
        $this->skinColor = $data['skinColor'];
        $this->eyeColor = $data['eyeColor'];
        $this->shirtColor = $data['shirtColor'];
        $this->underShirtColor = $data['underShirtColor'];
        $this->pantsColor = $data['pantsColor'];
        $this->shoeColor = $data['shoeColor'];

        $this->difficultyFlags = $data['difficultyFlags'];
        $this->torchFlags = $data['torchFlags'];
        $this->consumableFlags = $data['consumableFlags'];
    }

    public function getCharacterInfo(): array
    {
        return [
            'name' => $this->name,
            'skinVariant' => $this->skinVariant,

            'voiceVariant' => $this->voiceVariant,
            'voicePitchOffset' => $this->voicePitchOffset,

            'hair' => $this->hair,
            'hairDye' => $this->hairDye,

            'accessoryVisibility' => $this->accessoryVisibility,
            'hideMisc' => $this->hideMisc,

            'hairColor' => $this->hairColor,
            'skinColor' => $this->skinColor,
            'eyeColor' => $this->eyeColor,
            'shirtColor' => $this->shirtColor,
            'underShirtColor' => $this->underShirtColor,
            'pantsColor' => $this->pantsColor,
            'shoeColor' => $this->shoeColor,

            'difficultyFlags' => $this->difficultyFlags,
            'torchFlags' => $this->torchFlags,
            'consumableFlags' => $this->consumableFlags,

            'health' => $this->health,
            'maxHealth' => $this->maxHealth,

            'uuid' => $this->uuid,

            'mana' => $this->mana,
            'maxMana' => $this->maxMana,

            'platformId' => $this->platformId,
            'platformIdentifier' => $this->platformIdentifier,
            'isHost' => $this->isHost,

            'inventory' => $this->inventory,
        ];
    }

    // ==============================
// Player Movement
// Packet 13 - Update Player
// ==============================

public function setPosition(
    float $x,
    float $y
): void {
    $this->positionX = $x;
    $this->positionY = $y;
}

public function getPositionX(): float
{
    return $this->positionX;
}

public function getPositionY(): float
{
    return $this->positionY;
}

    public function setSelectedItem(int $slot): void
    {
        $this->selectedItem = $slot;
    }

    public function getSelectedItem(): int
    {
        return $this->selectedItem;
    }

    public function setZoneFlags(string $flags): void
    {
        if (strlen($flags) !== 6) {
            throw new \InvalidArgumentException('Invalid player zone flags.');
        }
        $this->zoneFlags = $flags;
    }

    public function getZoneFlags(): string
    {
        return $this->zoneFlags;
    }
}

<?php

declare(strict_types=1);

namespace TerrariZ\Permission;

use InvalidArgumentException;
use LogicException;
use TerrariZ\Player\Player;
use TerrariZ\Plugin\Plugin;
use WeakMap;

final class PermissionManager
{
    /** @var array<string, Permission> */
    private array $permissions = [];

    /** @var array<string, Plugin> */
    private array $owners = [];

    /** @var WeakMap<Player, PermissionSubject> */
    private readonly WeakMap $players;
    private readonly PermissionStore $store;

    public function __construct(string $file)
    {
        $this->players = new WeakMap();
        $this->store = new PermissionStore($file);
        $this->registerDefaults();
    }

    private function registerDefaults(): void
    {
        $children = [];
        foreach ([
            'help' => PermissionDefault::EVERYONE,
            'players' => PermissionDefault::EVERYONE,
            'status' => PermissionDefault::OP,
            'plugins' => PermissionDefault::OP,
            'say' => PermissionDefault::OP,
            'kick' => PermissionDefault::OP,
            'time' => PermissionDefault::OP,
            'give' => PermissionDefault::OP,
            'drop' => PermissionDefault::OP,
            'stop' => PermissionDefault::OP,
            'op' => PermissionDefault::OP,
            'deop' => PermissionDefault::OP,
            'perm' => PermissionDefault::OP,
        ] as $command => $default) {
            $node = "terrariz.command.{$command}";
            $this->registerPermission(new Permission(
                $node, "Use the {$command} command", $default
            ));
            $children[$node] = true;
        }
        $this->registerPermission(new Permission(
            'terrariz.command',
            'Parent permission for all built-in commands',
            PermissionDefault::NOBODY,
            $children
        ));
        // These command nodes are ready for the upcoming Command API.
        // They do not expose the existing console-only commands to clients.
    }

    public function registerPermission(Permission $permission, ?Plugin $owner = null): void
    {
        $node = $permission->name;
        if (isset($this->permissions[$node])) {
            throw new InvalidArgumentException("Permission already registered: {$node}");
        }
        $this->permissions[$node] = $permission;
        if ($owner !== null) {
            $this->owners[$node] = $owner;
        }
    }

    public function getPermission(string $name): ?Permission
    {
        return $this->permissions[Permission::normalize($name, false)] ?? null;
    }

    /** @return array<string, Permission> */
    public function getPermissions(): array
    {
        return $this->permissions;
    }

    /** @internal Call when the server creates a player object. */
    public function attachPlayer(Player $player): void
    {
        if (!isset($this->players[$player])) {
            $this->players[$player] = new PermissionSubject();
        }
    }

    /** @internal Call when the player's session ends. */
    public function detachPlayer(Player $player): void
    {
        if (!isset($this->players[$player])) {
            return;
        }
        foreach ($this->players[$player]->attachments as $attachment) {
            $attachment->remove();
        }
        unset($this->players[$player]);
    }

    private function subject(Player $player): PermissionSubject
    {
        return $this->players[$player]
            ?? throw new LogicException('Player does not have an active permission session.');
    }

    /**
     * Trusted server code only. A real authentication provider, or a local
     * console operator who verified the player, must establish this identity.
     * Never call this with the raw name/UUID supplied by a network packet.
     */
    public function bindAuthenticatedAccount(Player $player, string $accountId): void
    {
        $accountId = PermissionStore::validateAccountId($accountId);
        $subject = $this->subject($player);
        if ($subject->accountId !== null && $subject->accountId !== $accountId) {
            throw new LogicException('A different account is already bound; reconnect first.');
        }
        // One active session per verified account.
        foreach ($this->players as $other => $otherSubject) {
            if ($other !== $player && $otherSubject->accountId === $accountId) {
                throw new LogicException('This account is already active.');
            }
        }
        $subject->accountId = $accountId;
    }

    public function getAccountId(Player $player): ?string
    {
        return isset($this->players[$player])
            ? $this->players[$player]->accountId
            : null;
    }

    public function isOperator(Player $player): bool
    {
        if (!isset($this->players[$player])) {
            return false;
        }
        $subject = $this->players[$player];
        return $subject->operatorOverride
            ?? ($subject->accountId !== null && $this->store->getAccount($subject->accountId)['operator']);
    }

    /** Set the current session operator status. */
    public function setOperator(Player $player, bool $value): void
    {
        $this->subject($player)->operatorOverride = $value;
    }

    public function clearOperatorOverride(Player $player): void
    {
        $this->subject($player)->operatorOverride = null;
    }

    /** Assign a temporary, session-only permission. */
    public function setPlayerPermission(Player $player, string $node, bool $value): void
    {
        $this->subject($player)->rules[Permission::normalize($node)] = $value;
    }

    public function unsetPlayerPermission(Player $player, string $node): void
    {
        $subject = $this->subject($player);
        unset($subject->rules[Permission::normalize($node)]);
    }

    public function setAccountOperator(string $accountId, bool $value): void
    {
        $this->store->setOperator($accountId, $value);
    }

    /** Pass null to delete the persistent assignment. */
    public function setAccountPermission(string $accountId, string $node, ?bool $value): void
    {
        $this->store->setPermission($accountId, $node, $value);
    }

    /** @return array{operator:bool,permissions:array<string,bool>} */
    public function getAccountPermissions(string $accountId): array
    {
        return $this->store->getAccount($accountId);
    }

    /** @return string[] */
    public function getAccountIds(): array
    {
        return $this->store->getAccountIds();
    }

    public function addAttachment(
        Player $player,
        Plugin $plugin,
        ?string $permission = null,
        bool $value = true
    ): PermissionAttachment {
        $subject = $this->subject($player);
        if (!$plugin->isEnabled()) {
            throw new LogicException('Cannot create an attachment for a disabled plugin.');
        }
        $attachment = new PermissionAttachment($plugin);
        if ($permission !== null) {
            $attachment->setPermission($permission, $value);
        }
        $subject->attachments[spl_object_id($attachment)] = $attachment;
        return $attachment;
    }

    public function removeAttachment(Player $player, PermissionAttachment $attachment): void
    {
        $subject = $this->subject($player);
        $id = spl_object_id($attachment);
        if (($subject->attachments[$id] ?? null) !== $attachment) {
            throw new InvalidArgumentException('Attachment does not belong to this player.');
        }
        $attachment->remove();
        unset($subject->attachments[$id]);
    }

    /** @internal Called on plugin disable, including a failed enable. */
    public function unregisterPlugin(Plugin $plugin): void
    {
        foreach ($this->players as $subject) {
            foreach ($subject->attachments as $id => $attachment) {
                if ($attachment->getPlugin() === $plugin) {
                    $attachment->remove();
                    unset($subject->attachments[$id]);
                }
            }
        }
        foreach ($this->owners as $node => $owner) {
            if ($owner === $plugin) {
                unset($this->owners[$node], $this->permissions[$node]);
            }
        }
    }

    public function hasPermission(Player $player, string $permission): bool
    {
        $node = Permission::normalize($permission, false);
        if (!isset($this->players[$player])) {
            return false;
        }

        $subject = $this->players[$player];
        $operator = $this->isOperator($player);
        $rules = $this->explicitRules($subject);

        // Direct exact rule, then the most specific matching wildcard.
        $direct = self::matchRule($node, $rules);
        if ($direct !== null) {
            return $direct;
        }

        // Registered parents can grant (or deny) child nodes. Unknown nodes
        // can still inherit from registered parents or match a wildcard.
        $explicitRoots = [];
        $defaultRoots = [];
        foreach ($this->permissions as $name => $definition) {
            $name = (string) $name;
            $rule = self::matchRule($name, $rules);
            if ($rule === true) {
                $explicitRoots[] = $name;
            }
            if ($rule !== false && $definition->default->grants($operator)) {
                $defaultRoots[] = $name;
            }
        }

        $inherited = $this->inherit($explicitRoots, $rules);
        if (array_key_exists($node, $inherited)) {
            return $inherited[$node];
        }

        $inherited = $this->inherit($defaultRoots, $rules);
        if (array_key_exists($node, $inherited)) {
            return $inherited[$node];
        }

        return ($this->permissions[$node] ?? null)?->default->grants($operator) ?? false;
    }

    /** @return array<string,bool> */
    private function explicitRules(PermissionSubject $subject): array
    {
        $rules = $subject->accountId === null
            ? []
            : $this->store->getAccount($subject->accountId)['permissions'];
        self::mergeRules($rules, $subject->rules);
        foreach ($subject->attachments as $attachment) {
            if ($attachment->isActive()) {
                self::mergeRules($rules, $attachment->getPermissions());
            }
        }
        return $rules;
    }

    /** A false assignment wins a conflict at the same specificity. */
    private static function mergeRules(array &$target, array $source): void
    {
        foreach ($source as $node => $value) {
            $target[$node] = ($target[$node] ?? true) && $value;
        }
    }

    private static function matchRule(string $node, array $rules): ?bool
    {
        if (array_key_exists($node, $rules)) {
            return $rules[$node];
        }
        $prefix = $node;
        while (($position = strrpos($prefix, '.')) !== false) {
            $prefix = substr($prefix, 0, $position);
            $wildcard = $prefix . '.*';
            if (array_key_exists($wildcard, $rules)) {
                return $rules[$wildcard];
            }
        }
        return $rules['*'] ?? null;
    }

    /**
     * Traverse granted parents once per pass. Denied children do not
     * propagate grants; cycles cannot recurse indefinitely.
     *
     * @param string[] $roots
     * @param array<string,bool> $direct
     * @return array<string,bool>
     */
    private function inherit(array $roots, array $direct): array
    {
        $visited = [];
        $result = [];
        while ($roots !== []) {
            $name = array_pop($roots);
            if (isset($visited[$name])) {
                continue;
            }
            $visited[$name] = true;
            $definition = $this->permissions[$name] ?? null;
            if ($definition === null) {
                continue;
            }
            foreach ($definition->children as $child => $value) {
                $child = (string) $child;
                $result[$child] = ($result[$child] ?? true) && $value;
                if ($value && self::matchRule($child, $direct) !== false) {
                    $roots[] = $child;
                }
            }
        }
        return $result;
    }
}

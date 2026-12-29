<?php

declare(strict_types=1);

namespace TerrariZ\Event\Player;

use TerrariZ\Event\Event;
use TerrariZ\Network\ClientSession;
use TerrariZ\Player\Player;

abstract class PlayerEvent extends Event
{
    public function __construct(
        private readonly Player $player,
        private readonly ClientSession $client
    ) {}

    public function getPlayer(): Player { return $this->player; }
    public function getClient(): ClientSession { return $this->client; }

    public function getSafeName(): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F\[\]]/', '', $this->player->getName()) ?? '';
        if ($name === '' || preg_match('//u', $name) !== 1) {
            return 'Player';
        }
        $name = substr($name, 0, 200);
        while (preg_match('//u', $name) !== 1) {
            $name = substr($name, 0, -1);
        }
        return $name;
    }
}

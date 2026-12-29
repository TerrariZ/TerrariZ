<?php

declare(strict_types=1);

namespace TerrariZ\Event\Player;

use TerrariZ\Network\ClientSession;
use TerrariZ\Player\Player;

final class PlayerJoinEvent extends PlayerAnnouncementEvent
{
    public function __construct(Player $player, ClientSession $client)
    {
        parent::__construct($player, $client);
        $this->setMessage('[SERVER] ' . $this->getSafeName() . ' has joined the game.');
    }
}

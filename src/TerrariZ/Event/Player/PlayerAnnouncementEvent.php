<?php

declare(strict_types=1);

namespace TerrariZ\Event\Player;

use InvalidArgumentException;

abstract class PlayerAnnouncementEvent extends PlayerEvent
{
    protected ?string $message = null;

    public function getMessage(): ?string { return $this->message; }

    /** Null suppresses the announcement without cancelling the join or quit. */
    public function setMessage(?string $message): void
    {
        if ($message !== null && !PlayerChatEvent::validText($message)) {
            throw new InvalidArgumentException('Invalid player announcement.');
        }
        $this->message = $message;
    }
}

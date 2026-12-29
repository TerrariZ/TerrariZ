<?php

declare(strict_types=1);

namespace TerrariZ\Event\Player;

use InvalidArgumentException;
use TerrariZ\Event\Cancellable;
use TerrariZ\Network\ClientSession;
use TerrariZ\Player\Player;

final class PlayerChatEvent extends PlayerEvent implements Cancellable
{
    public const MAX_CHAT_BYTES = 256;

    private bool $cancelled = false;
    private string $message;
    private ?string $format = null;

    public function __construct(Player $player, ClientSession $client, string $message)
    {
        parent::__construct($player, $client);
        $this->setMessage($message);
    }

    public function getMessage(): string { return $this->message; }

    public function setMessage(string $message): void
    {
        if (trim($message) === '' || !self::validText($message)) {
            throw new InvalidArgumentException('Invalid player chat message.');
        }
        $this->message = $message;
        // A later edit must not leave an oversized custom message.
        if ($this->format !== null && !self::validText($this->render($this->format))) {
            $this->format = null;
        }
    }

    public function getFormat(): ?string { return $this->format; }

    /** Null restores native player-authored Terraria chat. */
    public function setFormat(?string $format): void
    {
        if ($format !== null && ($format === '' || !self::validText($this->render($format)))) {
            throw new InvalidArgumentException('Custom chat output exceeds 256 bytes or contains invalid text.');
        }
        $this->format = $format;
    }

    public function getFormattedMessage(): ?string
    {
        return $this->format === null ? null : $this->render($this->format);
    }

    public function isCancelled(): bool { return $this->cancelled; }
    public function setCancelled(bool $cancelled = true): void { $this->cancelled = $cancelled; }

    private function render(string $format): string
    {
        // Only the trusted format can introduce Terraria tags. User values are literal.
        return strtr($format, [
            '{username}' => $this->getSafeName(),
            '{message}' => strtr($this->message, ['[' => '［', ']' => '］']),
        ]);
    }

    public static function validText(string $text): bool
    {
        return strlen($text) <= self::MAX_CHAT_BYTES
            && preg_match('//u', $text) === 1
            && preg_match('/[\x00-\x1F\x7F]/', $text) === 0;
    }
}

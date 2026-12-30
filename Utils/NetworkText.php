<?php

declare(strict_types=1);

namespace TerrariZ\Utils;

use TerrariZ\Network\PacketReader;
use TerrariZ\Network\PacketWriter;

final class NetworkText
{

/*
NetworkText
Size	Description	Type	Notes
1	Mode	Byte	Enum: 0 = Literal, 1 = Formattable, 2 = LocalizationKey
?	Text	String	-
1	SubstitutionList Length	Byte	Only if Mode != Literal
?	SubstitutionList	NetworkText[]	Only if Mode != Literal
*/

    public const MODE_LITERAL = 0;
    public const MODE_FORMATTABLE = 1;
    public const MODE_LOCALIZATION_KEY = 2;

    private int $mode;
    private string $text;

    /** @var NetworkText[] */
    private array $substitutions;

    public function __construct(
        string $text,
        int $mode = self::MODE_LITERAL,
        array $substitutions = []
    ) {
        if ($mode < self::MODE_LITERAL || $mode > self::MODE_LOCALIZATION_KEY) {
            throw new \InvalidArgumentException('Invalid NetworkText mode.');
        }

        if (count($substitutions) > 255) {
            throw new \InvalidArgumentException(
                'Too many NetworkText substitutions.'
            );
        }

        foreach ($substitutions as $substitution) {
            if (!$substitution instanceof self) {
                throw new \InvalidArgumentException(
                    'Substitutions must be NetworkText instances.'
                );
            }
        }

        $this->mode = $mode;
        $this->text = $text;
        $this->substitutions = $substitutions;
    }

    public static function literal(string $text): self
    {
        return new self($text, self::MODE_LITERAL);
    }

    public static function formattable(
        string $text,
        array $substitutions = []
    ): self {
        return new self($text, self::MODE_FORMATTABLE, $substitutions);
    }

    public static function localization(
        string $key,
        array $substitutions = []
    ): self {
        return new self($key, self::MODE_LOCALIZATION_KEY, $substitutions);
    }

    public function getMode(): int
    {
        return $this->mode;
    }

    public function getText(): string
    {
        return $this->text;
    }

    /** @return NetworkText[] */
    public function getSubstitutions(): array
    {
        return $this->substitutions;
    }

    public function write(PacketWriter $writer): void
    {
        $writer->writeByte($this->mode);
        $writer->writeString($this->text);

        if ($this->mode !== self::MODE_LITERAL) {
            $writer->writeByte(count($this->substitutions));

            foreach ($this->substitutions as $substitution) {
                $substitution->write($writer);
            }
        }
    }

    public static function read(PacketReader $reader): self
    {
        $mode = $reader->readByte();

        if ($mode > self::MODE_LOCALIZATION_KEY) {
            throw new \UnexpectedValueException(
                "Unknown NetworkText mode: {$mode}"
            );
        }

        $text = $reader->readString();

        $substitutions = [];

        if ($mode !== self::MODE_LITERAL) {
            $count = $reader->readByte();

            for ($i = 0; $i < $count; $i++) {
                $substitutions[] = self::read($reader);
            }
        }

        return new self($text, $mode, $substitutions);
    }
}

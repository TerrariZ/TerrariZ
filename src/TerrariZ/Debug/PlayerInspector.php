<?php

declare(strict_types=1);

namespace TerrariZ\Debug;

use TerrariZ\Player\Player;

final class PlayerInspector
{
    public static function inspect(Player $player): void
    {
        $data = $player->getCharacterInfo();

        echo PHP_EOL;
        echo "========================================" . PHP_EOL;
        echo "           PLAYER INSPECTOR             " . PHP_EOL;
        echo "========================================" . PHP_EOL;

        echo "Player ID: " . $player->getId() . PHP_EOL;
        echo "Name: " . $data['name'] . PHP_EOL;

        echo PHP_EOL . "--- Appearance ---" . PHP_EOL;

        echo "Skin Variant: " . $data['skinVariant'] . PHP_EOL;
        echo "Hair: " . $data['hair'] . PHP_EOL;
        echo "Hair Dye: " . $data['hairDye'] . PHP_EOL;

        echo PHP_EOL . "--- Colours ---" . PHP_EOL;

        foreach ([
            'hairColor',
            'skinColor',
            'eyeColor',
            'shirtColor',
            'underShirtColor',
            'pantsColor',
            'shoeColor'
        ] as $colour) {
            echo $colour . ': RGB('
                . implode(', ', $data[$colour])
                . ')' . PHP_EOL;
        }

        echo PHP_EOL . "--- Flags ---" . PHP_EOL;

        echo "Hide Visuals: " . $data['hideVisuals'] . PHP_EOL;
        echo "Hide Visuals 2: " . $data['hideVisuals2'] . PHP_EOL;
        echo "Hide Misc: " . $data['hideMisc'] . PHP_EOL;
        echo "Difficulty: " . $data['difficultyFlags'] . PHP_EOL;
        echo "Torch Flags: " . $data['torchFlags'] . PHP_EOL;

        echo "========================================" . PHP_EOL;
    }
}
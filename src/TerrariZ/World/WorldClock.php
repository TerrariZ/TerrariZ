<?php

declare(strict_types=1);

namespace TerrariZ\World;

use InvalidArgumentException;

final class WorldClock
{
    public const DAY_LENGTH = 54000;
    public const NIGHT_LENGTH = 32400;
    public const CYCLE_LENGTH = 86400;

    private float $cycleTime;

    private float $lastUpdate;

    private float $speed = 1.0;

    private bool $frozen = false;

    public function __construct(
        bool $dayTime,
        float $time
    ) {
        if (!is_finite($time) || $time < 0) {
            throw new InvalidArgumentException(
                'Invalid initial world time.'
            );
        }

        $this->cycleTime = fmod(
            $dayTime
                ? $time
                : self::DAY_LENGTH + $time,
            self::CYCLE_LENGTH
        );

        $this->lastUpdate =
            hrtime(true) / 1_000_000_000;
    }

    public function tick(): void
    {
        $now = hrtime(true) / 1_000_000_000;

        $elapsed = $now - $this->lastUpdate;

        $this->lastUpdate = $now;

        if ($this->frozen) {
            return;
        }

        $this->cycleTime = fmod(
            $this->cycleTime
                + ($elapsed * 60 * $this->speed),
            self::CYCLE_LENGTH
        );
    }

    public function getSnapshot(): array
    {
        $this->tick();

        $dayTime = $this->cycleTime
            < self::DAY_LENGTH;

        $time = $dayTime
            ? $this->cycleTime
            : $this->cycleTime - self::DAY_LENGTH;

        return [
            'dayTime' => $dayTime,
            'time' => (int) $time,
        ];
    }

    public function setFrozen(bool $frozen): void
    {
        $this->tick();

        $this->frozen = $frozen;
    }

    public function isFrozen(): bool
    {
        return $this->frozen;
    }

    public function setSpeed(float $speed): void
    {
        if (!is_finite($speed) || $speed < 0) {
            throw new InvalidArgumentException(
                'Invalid world time speed.'
            );
        }

        $this->tick();

        $this->speed = $speed;
    }

    public function getSpeed(): float
    {
        return $this->speed;
    }

    public function setTime(bool $dayTime, float $time): void
    {
        $limit = $dayTime ? self::DAY_LENGTH : self::NIGHT_LENGTH;

        if (!is_finite($time) || $time < 0 || $time >= $limit) {
            throw new InvalidArgumentException('Invalid world time.');
        }

        $this->cycleTime = ($dayTime ? 0 : self::DAY_LENGTH) + $time;
        $this->lastUpdate = hrtime(true) / 1_000_000_000;
    }
}

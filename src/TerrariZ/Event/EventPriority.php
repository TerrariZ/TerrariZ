<?php

declare(strict_types=1);

namespace TerrariZ\Event;

enum EventPriority: int
{
    case LOWEST = 0;
    case LOW = 1;
    case NORMAL = 2;
    case HIGH = 3;
    case HIGHEST = 4;
}

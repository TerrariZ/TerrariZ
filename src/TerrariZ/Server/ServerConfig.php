<?php

declare(strict_types=1);

namespace TerrariZ\Server;

final class ServerConfig
{
    /*
    |--------------------------------------------------------------------------
    | Network configuration
    |--------------------------------------------------------------------------
    */

    public const SERVER_IP = '0.0.0.0';

    public const SERVER_PORT = 7777;

    public const MAX_PLAYERS = 256;

    /*
    |--------------------------------------------------------------------------
    | World configuration
    |--------------------------------------------------------------------------
    */

    public const WORLD_FILE = 'test.wld';


    /*
    |--------------------------------------------------------------------------
    | Terraria configuration
    |--------------------------------------------------------------------------
    */

    public const SERVER_NAME = 'TerrariZ Server';

    public const PROTOCOL_VERSION = 329;

    public const GAME_VERSION =
        'Terraria' . self::PROTOCOL_VERSION;

    public const PASSWORD_ENABLED = true;

    public const SERVER_PASSWORD = 'test';
    /*
    |--------------------------------------------------------------------------
    | Network limits
    |--------------------------------------------------------------------------
    */

    public const READ_SIZE = 8192;

    public const MAX_PACKET_SIZE = 65535;

    public const MAX_BUFFER_SIZE = 1048576;

    /*
    |--------------------------------------------------------------------------
    | Development configuration
    |--------------------------------------------------------------------------
    */

    public const DEBUG_MODE = true;

    public const LOG_PACKETS = true;
}
<?php

declare(strict_types=1);

require_once __DIR__ . '/autoload.php';

use TerrariZ\Command\CommandManager;
use TerrariZ\Network\ClientSession;
use TerrariZ\Network\Packet;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\PacketWriter;
use TerrariZ\NetworkProtocol\PlayerInventorySlotPacket;
use TerrariZ\NetworkProtocol\PlayerItemAnimationPacket;
use TerrariZ\NetworkProtocol\ItemUseSoundPacket;
use TerrariZ\NetworkProtocol\ItemDespawnPacket;
use TerrariZ\NetworkProtocol\NetModulePacket;
use TerrariZ\NetworkProtocol\PlayerHealthPacket;
use TerrariZ\Server\Server;

function gameplayCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException("[FAIL] {$message}");
    }

    echo "[PASS] {$message}\n";
}

/** @return list<Packet> */
function drain(ClientSession $client): array
{
    $data = $client->getOutgoingData();
    $client->consumeOutgoingData(strlen($data));

    $packets = [];
    while ($data !== '') {
        $length = unpack('v', substr($data, 0, 2))[1];
        if ($length < 3 || $length > strlen($data)) {
            throw new RuntimeException('Invalid queued frame.');
        }
        $packets[] = Packet::decode(substr($data, 0, $length));
        $data = substr($data, $length);
    }
    return $packets;
}

function packetIds(array $packets): array
{
    return array_map(static fn (Packet $packet): int => $packet->id, $packets);
}

$server = new Server();
$aSocket = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
$bSocket = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);

if ($aSocket === false || $bSocket === false) {
    throw new RuntimeException('Could not create offline test sockets.');
}

$a = new ClientSession(1, $aSocket, 'offline-test');
$b = new ClientSession(2, $bSocket, 'offline-test');

try {
    $server->completeAuthentication($a);
    $server->completeAuthentication($b);

    foreach ([$a, $b] as $client) {
        $client->getPlayer()->setSpawnInfo(
            $server->getWorld()->getSpawnX(),
            $server->getWorld()->getSpawnY(),
            0, 0, 0, 0, 1
        );
        $client->setState(ClientSession::STATE_PLAYING);
        drain($client);
    }

    $a->getPlayer()->setInventorySlot(0, 1, 0, 6, 0);

    $server->synchronizePlayerJoin($b);
    $packets = drain($b);
    $ids = packetIds($packets);

    gameplayCheck(
        count(array_filter($ids, static fn (int $id): bool => $id === 5)) === 99,
        'Join snapshot includes 99 visible inventory/equipment slots.'
    );
    gameplayCheck(
        count(array_intersect([4, 12, 13, 14, 16, 36, 42, 50, 147], $ids)) === 9,
        'Join snapshot includes appearance, movement and player state.'
    );
    drain($a);

    $packet = PlayerInventorySlotPacket::create(0, 1, 5, 0, 2);
    (new PlayerInventorySlotPacket())->handle(new PacketReader($packet->payload), $a, $server);
    gameplayCheck($a->getPlayer()->getInventorySlot(1)['stack'] === 5, 'Inventory change stored.');
    gameplayCheck(packetIds(drain($b)) === [5], 'Visible inventory change relayed.');
    gameplayCheck(drain($a) === [], 'Inventory change not echoed to source.');

    $private = PlayerInventorySlotPacket::create(0, 99, 1, 0, 2);
    (new PlayerInventorySlotPacket())->handle(new PacketReader($private->payload), $a, $server);
    gameplayCheck(drain($b) === [], 'Private bank slot not broadcast.');

    $health = PlayerHealthPacket::create(0, 90, 100);
    (new PlayerHealthPacket())->handle(new PacketReader($health->payload), $a, $server);
    gameplayCheck($a->getPlayer()->getHealth() === 90 && packetIds(drain($b)) === [16], 'Health changes relayed.');

    $animation = PlayerItemAnimationPacket::create(0, 0.5, 11, 12);
    (new PlayerItemAnimationPacket())->handle(new PacketReader($animation->payload), $a, $server);
    gameplayCheck(drain($b)[0]->encode() === $animation->encode(), 'Animation relayed byte-for-byte.');

    (new ItemUseSoundPacket())->handle(new PacketReader("\x00"), $a, $server);
    gameplayCheck(packetIds(drain($b)) === [152], 'Item use sound relayed.');

    $writer = new PacketWriter();
    $writer->writeUInt16(NetModulePacket::TEXT_MODULE)->writeString('Say')->writeString('Hello');
    (new NetModulePacket())->handle(new PacketReader($writer->getBuffer()), $a, $server);
    gameplayCheck(packetIds(drain($a)) === [82] && packetIds(drain($b)) === [82], 'Chat echoed to both players.');

    $manager = $server->getItemManager();
    $entity = $manager->spawn(2, 1, $a->getPlayer()->getPositionX(), $a->getPlayer()->getPositionY());
    gameplayCheck($entity !== null && $manager->getCount() === 1, 'Server item entity spawned.');
    gameplayCheck(packetIds(drain($a)) === [21] && packetIds(drain($b)) === [21], 'Item spawn broadcast.');

    (new ItemDespawnPacket())->handle(new PacketReader(pack('v', $entity->id)), $a, $server);
    gameplayCheck($manager->getCount() === 0, 'First nearby pickup retires entity.');
    gameplayCheck(packetIds(drain($a)) === [21] && packetIds(drain($b)) === [21], 'Item removal broadcast.');
    gameplayCheck(!$manager->requestPickup($b, $entity->id), 'Second pickup cannot claim retired entity.');

    $commands = new CommandManager($server);
    $commands->execute('give #0 2 3');
    gameplayCheck(
        $a->getPlayer()->getInventorySlot(2)['stack'] === 3,
        'Console give fills empty inventory slot.'
    );
    gameplayCheck(packetIds(drain($a)) === [5] && packetIds(drain($b)) === [5], 'Give sends authoritative slot update.');
    $commands->execute('time noon');
    gameplayCheck($server->getWorldClock()->getSnapshot()['dayTime'], 'Console time updates world clock.');
    gameplayCheck(packetIds(drain($a)) === [18] && packetIds(drain($b)) === [18], 'Time sent to both players.');

    echo "[SUCCESS] Gameplay packet integration checks completed.\n";
} finally {
    $server->releasePlayerSlot($a);
    $server->releasePlayerSlot($b);
    socket_close($aSocket);
    socket_close($bSocket);
}

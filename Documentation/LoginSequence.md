Without Password:
client sends [1] - > Server sends [3] 

With Password
client sends [1] -> server responds with [37] -> Client Responds with [38] (password input), IF password invalid, Server sends [2], else Server sends [3] 


After Server sends [3] (player Slot info):
Client Sends [4] (Player Info)
Client Sends [68] (Client UUID)
Client Sends [16] (Player HP)
Client Sends [42] (Player Mana)
Client Sends [50] (Player Buff)
Client sends [147] (Player Set Active Loadout)
Client Sends [164] (Player Platform Info)
Then client sends 128 Batches of [5] (Inventory Slot Data)
Client sends [6] (Request World Data)






├── PlayerSetLoadoutPacket.php   (#147)

Field	Type	Bytes	Decoded
Player ID	byte	00	0
Loadout ID	byte	00	0
Accessory visibility	ushort	00 00	0


└── PlayerPlatformInfoPacket.php (#164)

Packet structure:
Field	Type	Bytes	Decoded
Player Index	byte	00	0
Platform ID	byte	0A	10
Player ID	String	00	Empty string
Is Host	bool	00	false

ID	Platform
0	None
1	Stadia
2	Xbox
3	PlayStation
4	Editor
5	Nintendo
6	Steam
7	Game Center
8	Google
9	Unknown PC
10	Unknown Mobile
11	Unknown Console


terrariz packet convention
Feature	Inbound	Outbound
PACKET_ID constant	Yes	Yes
getId()	Yes	Yes
Implements PacketInterface	Yes	No
handle()	Yes	No
create()	No	Yes
PacketReader	Yes	No
PacketWriter	When responding	Yes
Registered in PacketRegistry	Yes	No
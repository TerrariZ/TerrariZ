[50] (Player Buff)
[147] (Player Set Active Loadout)
[164] (Player Platform Info)
128 Batches of [5] (Inventory Slot Data)
[6] (Request World Data)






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



Size	Description	Type	Notes
1	Player ID	Byte	-
2	HP	Int16	-
2	Max HP	Int16	-


Server <-> Client (Sync)
Size	Description	Type	Notes
1	Player ID	Byte	-
2	Mana	Int16	-
2	Max Mana	Int16	-
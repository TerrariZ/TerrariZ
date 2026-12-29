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
Server Responds with Packet [8]
Client sends [8] (Request Essential Tiles)
Server responds with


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

Tile Structure
Size	Description	Type	Notes
1	Flags1	Byte	BitFlags: 1= Active, 2= Lighted, 4 = HasWall, 8 = HasLiquid, 16 = Wire1, 32 = HalfBrick, 64 = Actuator, 128 = Inactive
1	Flags2	Byte	BitFlags: 1 = Wire2, 2 = Wire3, 4 = HasColor, 8 = HasWallColor, 16 = Slope1, 32 = Slope2, 64 = Slope3, 128 = Wire4
1	Color	Byte	Only if HasColor
1	Wall Color	Byte	Only if HasWallColor
2	Type	UInt16	Only if Active
2	FrameX	Int16	Only if Active && tileFrameImportant
2	FrameY	Int16	Only if Active && tileFrameImportant
1	Wall	UInt16	Only if HasWall
1	Liquid	Byte	Only if HasLiquid
1	LiquidType	Byte	Only if HasLiquid
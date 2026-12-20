<?php
/*
 * AzyreAC - Anticheat plugin for PocketMine-MP (API 2.0.0)
 * Copyright (C) AzyreAC contributors
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */
namespace AzyreAC;

use pocketmine\Player;

class Ping{

	/**
	 * Returns the player's ping in milliseconds.
	 * getPing() is not present on every PocketMine API, so it is looked up
	 * defensively and 0 is returned when the method does not exist.
	 * :: YOUR API REQUIRES getPing()
	 * 
	 * @param Player $player
	 *
	 * @return int
	 */
	public static function of(Player $player){
		if(method_exists($player, "getPing")){
			return (int) $player->getPing();
		}
		return 0;
	}
}

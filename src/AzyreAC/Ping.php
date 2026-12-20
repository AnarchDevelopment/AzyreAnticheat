<?php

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

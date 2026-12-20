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

class ViolationManager{

	/** @var AzyreAC */
	private $plugin;

	/** @var int[][] player name => check => vl */
	private $violations = [];

	public function __construct(AzyreAC $plugin){
		$this->plugin = $plugin;
	}

	/**
	 * Increases the violation level for the given player/check and returns the new value
	 *
	 * @param Player $player
	 * @param string $check
	 * @param int    $amount
	 *
	 * @return int
	 */
	public function addViolation(Player $player, $check, $amount = 1){
		$name = strtolower($player->getName());
		if(!isset($this->violations[$name])){
			$this->violations[$name] = [];
		}
		if(!isset($this->violations[$name][$check])){
			$this->violations[$name][$check] = 0;
		}
		$this->violations[$name][$check] += max(1, (int) $amount);

		return $this->violations[$name][$check];
	}

	/**
	 * @param Player $player
	 * @param string $check
	 *
	 * @return int
	 */
	public function getViolation(Player $player, $check){
		$name = strtolower($player->getName());
		return isset($this->violations[$name][$check]) ? $this->violations[$name][$check] : 0;
	}

	/**
	 * @param Player $player
	 */
	public function removePlayer(Player $player){
		unset($this->violations[strtolower($player->getName())]);
	}
}

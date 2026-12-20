<?php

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

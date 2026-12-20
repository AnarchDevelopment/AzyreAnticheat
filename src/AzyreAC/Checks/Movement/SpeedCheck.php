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
namespace AzyreAC\Checks\Movement;

use AzyreAC\AzyreAC;
use AzyreAC\Checks\Check;
use AzyreAC\Ping;
use pocketmine\entity\Attribute;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\level\Location;
use pocketmine\Player;

class SpeedCheck extends Check{

	/** @var float[] player name => last move timestamp */
	private $lastTime = [];

	/** @var array[] player name => list of [dt, distXZ] samples */
	private $samples = [];

	/** @var int[] player name => consecutive flagged windows */
	private $buffer = [];

	/** @var float[] player name => knockback grace end timestamp */
	private $knockback = [];

	public function __construct(AzyreAC $plugin){
		parent::__construct($plugin);
		$this->registerOption(new \AzyreAC\Checks\CheckOption("multiplier", "speed.multiplier", "Multiplier applied over expected sprint speed before flagging", "float", 1.7));
		$this->registerOption(new \AzyreAC\Checks\CheckOption("slack", "speed.slack", "Fixed blocks/second always allowed for packet jitter", "float", 0.5));
		$this->registerOption(new \AzyreAC\Checks\CheckOption("ping-multiplier", "speed.ping-multiplier", "Ping compensation factor for extra blocks/second", "float", 1.0));
		$this->registerOption(new \AzyreAC\Checks\CheckOption("min-flags", "speed.min-flags", "Consecutive flagged windows before an alert is fired", "int", 2));
	}

	public function getName(){
		return "Speed";
	}

	public function getType(){
		return "Horizontal";
	}

	/**
	 * Records the moment a player was damaged with knockback so the speed
	 * check is relaxed while they are being pushed
	 *
	 * @param Player $player
	 * @param float  $duration seconds
	 */
	public function markKnockback(Player $player, $duration = 0.75){
		$this->knockback[$player->getName()] = microtime(true) + $duration;
	}

	public function onMove(PlayerMoveEvent $event, Player $player, Location $from, Location $to){
		if($this->isExempt($player)){
			return;
		}

		// in water the client handles movement differently, skip
		if($this->isInLiquid($player)){
			return;
		}

		if($from->getLevel() !== $to->getLevel()){
			$this->reset($player);
			return;
		}

		$name = $player->getName();

		// recently knocked back
		if(isset($this->knockback[$name]) and microtime(true) < $this->knockback[$name]){
			return;
		}

		$dx = $to->x - $from->x;
		$dz = $to->z - $from->z;
		$dist = hypot($dx, $dz);

		// huge jumps are teleports
		if($dist > 8){
			$this->reset($player);
			return;
		}

		$now = microtime(true);
		$dt = isset($this->lastTime[$name]) ? $now - $this->lastTime[$name] : 0.05;

		// idle / lag gap: start a fresh window
		if($dt > 1.0){
			$this->samples[$name] = [];
		}

		// near-duplicate packets (bursts within a few ms) are ignored so the
		// window keeps real elapsed time; clamping the dt would under-measure
		// the actual speed when the client sends more than 20 packets/second
		if($dt < 0.005){
			$this->lastTime[$name] = $now;
			return;
		}
		$this->lastTime[$name] = $now;

		if(!isset($this->samples[$name])){
			$this->samples[$name] = [];
		}
		$this->samples[$name][] = [$dt, $dist];
		$this->samples[$name] = $this->trimWindow($this->samples[$name], 1.0);

		$totalTime = 0.0;
		$totalDist = 0.0;
		foreach($this->samples[$name] as $sample){
			$totalTime += $sample[0];
			$totalDist += $sample[1];
		}

		if($totalTime < 0.5){
			return;
		}

		$speedBps = $totalDist / $totalTime;

		// attribute 0.1 == 4.317 blocks/sec walking; never assume slower than sprint (0.13)
		$attributeMap = $player->getAttributeMap();
		if($attributeMap === null){ // player is closing down
			return;
		}
		$attribute = $attributeMap->getAttribute(Attribute::MOVEMENT_SPEED);
		$baseBps = max($attribute !== null ? $attribute->getValue() : 0.13, 0.13) * 43.17;

		$ping = Ping::of($player);
		$maxBps = $baseBps * (float) $this->plugin->getConfig()->getNested("speed.multiplier", 1.7)
			+ (float) $this->plugin->getConfig()->getNested("speed.slack", 0.5)
			+ $baseBps * ($ping / 1000) * (float) $this->plugin->getConfig()->getNested("speed.ping-multiplier", 1.0);

		if($speedBps > $maxBps){
			if(!isset($this->buffer[$name])){
				$this->buffer[$name] = 0;
			}
			$this->buffer[$name]++;

			if($this->buffer[$name] >= (int) $this->plugin->getConfig()->getNested("speed.min-flags", 2)){
				$this->plugin->flag($player, $this->getName(), $this->getType(), "speed: " . round($speedBps, 2) . " b/s max: " . round($maxBps, 2), max(1, round($speedBps / $maxBps)));
				if($this->shouldEnforce()){
					$this->enforceMove($player, $from);
				}
			}
		}else{
			unset($this->buffer[$name]);
		}
	}

	/**
	 * 
	 * Keeps only the newest samples that fit inside $maxTime seconds
	 *
	 * @param array $samples
	 * @param float $maxTime
	 *
	 * @return array
	 */
	private function trimWindow(array $samples, $maxTime){
		$kept = [];
		$total = 0.0;
		for($i = count($samples) - 1; $i >= 0; $i--){
			if($total + $samples[$i][0] > $maxTime){
				break;
			}
			$total += $samples[$i][0];
			array_unshift($kept, $samples[$i]);
		}
		return $kept;
	}

	/**
	 * @param Player $player
	 */
	private function reset(Player $player){
		$name = $player->getName();
		unset($this->lastTime[$name], $this->samples[$name], $this->buffer[$name]);
	}

	public function removePlayer(Player $player){
		parent::removePlayer($player);
		$this->reset($player);
		unset($this->knockback[$player->getName()]);
	}
}

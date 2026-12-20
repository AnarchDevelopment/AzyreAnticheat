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
use pocketmine\entity\Effect;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\level\Location;
use pocketmine\Player;

class MotionCheck extends Check{

	/** @var float[] player name => last move timestamp */
	private $lastTime = [];

	/** @var array[] player name => list of [dt, distUp] samples */
	private $upSamples = [];

	/** @var array[] player name => list of [dt, distDown] samples */
	private $downSamples = [];

	/** @var int[] player name => consecutive flagged up windows */
	private $upBuffer = [];

	/** @var int[] player name => consecutive flagged down windows */
	private $downBuffer = [];

	/** @var float[] player name => knockback grace end timestamp */
	private $knockback = [];

	public function __construct(AzyreAC $plugin){
		parent::__construct($plugin);
		$this->registerOption(new \AzyreAC\Checks\CheckOption("up-multiplier", "motion.up-multiplier", "Multiplier applied over max legit jump velocity", "float", 1.3));
		$this->registerOption(new \AzyreAC\Checks\CheckOption("up-tolerance", "motion.up-tolerance", "Fixed blocks/second always allowed on upward speed", "float", 1.0));
		$this->registerOption(new \AzyreAC\Checks\CheckOption("max-down", "motion.max-down", "Max falling speed in blocks/second before flagging", "float", 110.0));
		$this->registerOption(new \AzyreAC\Checks\CheckOption("min-flags", "motion.min-flags", "Consecutive flagged windows before an alert is fired", "int", 2));
	}

	public function getName(){
		return "Motion";
	}

	public function getType(){
		return "Vertical";
	}

	/**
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

		if($this->isInLiquid($player)){
			return;
		}

		if($from->getLevel() !== $to->getLevel()){
			$this->reset($player);
			return;
		}

		$dy = $to->y - $from->y;

		// teleports
		if(abs($dy) > 10){
			$this->reset($player);
			return;
		}

		$name = $player->getName();

		// recently knocked back (hit, TNT, ...)
		if(isset($this->knockback[$name]) and microtime(true) < $this->knockback[$name]){
			return;
		}

		$now = microtime(true);
		$dt = isset($this->lastTime[$name]) ? $now - $this->lastTime[$name] : 0.05;

		// idle / lag gap: start fresh windows
		if($dt > 1.0){
			$this->upSamples[$name] = [];
			$this->downSamples[$name] = [];
		}

		// near-duplicate packets (bursts within a few ms) are ignored so the
		// windows keep real elapsed time; clamping the dt would under-measure
		// the actual speed when the client sends more than 20 packets/second
		if($dt < 0.005){
			$this->lastTime[$name] = $now;
			return;
		}
		$this->lastTime[$name] = $now;

		if($dy > 0){
			if(!isset($this->upSamples[$name])){
				$this->upSamples[$name] = [];
			}
			$this->upSamples[$name][] = [$dt, $dy];
			$this->upSamples[$name] = $this->trimWindow($this->upSamples[$name], 1.0);

			$totalTime = 0.0;
			$totalDy = 0.0;
			foreach($this->upSamples[$name] as $sample){
				$totalTime += $sample[0];
				$totalDy += $sample[1];
			}

			if($totalTime >= 0.5){
				$upBps = $totalDy / $totalTime;

				// max legit upward speed: jump velocity (0.42 blocks/tick == 8.4 blocks/sec) + Jump Boost
				$jumpAmplifier = 0;
				if($player->hasEffect(Effect::JUMP)){
					$jumpAmplifier = $player->getEffect(Effect::JUMP)->getAmplifier();
				}
				$jumpPeakBps = 8.4 * (1 + 0.5 * $jumpAmplifier);
				$maxUpBps = $jumpPeakBps * (float) $this->plugin->getConfig()->getNested("motion.up-multiplier", 1.3)
					+ (float) $this->plugin->getConfig()->getNested("motion.up-tolerance", 1.0);

				if($upBps > $maxUpBps){
					if(!isset($this->upBuffer[$name])){
						$this->upBuffer[$name] = 0;
					}
					$this->upBuffer[$name]++;

				if($this->upBuffer[$name] >= (int) $this->plugin->getConfig()->getNested("motion.min-flags", 2)){
					$this->plugin->flag($player, $this->getName(), $this->getType(), "up: " . round($upBps, 2) . " b/s max: " . round($maxUpBps, 2), max(1, round($upBps / $maxUpBps)));
					if($this->shouldEnforce()){
						$this->enforceMove($player, $from);
					}
				}
				}else{
					unset($this->upBuffer[$name]);
				}
			}
		}elseif($dy < 0){
			if(!isset($this->downSamples[$name])){
				$this->downSamples[$name] = [];
			}
			$this->downSamples[$name][] = [$dt, -$dy];
			$this->downSamples[$name] = $this->trimWindow($this->downSamples[$name], 1.0);

			$totalTime = 0.0;
			$totalDy = 0.0;
			foreach($this->downSamples[$name] as $sample){
				$totalTime += $sample[0];
				$totalDy += $sample[1];
			}

			if($totalTime >= 0.5){
				$downBps = $totalDy / $totalTime;
				$maxDownBps = (float) $this->plugin->getConfig()->getNested("motion.max-down", 110.0);

				if($downBps > $maxDownBps){
					if(!isset($this->downBuffer[$name])){
						$this->downBuffer[$name] = 0;
					}
					$this->downBuffer[$name]++;

				if($this->downBuffer[$name] >= (int) $this->plugin->getConfig()->getNested("motion.min-flags", 2)){
					$this->plugin->flag($player, $this->getName(), $this->getType(), "down: " . round($downBps, 2) . " b/s max: " . round($maxDownBps, 2), max(1, round($downBps / $maxDownBps)));
					if($this->shouldEnforce()){
						$this->enforceMove($player, $from);
					}
				}
				}else{
					unset($this->downBuffer[$name]);
				}
			}
		}
	}

	/**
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
		unset($this->lastTime[$name], $this->upSamples[$name], $this->downSamples[$name], $this->upBuffer[$name], $this->downBuffer[$name]);
	}

	public function removePlayer(Player $player){
		parent::removePlayer($player);
		$this->reset($player);
		unset($this->knockback[$player->getName()]);
	}
}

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
use pocketmine\block\Block;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\level\Location;
use pocketmine\math\Vector3;
use pocketmine\Player;

class GlideCheck extends Check{

	/** @var float[] player name => last move timestamp */
	private $lastTime = [];

	/** @var float[] player name => total continuous airborne time */
	private $airTime = [];

	/** @var array[] player name => list of [dt, dy] samples */
	private $samples = [];

	/** @var int[] player name => consecutive flagged windows */
	private $buffer = [];

	/** @var float[] player name => knockback grace end timestamp */
	private $knockback = [];

	public function __construct(AzyreAC $plugin){
		parent::__construct($plugin);
		$this->registerOption(new \AzyreAC\Checks\CheckOption("min-air-time", "glide.min-air-time", "Seconds a player must stay airborne before being checked", "float", 2.0));
		$this->registerOption(new \AzyreAC\Checks\CheckOption("max-glide", "glide.max-glide", "Maximum average fall speed considered legitimate", "float", 18.0));
		$this->registerOption(new \AzyreAC\Checks\CheckOption("min-flags", "glide.min-flags", "Consecutive flagged windows before an alert is fired", "int", 2));
	}

	public function getName(){
		return "Glide";
	}

	public function getType(){
		return "Slow Fall";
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

		// players inside a liquid (water/lava) are never checked: swimming/diving
		// moves downward slowly and would look exactly like slow fall
		if($this->isInLiquid($player)){
			$this->reset($player);
			return;
		}

		if($from->getLevel() !== $to->getLevel()){
			$this->reset($player);
			return;
		}

		$name = $player->getName();

		if(isset($this->knockback[$name]) and microtime(true) < $this->knockback[$name]){
			return;
		}

		$dy = $to->y - $from->y;

		// teleports
		if(abs($dy) > 10){
			$this->reset($player);
			return;
		}

		// an ascent starts a fresh fall trajectory: without this, hopping or
		// parkour accumulates air time and the first small step down gets read
		// as slow fall
		if($dy > 0.05){
			$this->reset($player);
			return;
		}

		// only airborne players can be flagged. Grounded is measured from the
		// blocks below the feet instead of the core's onGround flag, which is
		// collision-derived and gets stuck true when a fly hack micro-descends
		// or hops near the floor (this is why Fly/Glide never fired while
		// Speed/Motion did)
		if($this->isGrounded($player) or $this->isClimbing($player)){
			$this->reset($player);
			return;
		}

		// hovering / near-stationary movement (standing on a ledge edge, apex
		// of a jump, ...) is not falling. It must not add air time or window
		// samples, otherwise the first seconds of a normal fall - while gravity
		// is still accelerating from zero - would average below the max-glide
		// threshold and false-positive
		if($dy >= 0){
			return;
		}

		$now = microtime(true);
		$dt = isset($this->lastTime[$name]) ? $now - $this->lastTime[$name] : 0.05;

		// idle / lag gap: start fresh
		if($dt > 1.0){
			$this->airTime[$name] = 0;
			$this->samples[$name] = [];
		}

		// near-duplicate packets (bursts within a few ms) are ignored so the
		// window keeps real elapsed time; clamping the dt would inflate the
		// window time and under-measure the fall speed
		if($dt < 0.005){
			$this->lastTime[$name] = $now;
			return;
		}
		$this->lastTime[$name] = $now;

		$this->airTime[$name] = isset($this->airTime[$name]) ? $this->airTime[$name] + $dt : $dt;

		if(!isset($this->samples[$name])){
			$this->samples[$name] = [];
		}
		$this->samples[$name][] = [$dt, $dy];
		$this->samples[$name] = $this->trimWindow($this->samples[$name], 1.0);

		// needs some seconds in the air before we suspect slow fall
		if($this->airTime[$name] < (float) $this->plugin->getConfig()->getNested("glide.min-air-time", 2.0)){
			return;
		}

		$totalDy = 0.0;
		$windowTime = 0.0;
		foreach($this->samples[$name] as $sample){
			$totalDy += $sample[1];
			$windowTime += $sample[0];
		}

		// descending, but slower than gravity would allow
		if($totalDy < 0){
			$avgDownBps = -$totalDy / max($windowTime, 0.05);
			$maxGlide = (float) $this->plugin->getConfig()->getNested("glide.max-glide", 18.0);
			if($avgDownBps > 0.5 and $avgDownBps < $maxGlide){
				$this->buffer[$name] = isset($this->buffer[$name]) ? $this->buffer[$name] + 1 : 1;
				if($this->buffer[$name] >= (int) $this->plugin->getConfig()->getNested("glide.min-flags", 2)){
					$this->plugin->flag($player, $this->getName(), $this->getType(), "down: " . round($avgDownBps, 2) . " b/s", 1);
					if($this->shouldEnforce()){
						$this->enforceMove($player, $from);
					}
				}
			}else{
				unset($this->buffer[$name]);
			}
		}else{
			unset($this->buffer[$name]);
		}
	}

	/**
	 * @param Player $player
	 *
	 * @return bool
	 */
	private function isClimbing(Player $player){
		$level = $player->getLevel();
		$x = floor($player->getX());
		$y = floor($player->getY());
		$z = floor($player->getZ());
		$id = $level->getBlock(new Vector3($x, $y, $z))->getId();
		if($id === Block::LADDER or $id === Block::VINE){
			return true;
		}
		$below = $level->getBlock(new Vector3($x, $y - 1, $z))->getId();
		return $below === Block::LADDER or $below === Block::VINE;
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
		unset($this->lastTime[$name], $this->airTime[$name], $this->samples[$name], $this->buffer[$name]);
	}

	public function removePlayer(Player $player){
		parent::removePlayer($player);
		$this->reset($player);
		unset($this->knockback[$player->getName()]);
	}
}

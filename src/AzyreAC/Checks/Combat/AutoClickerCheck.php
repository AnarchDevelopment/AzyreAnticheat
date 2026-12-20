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
namespace AzyreAC\Checks\Combat;

use AzyreAC\AzyreAC;
use AzyreAC\Checks\Check;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\Player;

class AutoClickerCheck extends Check{

	/** @var float[][] player name => click timestamps */
	private $clicks = [];

	/** @var int[] player name => consecutive high-cps flagged samples */
	private $buffer = [];

	/** @var int[] player name => consecutive consistent-cps flagged samples */
	private $consistencyBuffer = [];

	public function __construct(AzyreAC $plugin){
		parent::__construct($plugin);
		$this->registerOption(new \AzyreAC\Checks\CheckOption("max-cps", "autoclicker.max-cps", "Maximum clicks per second considered legitimate", "float", 15.0));
		$this->registerOption(new \AzyreAC\Checks\CheckOption("window", "autoclicker.window", "Length in seconds of sliding window to measure CPS", "float", 1.0));
		$this->registerOption(new \AzyreAC\Checks\CheckOption("min-flags", "autoclicker.min-flags", "Consecutive flagged samples before an alert fires", "int", 2));
		$this->registerOption(new \AzyreAC\Checks\CheckOption("count-blocks", "autoclicker.count-blocks", "Count block breaking as click interactions", "bool", false));
		$this->registerOption(new \AzyreAC\Checks\CheckOption("consistency-min-samples", "autoclicker.consistency-min-samples", "Minimum inter-click intervals required for consistency", "int", 8));
		$this->registerOption(new \AzyreAC\Checks\CheckOption("consistency-min-cps", "autoclicker.consistency-min-cps", "Minimum CPS required to evaluate consistency pattern", "float", 15.0));
		$this->registerOption(new \AzyreAC\Checks\CheckOption("consistency-max-cv", "autoclicker.consistency-max-cv", "Max coefficient of variation of intervals for macro detection", "float", 0.1));
		$this->registerOption(new \AzyreAC\Checks\CheckOption("consistency-min-flags", "autoclicker.consistency-min-flags", "Consecutive consistent samples before an alert fires", "int", 2));
	}

	public function getName(){
		return "AutoClicker";
	}

	public function getType(){
		return "Combat";
	}

	/**
	 * @param PlayerInteractEvent $event
	 */
	public function onInteract(PlayerInteractEvent $event){
		$action = $event->getAction();
		if($action !== PlayerInteractEvent::LEFT_CLICK_AIR and $action !== PlayerInteractEvent::LEFT_CLICK_BLOCK){
			return;
		}

		// block breaking is a legitimately fast click pattern, off by default
		if($action === PlayerInteractEvent::LEFT_CLICK_BLOCK and !(bool) $this->plugin->getConfig()->getNested("autoclicker.count-blocks", false)){
			return;
		}

		$this->registerClick($event->getPlayer(), microtime(true), $event);
	}

	/**
	 * @param EntityDamageByEntityEvent $event
	 */
	public function onAttack(EntityDamageByEntityEvent $event){
		if($event->getCause() !== EntityDamageEvent::CAUSE_ENTITY_ATTACK){
			return;
		}

		$player = $event->getDamager();
		if(!$player instanceof Player){
			return;
		}

		$this->registerClick($player, microtime(true), $event);
	}

	/**
	 * @param Player $player
	 * @param float  $now
	 * @param object $event cancels the click/attack when a violation fires
	 */
	private function registerClick(Player $player, $now, $event = null){
		if($this->isExempt($player)){
			return;
		}

		$name = $player->getName();

		if(!isset($this->clicks[$name])){
			$this->clicks[$name] = [];
		}
		$this->clicks[$name][] = $now;

		$window = (float) $this->plugin->getConfig()->getNested("autoclicker.window", 1.0);
		$cutoff = $now - $window;
		$this->clicks[$name] = array_values(array_filter($this->clicks[$name], function($t) use ($cutoff){
			return $t >= $cutoff;
		}));

		$samples = count($this->clicks[$name]);
		if($samples < 3){
			return;
		}

		$cps = $samples / $window;
		$maxCps = (float) $this->plugin->getConfig()->getNested("autoclicker.max-cps", 15.0);

		// method 1: clicks per second above what a human can reach
		if($cps > $maxCps){
			$this->buffer[$name] = isset($this->buffer[$name]) ? $this->buffer[$name] + 1 : 1;
			if($this->buffer[$name] >= (int) $this->plugin->getConfig()->getNested("autoclicker.min-flags", 2)){
				$this->plugin->flag($player, $this->getName(), $this->getType(), "cps: " . round($cps, 1), 1);
				// deny the click
				if($this->shouldEnforce() and $event !== null){
					$event->setCancelled();
				}
			}
		}else{
			unset($this->buffer[$name]);
		}

		// method 2: sustained identical click rate (macro clicking at a fixed
		// frequency produces near-identical intervals; human clicks vary a lot)
		$this->checkConsistency($player, $event);
	}

	/**
	 * Flags players whose inter-click intervals are nearly constant over a window,
	 * with a different message than the plain high-cps detection.
	 *
	 * @param Player $player
	 * @param object $event cancels the click/attack when the violation fires
	 */
	private function checkConsistency(Player $player, $event = null){
		$name = $player->getName();
		if(!isset($this->clicks[$name])){
			return;
		}
		$clicks = $this->clicks[$name];
		$count = count($clicks);

		$minSamples = (int) $this->plugin->getConfig()->getNested("autoclicker.consistency-min-samples", 8);
		if($count < $minSamples + 1){
			unset($this->consistencyBuffer[$name]);
			return;
		}

		$intervals = [];
		for($i = 1; $i < $count; $i++){
			$intervals[] = $clicks[$i] - $clicks[$i - 1];
		}

		$mean = array_sum($intervals) / count($intervals);
		if($mean <= 0){
			unset($this->consistencyBuffer[$name]);
			return;
		}

		$cps = 1 / $mean;
		$minCps = (float) $this->plugin->getConfig()->getNested("autoclicker.consistency-min-cps", 15.0);
		if($cps <= $minCps){
			unset($this->consistencyBuffer[$name]);
			return;
		}

		// coefficient of variation: stddev / mean of the intervals
		$variance = 0.0;
		foreach($intervals as $interval){
			$variance += ($interval - $mean) ** 2;
		}
		$stddev = sqrt($variance / count($intervals));
		$cv = $mean > 0 ? $stddev / $mean : 0.0;

		$maxCv = (float) $this->plugin->getConfig()->getNested("autoclicker.consistency-max-cv", 0.1);
		if($cv <= $maxCv){
			$this->consistencyBuffer[$name] = isset($this->consistencyBuffer[$name]) ? $this->consistencyBuffer[$name] + 1 : 1;
			if($this->consistencyBuffer[$name] >= (int) $this->plugin->getConfig()->getNested("autoclicker.consistency-min-flags", 2)){
				$this->plugin->flag($player, $this->getName(), $this->getType(), "pattern: " . round($cps, 1) . " cps (cv: " . round($cv, 3) . ")", 1);
				if($this->shouldEnforce() and $event !== null){
					$event->setCancelled();
				}
			}
		}else{
			unset($this->consistencyBuffer[$name]);
		}
	}

	public function removePlayer(Player $player){
		$name = $player->getName();
		unset($this->clicks[$name], $this->buffer[$name], $this->consistencyBuffer[$name]);
	}
}

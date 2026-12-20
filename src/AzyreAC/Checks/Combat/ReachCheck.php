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
use pocketmine\Player;

class ReachCheck extends Check{

	public function __construct(AzyreAC $plugin){
		parent::__construct($plugin);
		$this->registerOption(new \AzyreAC\Checks\CheckOption("max-distance", "reach.max-distance", "Maximum legitimate attack distance to victim hitbox", "float", 6.0));
		$this->registerOption(new \AzyreAC\Checks\CheckOption("sprint-max-distance", "reach.sprint-max-distance", "Extra distance allowed while the attacker is sprinting", "float", 7.0));
	}

	public function getName(){
		return "Reach";
	}

	public function getType(){
		return "Combat";
	}

	/**
	 * @param EntityDamageByEntityEvent $event
	 */
	public function onAttack(EntityDamageByEntityEvent $event){
		// only melee attacks, projectiles/explosions are not reach-checked
		if($event->getCause() !== EntityDamageEvent::CAUSE_ENTITY_ATTACK){
			return;
		}

		$player = $event->getDamager();
		if(!$player instanceof Player){
			return;
		}

		// real creative, spectators and flight-allowed players are exempt
		if($this->isExempt($player)){
			return;
		}

		$victim = $event->getEntity();
		$aabb = $victim->getBoundingBox();
		$x = $player->getX();
		$y = $player->getY();
		$z = $player->getZ();

		// distance from the player position to the closest point of the victim hitbox
		$dx = $x - max($aabb->minX, min($x, $aabb->maxX));
		$dy = $y - max($aabb->minY, min($y, $aabb->maxY));
		$dz = $z - max($aabb->minZ, min($z, $aabb->maxZ));
		$distance = sqrt($dx * $dx + $dy * $dy + $dz * $dz);

		// sprinting widens the reachable box, so it gets a higher limit
		$max = (float) $this->plugin->getConfig()->getNested("reach.max-distance", 6.0);
		if($player->isSprinting()){
			$max = (float) $this->plugin->getConfig()->getNested("reach.sprint-max-distance", 7.0);
		}
		if($distance > $max){
			$this->plugin->flag($player, $this->getName(), $this->getType(), "reach: " . round($distance, 3), 1);
			// deny the out-of-range hit
			if($this->shouldEnforce()){
				$event->setCancelled();
			}
		}
	}
}

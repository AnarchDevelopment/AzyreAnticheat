<?php

namespace AzyreAC;

use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\level\Level;
use pocketmine\Player;

class AzyreACListener implements Listener{

	/** @var AzyreAC */
	private $plugin;

	public function __construct(AzyreAC $plugin){
		$this->plugin = $plugin;
	}

	/**
	 * @param Level $level
	 *
	 * @return bool
	 */
	private function isWorldExcluded(Level $level = null){
		if($level === null){
			return false;
		}
		return $this->plugin->getExclusions()->isExcluded($level->getName());
	}

	/**
	 * @param PlayerMoveEvent $event
	 */
	public function onPlayerMove(PlayerMoveEvent $event){
		$player = $event->getPlayer();
		if($event->isCancelled()){
			return;
		}
		// skip players that are being disconnected (pending move events fire after kick)
		if(!$player->isOnline()){
			return;
		}
		if($this->isWorldExcluded($player->getLevel())){
			return;
		}
		foreach($this->plugin->getChecks() as $check){
			if(!$this->plugin->isCheckActive($check->getName(), $player, $player->getLevel())){
				continue;
			}
			$check->onMove($event, $player, $event->getFrom(), $event->getTo());
		}
	}

	/**
	 * @param PlayerJoinEvent $event
	 */
	public function onPlayerJoin(PlayerJoinEvent $event){
		$this->plugin->notifyJoin($event->getPlayer());
	}

	/**
	 * @param PlayerQuitEvent $event
	 */
	public function onPlayerQuit(PlayerQuitEvent $event){
		$this->plugin->removePlayer($event->getPlayer());
	}

	/**
	 * @param PlayerInteractEvent $event
	 */
	public function onPlayerInteract(PlayerInteractEvent $event){
		if($event->isCancelled()){
			return;
		}
		$player = $event->getPlayer();
		if($this->isWorldExcluded($player->getLevel())){
			return;
		}
		foreach($this->plugin->getChecks() as $check){
			if(!$this->plugin->isCheckActive($check->getName(), $player, $player->getLevel())){
				continue;
			}
			$check->onInteract($event);
		}
	}

	/**
	 * @param EntityDamageEvent $event
	 */
	public function onEntityDamage(EntityDamageEvent $event){
		// combat checks (e.g. reach) run even on server-cancelled attacks: a melee
		// swing beyond the server interaction range (canInteract 8 blocks) arrives
		// as an already-cancelled event, which is exactly the classic reach exploit
		if($event instanceof EntityDamageByEntityEvent){
			$damager = $event->getDamager();
			if($damager instanceof Player and !$this->isWorldExcluded($damager->getLevel())){
				foreach($this->plugin->getChecks() as $check){
					if(!$this->plugin->isCheckActive($check->getName(), $damager, $damager->getLevel())){
						continue;
					}
					$check->onAttack($event);
				}
			}
		}

		if($event->isCancelled()){
			return;
		}

		$player = $event->getEntity();
		if(!$player instanceof Player){
			return;
		}
		if($this->isWorldExcluded($player->getLevel())){
			return;
		}

		// knockback-causing damage relaxes the movement checks briefly
		$knockbackCauses = [
			EntityDamageEvent::CAUSE_ENTITY_ATTACK,
			EntityDamageEvent::CAUSE_PROJECTILE,
			EntityDamageEvent::CAUSE_ENTITY_EXPLOSION,
			EntityDamageEvent::CAUSE_BLOCK_EXPLOSION,
			EntityDamageEvent::CAUSE_LIGHTNING,
		];

		if(in_array($event->getCause(), $knockbackCauses)){
			$duration = ($event->getCause() === EntityDamageEvent::CAUSE_ENTITY_EXPLOSION or $event->getCause() === EntityDamageEvent::CAUSE_BLOCK_EXPLOSION) ? 1.5 : 0.75;
			$checks = $this->plugin->getChecks();
			if(isset($checks["Speed"])){
				$checks["Speed"]->markKnockback($player, $duration);
			}
			if(isset($checks["Motion"])){
				$checks["Motion"]->markKnockback($player, $duration);
			}
			if(isset($checks["Glide"])){
				$checks["Glide"]->markKnockback($player, $duration);
			}
		}
	}
}

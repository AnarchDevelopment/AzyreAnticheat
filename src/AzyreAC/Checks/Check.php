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
namespace AzyreAC\Checks;

use AzyreAC\AzyreAC;
use pocketmine\block\Liquid;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\level\Level;
use pocketmine\level\Location;
use pocketmine\math\Vector3;
use pocketmine\Player;

abstract class Check{

	/** @var AzyreAC */
	protected $plugin;

	/** @var float[] player name => last enforcement timestamp (ms) */
	private $lastEnforce = [];

	/** @var CheckOption[] lowercased option name => CheckOption */
	protected $options = [];

	public function __construct(AzyreAC $plugin){
		$this->plugin = $plugin;
	}

	/**
	 * Registers a configurable option for this check.
	 *
	 * @param CheckOption $option
	 */
	protected function registerOption(CheckOption $option){
		$this->options[strtolower($option->getName())] = $option;
	}

	/**
	 * Returns all registered configurable options for this check.
	 *
	 * @return CheckOption[]
	 */
	public function getOptions(){
		return $this->options;
	}

	/**
	 * Looks up a registered option by name (case-insensitive).
	 *
	 * @param string $name
	 *
	 * @return CheckOption|null
	 */
	public function getOption($name){
		$key = strtolower(trim((string) $name));
		return isset($this->options[$key]) ? $this->options[$key] : null;
	}

	/**
	 * Gets the current active value of an option from config.
	 *
	 * @param string $name
	 *
	 * @return mixed
	 */
	public function getOptionValue($name){
		$option = $this->getOption($name);
		if($option === null){
			return null;
		}
		return $this->plugin->getConfig()->getNested($option->getConfigPath(), $option->getDefaultValue());
	}

	/**
	 * Sets and persists an option value in config.
	 *
	 * @param string $name
	 * @param mixed  $value
	 *
	 * @return bool
	 */
	public function setOptionValue($name, $value){
		$option = $this->getOption($name);
		if($option === null){
			return false;
		}
		$this->plugin->getConfig()->setNested($option->getConfigPath(), $value);
		return $this->plugin->getConfig()->save();
	}

	/**
	 * Check name shown in the alerts (e.g. "Speed")
	 *
	 * @return string
	 */
	abstract public function getName();

	/**
	 * Check type shown in the alerts (e.g. "Horizontal")
	 *
	 * @return string
	 */
	abstract public function getType();

	/**
	 * Players in real creative mode (gamemode == CREATIVE), spectators,
	 * players with flight enabled (allow-flight plugins), players riding
	 * an entity, and players holding the configured exemption permission
	 * or exempted via /ac exempt are never checked
	 *
	 * @param Player $player
	 *
	 * @return bool
	 */
	public function isExempt(Player $player){
		return $player->getGamemode() === Player::CREATIVE
			or $player->isSpectator()
			or $player->getAllowFlight()
			or $player->vehicle !== null
			or $this->hasBypass($player)
			or $this->plugin->isPlayerExempted($player);
	}

	/**
	 * Players holding the configured exemption permission (alerts.exempt-permission)
	 * are never checked. Set it to your fly plugin's permission node (e.g.
	 * essentials.fly) so users of /fly are never flagged.
	 *
	 * @param Player $player
	 *
	 * @return bool
	 */
	private function hasBypass(Player $player){
		$permission = (string) $this->plugin->getConfig()->getNested("alerts.exempt-permission", "");
		return $permission !== "" and $player->hasPermission($permission);
	}

	/**
	 * Whether the check is allowed to actively respond (cancel/deny) to the
	 * violation. Controlled by the /flags command, on by default.
	 *
	 * @return bool
	 */
	protected function shouldEnforce(){
		return $this->plugin->isFlagsEnabled();
	}

	/**
	 * Reverts a flagged move by teleporting the player back to its origin.
	 *
	 * On this Genisys core PlayerMoveEvent fires AFTER the entity already
	 * moved, so cancelling the event does not stop the cheater: the entity
	 * keeps advancing server-side without being broadcast to the other
	 * clients, which desyncs it from everyone and thrashes the chunk orders
	 * (observed as server lag/crash while flags are enabled). A throttled
	 * teleport back to $from reverts the player cleanly instead.
	 *
	 * @param Player   $player
	 * @param Location $from
	 */
	protected function enforceMove(Player $player, Location $from){
		$name = $player->getName();
		$now = microtime(true) * 1000;
		$cooldown = (int) $this->plugin->getConfig()->getNested("alerts.enforce-cooldown", 500);
		if(isset($this->lastEnforce[$name]) and ($now - $this->lastEnforce[$name]) < $cooldown){
			return;
		}
		$this->lastEnforce[$name] = $now;
		if(!$player->isOnline()){
			return;
		}
		$player->teleport($from);
	}

	/**
	 * Whether the player's body (from feet to head) is inside a liquid
	 * (water/lava). Checks the whole body instead of only the eye height, so a
	 * player swimming on the surface with the head above water is still detected.
	 *
	 * @param Player $player
	 *
	 * @return bool
	 */
	protected function isInLiquid(Player $player){
		$level = $player->getLevel();
		$x = (int) floor($player->getX());
		$y = (int) floor($player->getY());
		$z = (int) floor($player->getZ());
		for($i = 0; $i <= 2; $i++){
			$block = $level->getBlock(new Vector3($x, $y + $i, $z));
			if($block instanceof Liquid){
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the player's feet are on (or very close to) solid ground.
	 *
	 * Measured from the actual gap to the nearest solid block below the feet
	 * (see isNearSolid), which is immune to this core's collision-derived
	 * onGround flag: that flag stays true while a fly hack hops or
	 * micro-descends near the floor, which kept resetting the airborne clock
	 * so Fly/Glide never fired while Speed/Motion (which do not gate on
	 * onGround) kept working.
	 *
	 * The core's onGround flag is only trusted when there IS solid ground
	 * within a wider range (e.g. walking on the very edge of a block): at real
	 * altitude it is false for fly hacks, so it never protects a cheater.
	 *
	 * @param Player $player
	 *
	 * @return bool
	 */
	protected function isGrounded(Player $player){
		return $this->isNearSolid($player, (float) $this->plugin->getConfig()->getNested("fly.ground-distance", 0.6))
			or ($player->isOnGround() and $this->isNearSolid($player, 1.2));
	}

	/**
	 * Whether a solid block top is within $distance blocks below the feet.
	 *
	 * @param Player $player
	 * @param float  $distance
	 *
	 * @return bool
	 */
	private function isNearSolid(Player $player, $distance){
		$level = $player->getLevel();
		if($level === null){
			return false;
		}
		$x = (int) floor($player->getX());
		$y = (int) floor($player->getY());
		$z = (int) floor($player->getZ());
		for($i = 0; $i <= 2; $i++){
			$block = $level->getBlock(new Vector3($x, $y - $i, $z));
			if(!$block->isSolid()){
				continue;
			}
			// top surface of this block vs the feet height
			if($player->getY() - ($y - $i + 1) <= $distance){
				return true;
			}
		}
		return false;
	}

	/**
	 * @param PlayerMoveEvent $event
	 * @param Player          $player
	 * @param Location        $from
	 * @param Location        $to
	 */
	public function onMove(PlayerMoveEvent $event, Player $player, Location $from, Location $to){
	}

	/**
	 * @param EntityDamageByEntityEvent $event
	 */
	public function onAttack(EntityDamageByEntityEvent $event){
	}

	/**
	 * @param PlayerInteractEvent $event
	 */
	public function onInteract(PlayerInteractEvent $event){
	}

	/**
	 * Cleans any stored data for a player when they quit
	 *
	 * @param Player $player
	 */
	public function removePlayer(Player $player){
		unset($this->lastEnforce[$player->getName()]);
	}
}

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

use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\level\Level;
use pocketmine\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\utils\TextFormat;
use AzyreAC\Checks\Check;
use AzyreAC\Checks\Combat\AutoClickerCheck;
use AzyreAC\Checks\Combat\ReachCheck;
use AzyreAC\Checks\Movement\GlideCheck;
use AzyreAC\Checks\Movement\MotionCheck;
use AzyreAC\Checks\Movement\SpeedCheck;
use AzyreAC\Utils\ConfigUtils;

class AzyreAC extends PluginBase{

	/** @var AlertsManager */
	private $alerts;

	/** @var ViolationManager */
	private $violations;

	/** @var ExclusionsManager */
	private $exclusions;

	/** @var ChecksManager */
	private $checksManager;

	/** @var CheckLogManager */
	private $checkLogs;

	/** @var Check[] */
	private $checks = [];

	/** @var float[] player:check => last flag timestamp (ms) */
	private $lastFlag = [];

	/** @var int[][] player:check => applied punishment thresholds */
	private $punished = [];

	/** @var bool */
	private $punishmentsEnabled = true;

	/** @var bool */
	private $flagsEnabled = true;

	public function onEnable(){
		$this->saveDefaultConfig();

		$this->setFlagsEnabled((bool) $this->getConfig()->get("ac-flags", true));
		$this->setPunishmentsEnabled((bool) $this->getConfig()->get("ac-punishments", true));

		$this->alerts = new AlertsManager($this);
		$this->violations = new ViolationManager($this);
		$this->exclusions = new ExclusionsManager($this);
		$this->checksManager = new ChecksManager($this);
		$this->checkLogs = new CheckLogManager($this);

		$this->registerCheck(new SpeedCheck($this));
		$this->registerCheck(new MotionCheck($this));
		$this->registerCheck(new GlideCheck($this));
		$this->registerCheck(new ReachCheck($this));
		$this->registerCheck(new AutoClickerCheck($this));

		$this->checksManager->syncChecks($this->checks);

		$this->getServer()->getPluginManager()->registerEvents(new AzyreACListener($this), $this);

		$this->getLogger()->info(TextFormat::GREEN . "AzyreAC enabled");
	}

	public function onDisable(){
		if($this->checkLogs !== null){
			$this->checkLogs->close();
		}
		$this->getLogger()->info(TextFormat::RED . "AzyreAC disabled");
	}

	/**
	 * @return AlertsManager
	 */
	public function getAlerts(){
		return $this->alerts;
	}

	/**
	 * @return ViolationManager
	 */
	public function getViolationManager(){
		return $this->violations;
	}

	/**
	 * @return ExclusionsManager
	 */
	public function getExclusions(){
		return $this->exclusions;
	}

	/**
	 * @return ChecksManager
	 */
	public function getChecksManager(){
		return $this->checksManager;
	}

	/**
	 * @return CheckLogManager
	 */
	public function getCheckLogs(){
		return $this->checkLogs;
	}

	/**
	 * @return Check[]
	 */
	public function getChecks(){
		return $this->checks;
	}

	/**
	 * @return bool
	 */
	public function isPunishmentsEnabled(){
		return $this->punishmentsEnabled;
	}

	/**
	 * @param bool $value
	 */
	public function setPunishmentsEnabled($value){
		$this->punishmentsEnabled = (bool) $value;
	}

	/**
	 * Whether checks are allowed to actively respond (cancel the event,
	 * deny the action). Disabled means alerts only, no enforcement.
	 *
	 * @return bool
	 */
	public function isFlagsEnabled(){
		return $this->flagsEnabled;
	}

	/**
	 * @param bool $value
	 */
	public function setFlagsEnabled($value){
		$this->flagsEnabled = (bool) $value;
	}

	/**
	 * @param Check $check
	 */
	private function registerCheck(Check $check){
		$this->checks[$check->getName()] = $check;
	}

	/**
	 * Looks up a registered check by name, case-insensitively.
	 *
	 * @param string $name
	 *
	 * @return Check|null
	 */
	public function getCheck($name){
		$needle = strtolower(trim((string) $name));
		foreach($this->checks as $checkName => $check){
			if(strtolower($checkName) === $needle){
				return $check;
			}
		}
		return null;
	}

	/**
	 * Disables a check globally and persists the change to checks.yml.
	 *
	 * @param string $name
	 *
	 * @return bool whether a matching check was found
	 */
	public function disableCheck($name){
		$check = $this->getCheck($name);
		if($check === null){
			return false;
		}
		return $this->checksManager->setCheckEnabled($check->getName(), false);
	}

	/**
	 * Re-enables a disabled check globally and persists the change to checks.yml.
	 *
	 * @param string $name
	 *
	 * @return bool whether a matching check was found
	 */
	public function enableCheck($name){
		$check = $this->getCheck($name);
		if($check === null){
			return false;
		}
		return $this->checksManager->setCheckEnabled($check->getName(), true);
	}

	/**
	 * Checks whether a check is globally disabled in checks.yml.
	 *
	 * @param string $name
	 *
	 * @return bool
	 */
	public function isCheckDisabled($name){
		$check = $this->getCheck($name);
		$canonical = $check !== null ? $check->getName() : $name;
		return !$this->checksManager->isCheckEnabled($canonical);
	}

	/**
	 * Centralized precedence evaluation:
	 * 1. Player exemption (uuid / name / perm / gamemode / allow-flight) -> skip
	 * 2. World exemption in Azyre.json -> skip
	 * 3. Global check state in checks.yml -> skip
	 * 4. Specific world disable in checks.yml -> skip
	 * 5. Otherwise active -> run check
	 *
	 * @param string      $checkName
	 * @param Player|null $player
	 * @param Level|null  $world
	 *
	 * @return bool
	 */
	public function isCheckActive($checkName, Player $player = null, Level $world = null){
		$check = $this->getCheck($checkName);
		if($check === null){
			return false;
		}

		if($player !== null and $check->isExempt($player)){
			return false;
		}

		if($world === null and $player !== null){
			$world = $player->getLevel();
		}

		if($world !== null and $this->exclusions->isExcluded($world->getName())){
			return false;
		}

		if(!$this->checksManager->isCheckEnabled($check->getName())){
			return false;
		}

		if($world !== null and $this->checksManager->isCheckDisabledInWorld($check->getName(), $world->getName())){
			return false;
		}

		return true;
	}

	// ── player exemption via Azyre.json ────────────────────────────────

	/**
	 * @param Player|string $player
	 *
	 * @return bool
	 */
	public function isPlayerExempted($player){
		return $this->exclusions->isPlayerExempt($player);
	}

	/**
	 * @param Player|string $player
	 *
	 * @return bool false if already exempted
	 */
	public function exemptPlayer($player){
		return $this->exclusions->exemptPlayer($player);
	}

	/**
	 * @param Player|string $player
	 *
	 * @return bool false if was not exempted
	 */
	public function unexemptPlayer($player){
		return $this->exclusions->unexemptPlayer($player);
	}

	/**
	 * @return array
	 */
	public function getExemptPlayers(){
		return $this->exclusions->getExemptPlayers();
	}

	public function onCommand(CommandSender $sender, Command $command, $label, array $args){
		$cmdName = strtolower($command->getName());

		if($cmdName === "showalerts"){
			if(!$sender instanceof Player){
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Run this command in game."));
				return true;
			}

			$value = isset($args[0]) ? strtolower($args[0]) : null;
			if($value === "on"){
				$this->alerts->setEnabled($sender, true);
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Alerts " . TextFormat::GREEN . "enabled" . TextFormat::WHITE . "."));
				return true;
			}elseif($value === "off"){
				$this->alerts->setEnabled($sender, false);
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Alerts " . TextFormat::RED . "disabled" . TextFormat::WHITE . "."));
				return true;
			}

			$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Usage: /showalerts <on|off>"));
			return true;
		}

		if($cmdName === "punishments"){
			$value = isset($args[0]) ? strtolower($args[0]) : null;
			if($value === "enable" or $value === "on"){
				$this->setPunishmentsEnabled(true);
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Punishments " . TextFormat::GREEN . "enabled" . TextFormat::WHITE . "."));
				return true;
			}elseif($value === "disable" or $value === "off"){
				$this->setPunishmentsEnabled(false);
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Punishments " . TextFormat::RED . "disabled" . TextFormat::WHITE . "."));
				return true;
			}

			$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Usage: /punishments <enable|disable>"));
			return true;
		}

		if($cmdName === "flags"){
			$value = isset($args[0]) ? strtolower($args[0]) : null;
			if($value === "on" or $value === "enable"){
				$this->setFlagsEnabled(true);
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Flags " . TextFormat::GREEN . "enabled" . TextFormat::WHITE . "."));
				return true;
			}elseif($value === "off" or $value === "disable"){
				$this->setFlagsEnabled(false);
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Flags " . TextFormat::RED . "disabled" . TextFormat::WHITE . "."));
				return true;
			}

			$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Usage: /flags <on|off>"));
			return true;
		}

		if($cmdName === "add-exclusion"){
			if(!isset($args[0])){
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Usage: /add-exclusion <world name>"));
				return true;
			}

			$world = implode(" ", $args);
			$level = $this->getServer()->getLevelByName($world);
			$worldName = $level !== null ? $level->getName() : $world;
			if($level === null and !file_exists($this->getServer()->getDataPath() . "worlds/" . $world)){
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "World " . TextFormat::WHITE . $world . TextFormat::RED . " was not found."));
				return true;
			}

			if($this->exclusions->add($worldName)){
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "World " . TextFormat::GREEN . $worldName . TextFormat::WHITE . " is now excluded from the anticheat."));
			}else{
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "World " . TextFormat::GREEN . $worldName . TextFormat::WHITE . " is already excluded."));
			}
			return true;
		}

		if($cmdName === "remove-exclusion"){
			if(!isset($args[0])){
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Usage: /remove-exclusion <world name>"));
				return true;
			}

			$world = implode(" ", $args);
			$level = $this->getServer()->getLevelByName($world);
			$worldName = $level !== null ? $level->getName() : $world;

			if($this->exclusions->remove($worldName)){
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "World " . TextFormat::GREEN . $worldName . TextFormat::WHITE . " is no longer excluded from the anticheat."));
			}else{
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "World " . TextFormat::GREEN . $worldName . TextFormat::WHITE . " is not excluded."));
			}
			return true;
		}

		if($cmdName === "chistory"){
			if(!isset($args[0])){
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Usage: /chistory <player> [page]"));
				return true;
			}

			$target = $args[0];
			$page = isset($args[1]) ? max(1, (int) $args[1]) : 1;

			if(!$this->checkLogs->isAvailable()){
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Check log database is not available."));
				return true;
			}

			$total = $this->checkLogs->getCount($target);
			if($total === 0){
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "No check logs found for " . TextFormat::GREEN . $target . TextFormat::WHITE . "."));
				return true;
			}

			$perPage = 10;
			$totalPages = max(1, (int) ceil($total / $perPage));
			if($page > $totalPages){
				$page = $totalPages;
			}

			$rows = $this->checkLogs->getHistory($target, $page, $perPage);
			$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Check history of " . TextFormat::GREEN . $target .
				TextFormat::WHITE . " (" . TextFormat::AQUA . $total . TextFormat::WHITE . " total, page " . TextFormat::AQUA . $page . "/" . $totalPages . TextFormat::WHITE . "):"));

			$start = (($page - 1) * $perPage) + 1;
			foreach($rows as $i => $row){
				$number = $start + $i;
				$time = date("H:i:s d/m/Y", (int) $row["time"]);
				$info = $row["info"] !== "" ? " (" . $row["info"] . ")" : "";
				$sender->sendMessage(TextFormat::GRAY . "#" . $number .
					TextFormat::DARK_GRAY . " | " . TextFormat::WHITE . $time .
					TextFormat::DARK_GRAY . " | " . TextFormat::BLUE . $row["check_name"] .
					TextFormat::DARK_GRAY . " | " . TextFormat::WHITE . $row["type"] .
					TextFormat::GRAY . $info .
					TextFormat::DARK_GRAY . " | " . TextFormat::RED . "VL: " . $row["vl"]);
			}

			if($page < $totalPages){
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::GRAY . "Use /chistory " . $target . " " . ($page + 1) . " to see the next page."));
			}
			return true;
		}

		if($cmdName === "disable-check"){
			if(!isset($args[0])){
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Usage: /disable-check <check name>"));
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::GRAY . "Available checks: " . TextFormat::WHITE . $this->getCheckNames()));
				return true;
			}

			$name = implode(" ", $args);
			$check = $this->getCheck($name);
			if($check === null){
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Check " . TextFormat::WHITE . $name . TextFormat::RED . " was not found. Available checks: " . TextFormat::WHITE . $this->getCheckNames()));
				return true;
			}

			if($this->isCheckDisabled($check->getName())){
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Check " . TextFormat::RED . $check->getName() . TextFormat::WHITE . " is already disabled."));
			}else{
				$this->disableCheck($check->getName());
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Check " . TextFormat::RED . $check->getName() . TextFormat::WHITE . " is now disabled."));
			}
			return true;
		}

		if($cmdName === "enable-check"){
			if(!isset($args[0])){
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Usage: /enable-check <check name>"));
				return true;
			}

			$name = implode(" ", $args);
			$check = $this->getCheck($name);
			if($check === null){
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Check " . TextFormat::WHITE . $name . TextFormat::RED . " was not found. Available checks: " . TextFormat::WHITE . $this->getCheckNames()));
				return true;
			}

			if(!$this->isCheckDisabled($check->getName())){
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Check " . TextFormat::GREEN . $check->getName() . TextFormat::WHITE . " is already enabled."));
			}else{
				$this->enableCheck($check->getName());
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Check " . TextFormat::GREEN . $check->getName() . TextFormat::WHITE . " is now enabled."));
			}
			return true;
		}

		if($cmdName === "checklist"){
			$lines = [ConfigUtils::prefix(TextFormat::WHITE . "Checks:")];
			foreach($this->checks as $check){
				$state = $this->isCheckDisabled($check->getName()) ? TextFormat::RED . "disabled" : TextFormat::GREEN . "enabled";
				$disabledWorlds = $this->checksManager->getDisabledWorlds($check->getName());
				$worldInfo = !empty($disabledWorlds) ? TextFormat::DARK_GRAY . " [disabled in: " . TextFormat::GRAY . implode(", ", $disabledWorlds) . TextFormat::DARK_GRAY . "]" : "";
				$lines[] = TextFormat::GRAY . " - " . TextFormat::WHITE . $check->getName() . TextFormat::DARK_GRAY . " (" . $check->getType() . ") " . $state . $worldInfo;
			}
			$sender->sendMessage(implode("\n", $lines));
			return true;
		}

		if($cmdName === "ac" or $cmdName === "azyre"){
			if(!$sender->hasPermission("azyreac.command.ac")){
				$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "You do not have permission to use this command."));
				return true;
			}

			if(!isset($args[0])){
				$this->sendAcHelp($sender, 1);
				return true;
			}

			$sub = strtolower($args[0]);

			// ── /ac help [page] ────────────────────────────────────────────
			if($sub === "help"){
				$page = 1;
				if(isset($args[1])){
					if(!ctype_digit($args[1]) or (int) $args[1] < 1){
						$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Invalid page number. Must be a positive integer."));
						return true;
					}
					$page = (int) $args[1];
				}
				$this->sendAcHelp($sender, $page);
				return true;
			}

			// ── /ac listworlds [page] ──────────────────────────────────────
			if($sub === "listworlds"){
				$page = 1;
				if(isset($args[1])){
					if(!ctype_digit($args[1]) or (int) $args[1] < 1){
						$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Invalid page number. Must be a positive integer."));
						return true;
					}
					$page = (int) $args[1];
				}

				$worlds = $this->exclusions->getExcludedWorlds();
				$total = count($worlds);
				if($total === 0){
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "There are no exempt worlds."));
					return true;
				}

				$perPage = 5;
				$totalPages = max(1, (int) ceil($total / $perPage));
				if($page > $totalPages){
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Page " . $page . " is out of range (1 - " . $totalPages . ")."));
					return true;
				}

				$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Exempt worlds (" . TextFormat::AQUA . $total . TextFormat::WHITE . " total, page " . TextFormat::AQUA . $page . "/" . $totalPages . TextFormat::WHITE . "):"));
				$slice = array_slice($worlds, ($page - 1) * $perPage, $perPage);
				foreach($slice as $worldName){
					$sender->sendMessage(TextFormat::GRAY . " - " . TextFormat::WHITE . $worldName);
				}

				if($page < $totalPages){
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::GRAY . "Use /ac listworlds " . ($page + 1) . " to see the next page."));
				}
				return true;
			}

			// ── /ac wcheck <disable|enable> <check name> <world> ───────────
			if($sub === "wcheck"){
				if(!isset($args[1]) or !isset($args[2]) or !isset($args[3])){
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Usage: /ac wcheck <disable|enable> <check name> <world>"));
					return true;
				}

				$action = strtolower($args[1]);
				if($action !== "disable" and $action !== "enable"){
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Invalid action. Use 'disable' or 'enable'."));
					return true;
				}

				$check = $this->getCheck($args[2]);
				if($check === null){
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Check " . TextFormat::WHITE . $args[2] . TextFormat::RED . " was not found. Available checks: " . TextFormat::WHITE . $this->getCheckNames()));
					return true;
				}

				$worldTarget = $args[3];
				$level = $this->getServer()->getLevelByName($worldTarget);
				$canonicalWorld = null;
				if($level !== null){
					$canonicalWorld = $level->getName();
				}elseif(file_exists($this->getServer()->getDataPath() . "worlds/" . $worldTarget)){
					$canonicalWorld = $worldTarget;
				}else{
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "World " . TextFormat::WHITE . $worldTarget . TextFormat::RED . " was not found."));
					return true;
				}

				if($action === "disable"){
					if($this->checksManager->disableCheckInWorld($check->getName(), $canonicalWorld)){
						$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Check " . TextFormat::BLUE . $check->getName() . TextFormat::WHITE . " is now " . TextFormat::RED . "disabled" . TextFormat::WHITE . " in world " . TextFormat::GREEN . $canonicalWorld . TextFormat::WHITE . "."));
					}else{
						$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Check " . TextFormat::BLUE . $check->getName() . TextFormat::WHITE . " is already " . TextFormat::RED . "disabled" . TextFormat::WHITE . " in world " . TextFormat::GREEN . $canonicalWorld . TextFormat::WHITE . "."));
					}
				}else{
					if($this->checksManager->enableCheckInWorld($check->getName(), $canonicalWorld)){
						$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Check " . TextFormat::BLUE . $check->getName() . TextFormat::WHITE . " is now " . TextFormat::GREEN . "enabled" . TextFormat::WHITE . " in world " . TextFormat::GREEN . $canonicalWorld . TextFormat::WHITE . "."));
					}else{
						$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Check " . TextFormat::BLUE . $check->getName() . TextFormat::WHITE . " is already " . TextFormat::GREEN . "enabled" . TextFormat::WHITE . " in world " . TextFormat::GREEN . $canonicalWorld . TextFormat::WHITE . "."));
					}
				}
				return true;
			}

			// ── /ac ccheck <check name> <config> <value> ───────────────────
			if($sub === "ccheck"){
				if(!isset($args[1]) or !isset($args[2]) or !isset($args[3])){
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Usage: /ac ccheck <check name> <config> <value>"));
					return true;
				}

				$check = $this->getCheck($args[1]);
				if($check === null){
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Check " . TextFormat::WHITE . $args[1] . TextFormat::RED . " was not found. Available checks: " . TextFormat::WHITE . $this->getCheckNames()));
					return true;
				}

				$option = $check->getOption($args[2]);
				if($option === null){
					$avail = [];
					foreach($check->getOptions() as $opt){
						$avail[] = $opt->getName();
					}
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Option " . TextFormat::WHITE . $args[2] . TextFormat::RED . " not found for " . TextFormat::BLUE . $check->getName() . TextFormat::RED . ". Available: " . TextFormat::WHITE . implode(", ", $avail)));
					return true;
				}

				list($valid, $parsed, $errMsg) = $option->parseValue($args[3]);
				if(!$valid){
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Invalid value for " . TextFormat::WHITE . $option->getName() . TextFormat::RED . ": " . $errMsg));
					return true;
				}

				$oldVal = $check->getOptionValue($option->getName());
				$formatVal = function($v){ return is_bool($v) ? ($v ? "true" : "false") : (string) $v; };

				if($check->setOptionValue($option->getName(), $parsed)){
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Check " . TextFormat::BLUE . $check->getName() . TextFormat::WHITE . " option " . TextFormat::YELLOW . $option->getName() . TextFormat::WHITE . " updated from " . TextFormat::GRAY . $formatVal($oldVal) . TextFormat::WHITE . " to " . TextFormat::GREEN . $formatVal($parsed) . TextFormat::WHITE . "."));
				}else{
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Failed to save configuration change to config.yml."));
				}
				return true;
			}

			// ── /ac cconfig <check name> [page] ────────────────────────────
			if($sub === "cconfig"){
				if(!isset($args[1])){
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Usage: /ac cconfig <check name> [page]"));
					return true;
				}

				$check = $this->getCheck($args[1]);
				if($check === null){
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Check " . TextFormat::WHITE . $args[1] . TextFormat::RED . " was not found. Available checks: " . TextFormat::WHITE . $this->getCheckNames()));
					return true;
				}

				$options = array_values($check->getOptions());
				$total = count($options);
				if($total === 0){
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Check " . TextFormat::BLUE . $check->getName() . TextFormat::WHITE . " has no configurable options registered."));
					return true;
				}

				$page = 1;
				if(isset($args[2])){
					if(!ctype_digit($args[2]) or (int) $args[2] < 1){
						$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Invalid page number. Must be a positive integer."));
						return true;
					}
					$page = (int) $args[2];
				}

				$perPage = 5;
				$totalPages = max(1, (int) ceil($total / $perPage));
				if($page > $totalPages){
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Page " . $page . " is out of range (1 - " . $totalPages . ")."));
					return true;
				}

				$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Configurations for " . TextFormat::BLUE . $check->getName() . TextFormat::WHITE . " (Page " . TextFormat::AQUA . $page . "/" . $totalPages . TextFormat::WHITE . "):"));
				$slice = array_slice($options, ($page - 1) * $perPage, $perPage);
				$formatVal = function($v){ return is_bool($v) ? ($v ? "true" : "false") : (string) $v; };
				foreach($slice as $opt){
					$val = $formatVal($check->getOptionValue($opt->getName()));
					$sender->sendMessage(TextFormat::YELLOW . $opt->getName() . TextFormat::DARK_GRAY . " | " . TextFormat::GRAY . $opt->getDescription() . TextFormat::DARK_GRAY . " | " . TextFormat::WHITE . $val);
				}

				if($page < $totalPages){
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::GRAY . "Use /ac cconfig " . $check->getName() . " " . ($page + 1) . " to see the next page."));
				}
				return true;
			}

			// ── /ac exempt <player> ────────────────────────────────────────
			if($sub === "exempt"){
				if(!isset($args[1])){
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Usage: /ac exempt <player>"));
					return true;
				}
				$target = $args[1];
				if($this->exemptPlayer($target)){
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Player " . TextFormat::GREEN . $target . TextFormat::WHITE . " is now exempted from all checks."));
				}else{
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Player " . TextFormat::GREEN . $target . TextFormat::WHITE . " is already exempted."));
				}
				return true;
			}

			// ── /ac unexempt <player> ──────────────────────────────────────
			if($sub === "unexempt"){
				if(!isset($args[1])){
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Usage: /ac unexempt <player>"));
					return true;
				}
				$target = $args[1];
				if($this->unexemptPlayer($target)){
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Player " . TextFormat::GREEN . $target . TextFormat::WHITE . " is no longer exempted."));
				}else{
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Player " . TextFormat::GREEN . $target . TextFormat::WHITE . " was not exempted."));
				}
				return true;
			}

			// ── /ac exemptlist ─────────────────────────────────────────────
			if($sub === "exemptlist"){
				$records = $this->exclusions->getExemptPlayers();
				if(count($records) === 0){
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "No players are currently exempted."));
				}else{
					$names = [];
					foreach($records as $rec){
						$entry = $rec["name"];
						if(isset($rec["uuid"]) and $rec["uuid"] !== null){
							$entry .= TextFormat::GRAY . " (" . substr($rec["uuid"], 0, 8) . "...)";
						}
						$names[] = TextFormat::GREEN . $entry;
					}
					$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Exempted players: " . implode(TextFormat::WHITE . ", ", $names)));
				}
				return true;
			}

			$this->sendAcHelp($sender);
			return true;
		}

		return false;
	}

	/**
	 * Sends the paginated help menu for all anticheat commands.
	 * Format: [command] | [description]
	 *
	 * @param CommandSender $sender
	 * @param int           $page
	 */
	private function sendAcHelp(CommandSender $sender, $page = 1){
		$commands = [
			["cmd" => "/showalerts <on|off>", "desc" => "Toggle anticheat alerts for yourself"],
			["cmd" => "/punishments <enable|disable>", "desc" => "Toggle anticheat punishments globally"],
			["cmd" => "/flags <on|off>", "desc" => "Toggle active check enforcement"],
			["cmd" => "/add-exclusion <world>", "desc" => "Exclude a world from the anticheat"],
			["cmd" => "/remove-exclusion <world>", "desc" => "Remove world from exclusion list"],
			["cmd" => "/chistory <player> [page]", "desc" => "Show stored check logs of a player"],
			["cmd" => "/disable-check <check>", "desc" => "Disable a check globally"],
			["cmd" => "/enable-check <check>", "desc" => "Re-enable a disabled check globally"],
			["cmd" => "/checklist", "desc" => "List all checks and their current state"],
			["cmd" => "/ac listworlds [page]", "desc" => "List all exempt worlds"],
			["cmd" => "/ac wcheck <disable|enable> <check> <world>", "desc" => "Toggle check in specific world"],
			["cmd" => "/ac ccheck <check> <config> <value>", "desc" => "Modify check configuration option"],
			["cmd" => "/ac cconfig <check> [page]", "desc" => "View check configuration options"],
			["cmd" => "/ac exempt <player>", "desc" => "Exempt a player from all checks"],
			["cmd" => "/ac unexempt <player>", "desc" => "Remove player exemption from checks"],
			["cmd" => "/ac exemptlist", "desc" => "List all currently exempted players"],
			["cmd" => "/ac help [page]", "desc" => "Show this commands help list"],
		];

		$total = count($commands);
		$perPage = 5;
		$totalPages = max(1, (int) ceil($total / $perPage));

		if($page > $totalPages){
			$sender->sendMessage(ConfigUtils::prefix(TextFormat::RED . "Page " . $page . " is out of range (1 - " . $totalPages . ")."));
			return;
		}

		$sender->sendMessage(ConfigUtils::prefix(TextFormat::WHITE . "Commands Help (" . TextFormat::AQUA . $page . "/" . $totalPages . TextFormat::WHITE . "):"));

		$slice = array_slice($commands, ($page - 1) * $perPage, $perPage);
		foreach($slice as $item){
			$sender->sendMessage(TextFormat::YELLOW . $item["cmd"] . TextFormat::DARK_GRAY . " | " . TextFormat::WHITE . $item["desc"]);
		}

		if($page < $totalPages){
			$sender->sendMessage(ConfigUtils::prefix(TextFormat::GRAY . "Use /ac help " . ($page + 1) . " to see the next page."));
		}
	}

	/**
	 * Comma-separated display names of all registered checks
	 *
	 * @return string
	 */
	private function getCheckNames(){
		$names = [];
		foreach($this->checks as $check){
			$names[] = $check->getName();
		}
		return implode(", ", $names);
	}

	/**
	 * Notifies enabled staff (and the console) when a player connects.
	 *
	 * @param Player $player
	 */
	public function notifyJoin(Player $player){
		$clientId = $player->getClientId();
		$message = ConfigUtils::prefix(
			TextFormat::WHITE . $player->getName() .
			TextFormat::GRAY . " connected using device " .
			TextFormat::WHITE . $clientId
		);
		$this->alerts->dispatch($message);
	}

	/**
	 * Registers a violation for a player and dispatches the alert to enabled staff.
	 * Violations of the same player+check are throttled by a cooldown.
	 *
	 * @param Player $player
	 * @param string $check
	 * @param string $type
	 * @param string $info
	 * @param int    $amount
	 */
	public function flag(Player $player, $check, $type, $info = "", $amount = 1){
		if(!$this->isCheckActive($check, $player, $player->getLevel())){
			return;
		}

		$key = strtolower($player->getName() . ":" . $check);
		$now = microtime(true) * 1000;
		$cooldown = (int) $this->getConfig()->getNested("alerts.cooldown", 100);
		if(isset($this->lastFlag[$key]) and ($now - $this->lastFlag[$key]) < $cooldown){
			return;
		}
		$this->lastFlag[$key] = $now;

		$vl = $this->violations->addViolation($player, $check, $amount);
		$this->punish($player, $check, $type, $vl);
		$this->checkLogs->log($player, $check, $type, $info, $vl);
		$message = ConfigUtils::prefix(
			TextFormat::WHITE . $player->getName() . TextFormat::GRAY . " failed " . TextFormat::BLUE . $check .
			TextFormat::GRAY . " | " . TextFormat::WHITE . $type .
			($info !== "" ? TextFormat::GRAY . " (" . TextFormat::WHITE . $info . TextFormat::GRAY . ")" : "") .
			TextFormat::GRAY . " | Ping: " . TextFormat::WHITE . Ping::of($player) . TextFormat::GRAY . "ms" .
			TextFormat::GRAY . " | VL: " . TextFormat::RED . $vl
		);
		$this->alerts->dispatch($message);
	}

	// ── punishments ────────────────────────────────────────────────────

	/**
	 * Applies configured punishments once the player's VL crosses each threshold
	 *
	 * @param Player $player
	 * @param string $check
	 * @param string $type
	 * @param int    $vl
	 */
	private function punish(Player $player, $check, $type, $vl){
		if(!$this->punishmentsEnabled){
			return;
		}

		$actions = (array) $this->getConfig()->getNested("punishments.actions", []);
		if(count($actions) === 0){
			return;
		}

		usort($actions, function($a, $b){
			return (int) $a["vl"] <=> (int) $b["vl"];
		});

		$key = strtolower($player->getName() . ":" . $check);
		$applied = isset($this->punished[$key]) ? $this->punished[$key] : [];
		$lastApplied = 0;
		foreach($applied as $threshold){
			$lastApplied = max($lastApplied, (int) $threshold);
		}

		foreach($actions as $action){
			$threshold = (int) $action["vl"];
			if($threshold <= $vl and $threshold > $lastApplied){
				$this->applyPunishment($player, $check, $type, $vl, (string) $action["action"]);
				$this->punished[$key][] = $threshold;
				$lastApplied = $threshold;
			}
		}
	}

	/**
	 * @param Player $player
	 * @param string $check
	 * @param string $type
	 * @param int    $vl
	 * @param string $action warn|kick|ban|ip-ban
	 */
	private function applyPunishment(Player $player, $check, $type, $vl, $action){
		if(!$player->isOnline()){
			return;
		}

		$message = $this->formatPunishmentMessage($action, $check, $type, $vl);
		$duration = (int) $this->getConfig()->getNested("punishments.ban-duration", 0);

		switch(strtolower($action)){
			case "warn":
				if((bool) $this->getConfig()->getNested("punishments.warn.show-message", true)){
					$player->sendMessage($message);
				}
				break;
			case "kick":
			case "ban":
			case "ip-ban":
				$this->getServer()->getScheduler()->scheduleDelayedTask(new PunishmentTask($this, $player, $action, $message, $duration, $check, $type, $vl), 2);
				break;
			default:
				return;
		}

		$this->broadcastPunishment($player, $check, $type, $vl, strtolower($action));

		$this->getLogger()->warning("Punished " . $player->getName() . " for " . $check . " (action: " . $action . ", VL: " . $vl . ")");

		$webhook = "";
		$sendLogConfig = $this->getConfig()->get("send-log");
		if(is_array($sendLogConfig) and isset($sendLogConfig["webhook"])){
			$webhook = (string) $sendLogConfig["webhook"];
		}else{
			$webhook = (string) $this->getConfig()->getNested("send-log.webhook", "");
		}

		if($webhook !== "" and $webhook !== "webhook_link_here"){
			SendLogs::sendPunishment($webhook, $player->getName(), $action, $check, $type, $vl, $this->getServer());
		}
	}

	/**
	 * Sends the configured server-wide broadcast when a punishment is applied.
	 * Empty template = no broadcast for that action.
	 *
	 * @param Player $player
	 * @param string $check
	 * @param string $type
	 * @param int    $vl
	 * @param string $action warn|kick|ban|ip-ban
	 */
	private function broadcastPunishment(Player $player, $check, $type, $vl, $action){
		if(!(bool) $this->getConfig()->getNested("broadcast.show-broadcast", true)){
			return;
		}

		$keys = [
			"kick" => "kick-message",
			"ban" => "ban-message",
			"ip-ban" => "ban-ip",
		];
		$key = isset($keys[$action]) ? $keys[$action] : null;
		if($key === null){
			return;
		}

		$template = (string) $this->getConfig()->getNested("broadcast." . $key, "");
		if($template === ""){
			return;
		}

		$message = str_replace("&", TextFormat::ESCAPE, str_replace(
			["%player%", "%check%", "%type%", "%vl%", "%action%"],
			[$player->getName(), $check, $type, $vl, $action],
			$template
		));

		foreach($this->getServer()->getOnlinePlayers() as $target){
			$target->sendMessage($message);
		}
		$this->getLogger()->info("Broadcast (" . $action . "): " . TextFormat::toANSI($message));
	}

	/**
	 * @param string $action warn|kick|ban|ip-ban
	 * @param string $check
	 * @param string $type
	 * @param int    $vl
	 *
	 * @return string
	 */
	private function formatPunishmentMessage($action, $check, $type, $vl){
		$action = strtolower($action);
		$template = (string) $this->getConfig()->getNested("punishments." . $action . ".message", "");
		if($template === ""){
			$template = (string) $this->getConfig()->getNested("punishments.message-" . $action, "");
		}
		if($template === ""){
			$template = (string) $this->getConfig()->getNested("punishments.message", "&9Azyre &8» &fBehavior not allowed: &6%check%&f (VL: &c%vl%&f).");
		}
		return str_replace("&", TextFormat::ESCAPE, str_replace(["%check%", "%type%", "%vl%", "%action%"], [$check, $type, $vl, $action], $template));
	}

	/**
	 * @param Player $player
	 */
	public function removePlayer(Player $player){
		foreach($this->checks as $check){
			$check->removePlayer($player);
		}
		$this->violations->removePlayer($player);
		$this->alerts->removePlayer($player);
		$name = strtolower($player->getName());
		unset($this->punished[$name]);
		foreach(array_keys($this->punished) as $key){
			if(strpos($key, $name . ":") === 0){
				unset($this->punished[$key]);
			}
		}
		foreach(array_keys($this->lastFlag) as $key){
			if(strpos($key, $name . ":") === 0){
				unset($this->lastFlag[$key]);
			}
		}
	}
}

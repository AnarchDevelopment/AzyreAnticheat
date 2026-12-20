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

use AzyreAC\Utils\ConfigUtils;
use pocketmine\Player;

class ExclusionsManager{

	/** @var AzyreAC */
	private $plugin;

	/** @var string[] lowercased world names excluded from the anticheat */
	private $worlds = [];

	/** @var array[] key => ["name" => string, "uuid" => string|null, "added_at" => int] */
	private $exemptPlayers = [];

	/** @var bool[] lowercase UUID => true for fast lookup */
	private $exemptUuids = [];

	/** @var bool[] lowercase name => true for fast lookup */
	private $exemptNames = [];

	/** @var string */
	private $file;

	public function __construct($plugin){
		$this->plugin = $plugin;
		$this->file = $plugin->getDataFolder() . "Azyre.json";
		$this->load();
	}

	/**
	 * Loads exclusions from Azyre.json, with automatic migration from exclusions.json if present.
	 */
	public function load(){
		$this->worlds = [];
		$this->exemptPlayers = [];
		$this->exemptUuids = [];
		$this->exemptNames = [];

		$needsSave = false;

		// Migration from legacy exclusions.json if Azyre.json does not exist yet
		if(!file_exists($this->file)){
			$legacyFile = $this->plugin->getDataFolder() . "exclusions.json";
			if(file_exists($legacyFile)){
				$legacyContent = @file_get_contents($legacyFile);
				$legacyData = json_decode($legacyContent, true);
				if(is_array($legacyData) and isset($legacyData["worlds"]) and is_array($legacyData["worlds"])){
					foreach($legacyData["worlds"] as $world){
						if(is_string($world) and trim($world) !== ""){
							$this->worlds[] = strtolower(trim($world));
						}
					}
				}
				$needsSave = true;
			}
		}else{
			$raw = @file_get_contents($this->file);
			if($raw !== false and trim($raw) !== ""){
				$data = json_decode($raw, true);
				if(is_array($data)){
					if(isset($data["worlds"]) and is_array($data["worlds"])){
						foreach($data["worlds"] as $world){
							if(is_string($world) and trim($world) !== ""){
								$key = strtolower(trim($world));
								if(!in_array($key, $this->worlds, true)){
									$this->worlds[] = $key;
								}
							}
						}
					}

					if(isset($data["exempt_players"]) and is_array($data["exempt_players"])){
						foreach($data["exempt_players"] as $id => $record){
							if(is_array($record)){
								$name = isset($record["name"]) ? (string) $record["name"] : (string) $id;
								$uuid = isset($record["uuid"]) && is_string($record["uuid"]) ? $record["uuid"] : null;
								$addedAt = isset($record["added_at"]) ? (int) $record["added_at"] : time();
								$key = $uuid !== null ? strtolower($uuid) : strtolower($name);

								$this->exemptPlayers[$key] = [
									"name" => $name,
									"uuid" => $uuid,
									"added_at" => $addedAt
								];
								$this->exemptNames[strtolower($name)] = true;
								if($uuid !== null){
									$this->exemptUuids[strtolower($uuid)] = true;
								}
							}elseif(is_string($record)){
								// Simple name or uuid string fallback
								$name = $record;
								$key = strtolower($name);
								$this->exemptPlayers[$key] = [
									"name" => $name,
									"uuid" => null,
									"added_at" => time()
								];
								$this->exemptNames[$key] = true;
							}
						}
					}
				}
			}
		}

		if($needsSave or !file_exists($this->file)){
			$this->save();
		}
	}

	/**
	 * Persists data to Azyre.json safely.
	 *
	 * @return bool
	 */
	public function save(){
		$payload = [
			"worlds" => array_values($this->worlds),
			"exempt_players" => $this->exemptPlayers
		];

		$json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
		if($json === false){
			return false;
		}

		return ConfigUtils::safeWrite($this->file, $json);
	}

	// ── World exclusions ───────────────────────────────────────────────

	/**
	 * @param string $worldName
	 *
	 * @return bool
	 */
	public function isExcluded($worldName){
		return in_array(strtolower(trim($worldName)), $this->worlds, true);
	}

	/**
	 * @return string[]
	 */
	public function getExcludedWorlds(){
		return $this->worlds;
	}

	/**
	 * Adds a world to the exclusion list and persists it.
	 *
	 * @param string $worldName
	 *
	 * @return bool false if already excluded
	 */
	public function add($worldName){
		$key = strtolower(trim($worldName));
		if($key === ""){
			return false;
		}
		if(!in_array($key, $this->worlds, true)){
			$this->worlds[] = $key;
			$this->save();
			return true;
		}
		return false;
	}

	/**
	 * Removes a world from the exclusion list and persists it.
	 *
	 * @param string $worldName
	 *
	 * @return bool false if was not excluded
	 */
	public function remove($worldName){
		$key = strtolower(trim($worldName));
		$index = array_search($key, $this->worlds, true);
		if($index === false){
			return false;
		}
		array_splice($this->worlds, $index, 1);
		$this->save();
		return true;
	}

	// ── Player exemptions ──────────────────────────────────────────────

	/**
	 * Checks if a player is exempted from anticheat checks.
	 * Supports Player object, UUID string, or player name string.
	 *
	 * @param Player|string $player
	 *
	 * @return bool
	 */
	public function isPlayerExempt($player){
		if($player instanceof Player){
			$uuid = strtolower($player->getUniqueId()->toString());
			if(isset($this->exemptUuids[$uuid])){
				return true;
			}
			$name = strtolower($player->getName());
			return isset($this->exemptNames[$name]);
		}

		$str = strtolower(trim((string) $player));
		if(isset($this->exemptUuids[$str]) or isset($this->exemptNames[$str])){
			return true;
		}

		return false;
	}

	/**
	 * Exempts a player from anticheat checks and persists the change.
	 *
	 * @param Player|string $player
	 *
	 * @return bool false if already exempted
	 */
	public function exemptPlayer($player){
		$name = "";
		$uuid = null;

		if($player instanceof Player){
			$name = $player->getName();
			$uuid = $player->getUniqueId()->toString();
		}else{
			$target = trim((string) $player);
			$online = $this->plugin->getServer()->getPlayerExact($target);
			if($online instanceof Player){
				$name = $online->getName();
				$uuid = $online->getUniqueId()->toString();
			}else{
				$name = $target;
				// Check if server has offline player data with UUID
				$offline = $this->plugin->getServer()->getOfflinePlayer($target);
				if($offline !== null and method_exists($offline, "getUniqueId")){
					$rawUuid = $offline->getUniqueId();
					if($rawUuid !== null){
						$uuid = is_object($rawUuid) ? $rawUuid->toString() : (string) $rawUuid;
					}
				}
			}
		}

		if($name === ""){
			return false;
		}

		if($this->isPlayerExempt($uuid !== null ? $uuid : $name)){
			return false;
		}

		$key = $uuid !== null ? strtolower($uuid) : strtolower($name);
		$this->exemptPlayers[$key] = [
			"name" => $name,
			"uuid" => $uuid,
			"added_at" => time()
		];
		$this->exemptNames[strtolower($name)] = true;
		if($uuid !== null){
			$this->exemptUuids[strtolower($uuid)] = true;
		}

		$this->save();
		return true;
	}

	/**
	 * Unexempts a player from anticheat checks and persists the change.
	 *
	 * @param Player|string $player
	 *
	 * @return bool false if player was not exempted
	 */
	public function unexemptPlayer($player){
		$needle = "";
		$uuid = null;

		if($player instanceof Player){
			$needle = strtolower($player->getName());
			$uuid = strtolower($player->getUniqueId()->toString());
		}else{
			$needle = strtolower(trim((string) $player));
		}

		$foundKey = null;
		foreach($this->exemptPlayers as $key => $data){
			if($key === $needle or strtolower($data["name"]) === $needle){
				$foundKey = $key;
				break;
			}
			if($uuid !== null and isset($data["uuid"]) and strtolower((string) $data["uuid"]) === $uuid){
				$foundKey = $key;
				break;
			}
			if(isset($data["uuid"]) and strtolower((string) $data["uuid"]) === $needle){
				$foundKey = $key;
				break;
			}
		}

		if($foundKey === null){
			return false;
		}

		$record = $this->exemptPlayers[$foundKey];
		unset($this->exemptPlayers[$foundKey]);

		if(isset($record["name"])){
			unset($this->exemptNames[strtolower($record["name"])]);
		}
		if(isset($record["uuid"]) and $record["uuid"] !== null){
			unset($this->exemptUuids[strtolower($record["uuid"])]);
		}

		$this->save();
		return true;
	}

	/**
	 * Returns all exempted players.
	 *
	 * @return array[] array of ["name" => string, "uuid" => string|null, "added_at" => int]
	 */
	public function getExemptPlayers(){
		return array_values($this->exemptPlayers);
	}
}

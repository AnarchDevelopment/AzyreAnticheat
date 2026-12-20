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

use AzyreAC\Checks\Check;
use AzyreAC\Utils\ConfigUtils;

class ChecksManager{

	/** @var AzyreAC */
	private $plugin;

	/** @var string */
	private $file;

	/**
	 * Canonical check name => ["enabled" => bool, "disabled_worlds" => string[]]
	 *
	 * @var array
	 */
	private $checksData = [];

	/**
	 * Lowercase name => Canonical name
	 *
	 * @var string[]
	 */
	private $nameMap = [];

	public function __construct($plugin){
		$this->plugin = $plugin;
		$this->file = $plugin->getDataFolder() . "checks.yml";
		$this->load();
	}

	/**
	 * Loads check configurations from checks.yml.
	 */
	public function load(){
		$this->checksData = [];
		$this->nameMap = [];

		if(!file_exists($this->file)){
			return;
		}

		$raw = @file_get_contents($this->file);
		if($raw === false or trim($raw) === ""){
			return;
		}

		$parsed = null;
		if(function_exists("yaml_parse")){
			$parsed = @yaml_parse($raw);
		}

		if(!is_array($parsed) or !isset($parsed["checks"]) or !is_array($parsed["checks"])){
			return;
		}

		foreach($parsed["checks"] as $name => $data){
			$canonicalName = (string) $name;
			$lower = strtolower($canonicalName);
			$this->nameMap[$lower] = $canonicalName;

			if(is_array($data)){
				$enabled = isset($data["enabled"]) ? (bool) $data["enabled"] : true;
				$disabledWorlds = [];
				if(isset($data["disabled_worlds"]) and is_array($data["disabled_worlds"])){
					foreach($data["disabled_worlds"] as $dw){
						if(is_string($dw) and trim($dw) !== ""){
							$disabledWorlds[] = strtolower(trim($dw));
						}
					}
				}
				$this->checksData[$canonicalName] = [
					"enabled" => $enabled,
					"disabled_worlds" => array_values(array_unique($disabledWorlds))
				];
			}elseif(is_bool($data)){
				$this->checksData[$canonicalName] = [
					"enabled" => $data,
					"disabled_worlds" => []
				];
			}else{
				$this->checksData[$canonicalName] = [
					"enabled" => true,
					"disabled_worlds" => []
				];
			}
		}
	}

	/**
	 * Ensures all currently registered Check instances exist in checks.yml.
	 * Preserves existing settings and adds defaults for any new checks.
	 *
	 * @param Check[] $registeredChecks
	 */
	public function syncChecks(array $registeredChecks){
		$changed = false;

		foreach($registeredChecks as $check){
			$name = $check->getName();
			$lower = strtolower($name);

			if(!isset($this->nameMap[$lower])){
				$this->nameMap[$lower] = $name;
				$this->checksData[$name] = [
					"enabled" => true,
					"disabled_worlds" => []
				];
				$changed = true;
			}
		}

		if($changed or !file_exists($this->file)){
			$this->save();
		}
	}

	/**
	 * Persists the current check states to checks.yml safely.
	 *
	 * @return bool
	 */
	public function save(){
		$out = [
			"checks" => $this->checksData
		];

		if(function_exists("yaml_emit")){
			$content = yaml_emit($out, YAML_UTF8_ENCODING);
		}else{
			// Minimal fallback emitter for simple key-value structure
			$lines = ["checks:"];
			foreach($this->checksData as $name => $data){
				$lines[] = "  " . $name . ":";
				$lines[] = "    enabled: " . ($data["enabled"] ? "true" : "false");
				$lines[] = "    disabled_worlds:";
				if(empty($data["disabled_worlds"])){
					$lines[] = "      []";
				}else{
					foreach($data["disabled_worlds"] as $w){
						$lines[] = "      - " . $w;
					}
				}
			}
			$content = implode("\n", $lines) . "\n";
		}

		return ConfigUtils::safeWrite($this->file, $content);
	}

	/**
	 * Resolves a check name case-insensitively to its canonical name.
	 *
	 * @param string $name
	 *
	 * @return string|null
	 */
	public function getCanonicalName($name){
		$lower = strtolower(trim((string) $name));
		return isset($this->nameMap[$lower]) ? $this->nameMap[$lower] : null;
	}

	/**
	 * Checks whether a check is globally enabled.
	 *
	 * @param string $name
	 *
	 * @return bool
	 */
	public function isCheckEnabled($name){
		$canonical = $this->getCanonicalName($name);
		if($canonical === null or !isset($this->checksData[$canonical])){
			return true;
		}
		return (bool) $this->checksData[$canonical]["enabled"];
	}

	/**
	 * Enables or disables a check globally and persists the change.
	 *
	 * @param string $name
	 * @param bool   $enabled
	 *
	 * @return bool whether the state changed
	 */
	public function setCheckEnabled($name, $enabled){
		$canonical = $this->getCanonicalName($name);
		if($canonical === null){
			$canonical = (string) $name;
			$this->nameMap[strtolower($canonical)] = $canonical;
			$this->checksData[$canonical] = [
				"enabled" => (bool) $enabled,
				"disabled_worlds" => []
			];
			$this->save();
			return true;
		}

		if($this->checksData[$canonical]["enabled"] === (bool) $enabled){
			return false;
		}

		$this->checksData[$canonical]["enabled"] = (bool) $enabled;
		$this->save();
		return true;
	}

	/**
	 * Checks whether a check is specifically disabled in a world.
	 *
	 * @param string $name
	 * @param string $worldName
	 *
	 * @return bool
	 */
	public function isCheckDisabledInWorld($name, $worldName){
		$canonical = $this->getCanonicalName($name);
		if($canonical === null or !isset($this->checksData[$canonical])){
			return false;
		}

		$key = strtolower(trim((string) $worldName));
		return in_array($key, $this->checksData[$canonical]["disabled_worlds"], true);
	}

	/**
	 * Disables a check in a specific world and persists the change.
	 *
	 * @param string $name
	 * @param string $worldName
	 *
	 * @return bool false if already disabled in that world
	 */
	public function disableCheckInWorld($name, $worldName){
		$canonical = $this->getCanonicalName($name);
		if($canonical === null){
			return false;
		}

		$worldKey = strtolower(trim((string) $worldName));
		if($worldKey === ""){
			return false;
		}

		if(!in_array($worldKey, $this->checksData[$canonical]["disabled_worlds"], true)){
			$this->checksData[$canonical]["disabled_worlds"][] = $worldKey;
			$this->save();
			return true;
		}

		return false;
	}

	/**
	 * Re-enables a check in a specific world (removes it from disabled_worlds) and persists.
	 *
	 * @param string $name
	 * @param string $worldName
	 *
	 * @return bool false if was not disabled in that world
	 */
	public function enableCheckInWorld($name, $worldName){
		$canonical = $this->getCanonicalName($name);
		if($canonical === null){
			return false;
		}

		$worldKey = strtolower(trim((string) $worldName));
		$idx = array_search($worldKey, $this->checksData[$canonical]["disabled_worlds"], true);
		if($idx === false){
			return false;
		}

		array_splice($this->checksData[$canonical]["disabled_worlds"], $idx, 1);
		$this->save();
		return true;
	}

	/**
	 * Returns the list of worlds where the check is specifically disabled.
	 *
	 * @param string $name
	 *
	 * @return string[]
	 */
	public function getDisabledWorlds($name){
		$canonical = $this->getCanonicalName($name);
		if($canonical === null or !isset($this->checksData[$canonical])){
			return [];
		}
		return $this->checksData[$canonical]["disabled_worlds"];
	}

	/**
	 * Returns all checks data.
	 *
	 * @return array
	 */
	public function getAllChecksData(){
		return $this->checksData;
	}
}

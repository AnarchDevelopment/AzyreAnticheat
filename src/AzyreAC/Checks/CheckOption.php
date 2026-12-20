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

class CheckOption{

	/** @var string */
	private $name;

	/** @var string */
	private $configPath;

	/** @var string */
	private $description;

	/** @var string "bool"|"int"|"float"|"string" */
	private $type;

	/** @var mixed */
	private $defaultValue;

	/**
	 * @param string $name
	 * @param string $configPath
	 * @param string $description
	 * @param string $type
	 * @param mixed  $defaultValue
	 */
	public function __construct($name, $configPath, $description, $type, $defaultValue){
		$this->name = (string) $name;
		$this->configPath = (string) $configPath;
		$this->description = (string) $description;
		$this->type = strtolower((string) $type);
		$this->defaultValue = $defaultValue;
	}

	/**
	 * @return string
	 */
	public function getName(){
		return $this->name;
	}

	/**
	 * @return string
	 */
	public function getConfigPath(){
		return $this->configPath;
	}

	/**
	 * @return string
	 */
	public function getDescription(){
		return $this->description;
	}

	/**
	 * @return string
	 */
	public function getType(){
		return $this->type;
	}

	/**
	 * @return mixed
	 */
	public function getDefaultValue(){
		return $this->defaultValue;
	}

	/**
	 * Parses and validates a raw input string according to the option's type.
	 *
	 * @param string $raw
	 *
	 * @return array [bool $success, mixed $parsedValue, string $errorMessage]
	 */
	public function parseValue($raw){
		$trimmed = trim((string) $raw);

		switch($this->type){
			case "bool":
			case "boolean":
				$low = strtolower($trimmed);
				if(in_array($low, ["true", "1", "on", "enable", "enabled", "yes"], true)){
					return [true, true, ""];
				}
				if(in_array($low, ["false", "0", "off", "disable", "disabled", "no"], true)){
					return [true, false, ""];
				}
				return [false, null, "Expected boolean value (true/false, on/off, enable/disable)"];

			case "int":
			case "integer":
				if(filter_var($trimmed, FILTER_VALIDATE_INT) !== false){
					return [true, (int) $trimmed, ""];
				}
				return [false, null, "Expected integer value"];

			case "float":
			case "double":
				if(is_numeric($trimmed)){
					return [true, (float) $trimmed, ""];
				}
				return [false, null, "Expected numeric value"];

			case "string":
				return [true, (string) $raw, ""];

			default:
				return [true, $raw, ""];
		}
	}
}

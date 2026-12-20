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

use pocketmine\Player;

class CheckLogManager{

	/** @var AzyreAC */
	private $plugin;

	/** @var \SQLite3|null */
	private $db;

	public function __construct(AzyreAC $plugin){
		$this->plugin = $plugin;
		$this->init();
	}

	/**
	 * @return bool whether the SQLite3 database is available
	 */
	public function isAvailable(){
		return $this->db !== null;
	}

	private function init(){
		if(!class_exists("SQLite3")){
			$this->plugin->getLogger()->warning("SQLite3 extension not found, check logs will not be stored");
			return;
		}
		try{
			$this->db = new \SQLite3($this->plugin->getDataFolder() . "PCheck.db");
			$this->db->busyTimeout(3000);
			$this->db->exec("CREATE TABLE IF NOT EXISTS checks(
				id INTEGER PRIMARY KEY AUTOINCREMENT,
				player TEXT NOT NULL,
				time INTEGER NOT NULL,
				check_name TEXT NOT NULL,
				type TEXT NOT NULL,
				info TEXT NOT NULL,
				vl INTEGER NOT NULL
			)");
			$this->db->exec("CREATE INDEX IF NOT EXISTS idx_checks_player ON checks(player)");
		}catch(\Exception $e){
			$this->plugin->getLogger()->warning("Failed to open PCheck.db: " . $e->getMessage());
			$this->db = null;
		}
	}

	/**
	 * Stores a flagged check for the player.
	 *
	 * @param Player $player
	 * @param string $check
	 * @param string $type
	 * @param string $info
	 * @param int    $vl
	 */
	public function log(Player $player, $check, $type, $info, $vl){
		if($this->db === null){
			return;
		}
		try{
			$stmt = $this->db->prepare("INSERT INTO checks(player, time, check_name, type, info, vl) VALUES(:player, :time, :check, :type, :info, :vl)");
			$stmt->bindValue(":player", strtolower($player->getName()), SQLITE3_TEXT);
			$stmt->bindValue(":time", time(), SQLITE3_INTEGER);
			$stmt->bindValue(":check", (string) $check, SQLITE3_TEXT);
			$stmt->bindValue(":type", (string) $type, SQLITE3_TEXT);
			$stmt->bindValue(":info", (string) $info, SQLITE3_TEXT);
			$stmt->bindValue(":vl", (int) $vl, SQLITE3_INTEGER);
			$stmt->execute();
			$stmt->close();
		}catch(\Exception $e){
			$this->plugin->getLogger()->warning("Failed to store check log: " . $e->getMessage());
		}
	}

	/**
	 * Returns one page of check logs for the player, newest first.
	 *
	 * @param string $playerName
	 * @param int    $page
	 * @param int    $perPage
	 *
	 * @return array[] list of rows with time, check_name, type, info, vl keys
	 */
	public function getHistory($playerName, $page = 1, $perPage = 10){
		if($this->db === null){
			return [];
		}
		$offset = max(0, ((int) $page - 1) * (int) $perPage);
		$rows = [];
		try{
			$stmt = $this->db->prepare("SELECT time, check_name, type, info, vl FROM checks WHERE player = :player ORDER BY id DESC LIMIT :limit OFFSET :offset");
			$stmt->bindValue(":player", strtolower($playerName), SQLITE3_TEXT);
			$stmt->bindValue(":limit", (int) $perPage, SQLITE3_INTEGER);
			$stmt->bindValue(":offset", $offset, SQLITE3_INTEGER);
			$result = $stmt->execute();
			while($row = $result->fetchArray(SQLITE3_ASSOC)){
				$rows[] = $row;
			}
			$stmt->close();
		}catch(\Exception $e){
			$this->plugin->getLogger()->warning("Failed to read check logs: " . $e->getMessage());
		}
		return $rows;
	}

	/**
	 * Total amount of stored logs for the player.
	 *
	 * @param string $playerName
	 *
	 * @return int
	 */
	public function getCount($playerName){
		if($this->db === null){
			return 0;
		}
		try{
			$stmt = $this->db->prepare("SELECT COUNT(*) AS c FROM checks WHERE player = :player");
			$stmt->bindValue(":player", strtolower($playerName), SQLITE3_TEXT);
			$result = $stmt->execute();
			$row = $result->fetchArray(SQLITE3_ASSOC);
			$stmt->close();
			return (int) $row["c"];
		}catch(\Exception $e){
			$this->plugin->getLogger()->warning("Failed to count check logs: " . $e->getMessage());
		}
		return 0;
	}

	public function close(){
		if($this->db !== null){
			$this->db->close();
			$this->db = null;
		}
	}
}

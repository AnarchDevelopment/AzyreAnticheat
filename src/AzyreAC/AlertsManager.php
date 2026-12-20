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
use pocketmine\utils\TextFormat;

class AlertsManager{

	/** @var AzyreAC */
	private $plugin;

	/** @var bool[] player name (lowercased) => true */
	private $enabled = [];

	public function __construct(AzyreAC $plugin){
		$this->plugin = $plugin;
	}

	/**
	 * @param Player $player
	 * @param bool   $value
	 */
	public function setEnabled(Player $player, $value){
		$name = strtolower($player->getName());
		if($value){
			$this->enabled[$name] = true;
		}else{
			unset($this->enabled[$name]);
		}
	}

	/**
	 * @param Player $player
	 *
	 * @return bool
	 */
	public function isEnabled(Player $player){
		return isset($this->enabled[strtolower($player->getName())]);
	}

	/**
	 * Sends an alert message to every enabled staff member (and the console)
	 *
	 * @param string $message
	 */
	public function dispatch($message){
		$recipients = [];
		foreach($this->plugin->getServer()->getOnlinePlayers() as $player){
			if($this->isEnabled($player)){
				$recipients[] = $player;
			}
		}

		if(count($recipients) > 0){
			$this->plugin->getServer()->broadcastMessage($message, $recipients);
		}
		$this->plugin->getLogger()->info(TextFormat::toANSI($message));

		$webhook = "";
		$sendLogConfig = $this->plugin->getConfig()->get("send-log");
		if(is_array($sendLogConfig) and isset($sendLogConfig["webhook"])){
			$webhook = (string) $sendLogConfig["webhook"];
		}else{
			$webhook = (string) $this->plugin->getConfig()->getNested("send-log.webhook", "");
		}

		if($webhook !== "" and $webhook !== "webhook_link_here"){
			SendLogs::send($webhook, $message, $this->plugin->getServer());
		}
	}

	/**
	 * Called when a player disconnects. The alert preference is intentionally
	 * kept in memory so staff keep their /showalerts setting across reconnects;
	 * it is cleared automatically when the plugin/server restarts.
	 *
	 * @param Player $player
	 */
	public function removePlayer(Player $player){
	}
}

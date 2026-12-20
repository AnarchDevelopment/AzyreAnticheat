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

use pocketmine\command\ConsoleCommandSender;
use pocketmine\Player;
use pocketmine\plugin\Plugin;
use pocketmine\scheduler\PluginTask;

/**
 * Applies a kick/ban a couple of ticks after it was scheduled, so the player
 * is never closed in the middle of an event/tick (which can crash the level tick).
 * When punishments.<action>.use-command is enabled, the configured console
 * command is executed instead of the plugin's own system.
 */
class PunishmentTask extends PluginTask{

	/** @var Player */
	private $player;

	/** @var string */
	private $action;

	/** @var string */
	private $message;

	/** @var int */
	private $duration;

	/** @var string */
	private $check;

	/** @var string */
	private $type;

	/** @var int */
	private $vl;

	/**
	 * @param Plugin $owner
	 * @param Player $player
	 * @param string $action  kick|ban|ip-ban
	 * @param string $message
	 * @param int    $duration seconds (0 = permanent)
	 * @param string $check
	 * @param string $type
	 * @param int    $vl
	 */
	public function __construct(Plugin $owner, Player $player, $action, $message, $duration, $check = "", $type = "", $vl = 0){
		parent::__construct($owner);
		$this->player = $player;
		$this->action = $action;
		$this->message = $message;
		$this->duration = $duration;
		$this->check = $check;
		$this->type = $type;
		$this->vl = $vl;
	}

	public function onRun($currentTicks){
		$player = $this->player;
		if(!$player->isOnline()){
			return; // already gone, nothing to do
		}

		$server = $this->getOwner()->getServer();
		$action = strtolower($this->action);
		$config = $this->getOwner()->getConfig();

		// external command mode: run the configured console command instead of
		// the plugin's built-in system (command must be configured without /)
		$useCommand = (bool) $config->getNested("punishments." . $action . ".use-command", false);
		$command = (string) $config->getNested("punishments." . $action . ".command", "");
		if($useCommand and trim($command) !== ""){
			$placeholders = [
				"%player%" => $player->getName(),
				"%ip%" => $player->getAddress(),
				"%uuid%" => $player->getUniqueId()->toString(),
				"%check%" => $this->check,
				"%type%" => $this->type,
				"%vl%" => (string) $this->vl,
				"%reason%" => $this->message,
			];
			$server->dispatchCommand(new ConsoleCommandSender(), strtr(trim($command), $placeholders));
			return;
		}

		// built-in plugin system
		$expires = $this->duration > 0 ? time() + $this->duration : null;

		switch($action){
			case "kick":
				$player->kick($this->message, false);
				break;
			case "ban":
				$server->getNameBans()->addBan($player->getName(), $this->message, $expires, "AzyreAC");
				$player->kick($this->message, false);
				break;
			case "ip-ban":
				$server->getNameBans()->addBan($player->getName(), $this->message, $expires, "AzyreAC");
				$server->getIPBans()->addBan($player->getAddress(), $this->message, $expires, "AzyreAC");
				$player->kick($this->message, false);
				break;
		}
	}
}

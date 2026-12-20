<?php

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

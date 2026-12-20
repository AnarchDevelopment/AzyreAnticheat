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

use pocketmine\scheduler\AsyncTask;
use pocketmine\Server;
use pocketmine\utils\TextFormat;

/**
 * Class SendLogs
 *
 * Sends anticheat alert logs and punishment alerts to a Discord webhook asynchronously.
 */
class SendLogs extends AsyncTask{

	/** @var string */
	private $webhook;

	/** @var string JSON-encoded payload */
	private $data;

	/**
	 * @param string       $webhook
	 * @param string|array $message
	 */
	public function __construct($webhook, $message){
		$this->webhook = (string) $webhook;

		if(is_array($message)){
			$this->data = json_encode($message);
			return;
		}

		$cleanMessage = TextFormat::clean((string) $message);

		// Base embed structure
		$embed = [
			"title" => "🚨 AzyreAC Alert",
			"description" => $cleanMessage,
			"color" => 0xE74C3C, // Red
			"footer" => [
				"text" => "AzyreAC Anticheat"
			],
			"timestamp" => gmdate("Y-m-d\TH:i:s\Z")
		];

		// Check if it's a cheat violation: [Azyre] or Azyre » <Player> failed <Check> | <Type> [ (<Info>)] | Ping: <Ping>ms | VL: <VL>
		if(preg_match('/(?:\[Azyre\]|Azyre\s*[»>])\s+(\S+)\s+failed\s+([^|]+)\|\s*([^|]+)/iu', $cleanMessage, $matches)){
			$player = trim($matches[1]);
			$check = trim($matches[2]);
			$typeAndInfo = trim($matches[3]);

			// Extract Ping reliably
			$ping = "N/A";
			if(preg_match('/Ping:\s*([^\s|]+)/i', $cleanMessage, $pMatches)){
				$ping = trim($pMatches[1]);
			}

			// Extract VL reliably
			$vl = "1";
			if(preg_match('/VL:\s*(\d+)/i', $cleanMessage, $vlMatches)){
				$vl = trim($vlMatches[1]);
			}

			$embed["title"] = "🚨 Anticheat Alert";
			$embed["description"] = "**" . $player . "** failed **" . $check . "**";
			$embed["fields"] = [
				[
					"name" => "Player",
					"value" => $player,
					"inline" => true
				],
				[
					"name" => "Check",
					"value" => $check,
					"inline" => true
				],
				[
					"name" => "Type / Info",
					"value" => $typeAndInfo,
					"inline" => false
				],
				[
					"name" => "Ping",
					"value" => $ping,
					"inline" => true
				],
				[
					"name" => "VL",
					"value" => $vl,
					"inline" => true
				]
			];
		}elseif(preg_match('/\[Azyre\]\s+(\S+)\s+has\s+(?:been\s+)?(kicked\s+out|banned|ip-banned)\s+from:\s*(.*)/i', $cleanMessage, $pMatches)){
			// Punishment broadcast message
			$pPlayer = trim($pMatches[1]);
			$pAction = trim($pMatches[2]);
			$pCheck = trim($pMatches[3]);

			$actionName = "Sancionado";
			$actionColor = 0xC0392B;
			if(stripos($pAction, "kick") !== false){
				$actionName = "Expulsado (Kick)";
				$actionColor = 0xE67E22;
			}elseif(stripos($pAction, "ip-ban") !== false){
				$actionName = "IP-Baneado";
				$actionColor = 0x8E44AD;
			}elseif(stripos($pAction, "ban") !== false){
				$actionName = "Baneado";
				$actionColor = 0xC0392B;
			}

			$embed["title"] = "⚖️ Sanción de Anticheat - " . $actionName;
			$embed["description"] = "**" . $pPlayer . "** ha sido **" . $actionName . "** por el anticheat.";
			$embed["color"] = $actionColor;
			$embed["fields"] = [
				[
					"name" => "Jugador",
					"value" => $pPlayer,
					"inline" => true
				],
				[
					"name" => "Sanción",
					"value" => $actionName,
					"inline" => true
				],
				[
					"name" => "Check",
					"value" => $pCheck,
					"inline" => true
				]
			];
		}elseif(strpos($cleanMessage, "connected using device") !== false){
			$embed["title"] = "ℹ️ Staff Alert - Player Joined";
			$embed["color"] = 0x3498DB; // Blue
		}

		$payload = [
			"username" => "AzyreAC",
			"embeds" => [$embed]
		];

		$this->data = json_encode($payload);
	}

	public function onRun(){
		if(empty($this->webhook) or !filter_var($this->webhook, FILTER_VALIDATE_URL)){
			return;
		}

		if(function_exists("curl_init")){
			$curl = curl_init();
			curl_setopt($curl, CURLOPT_URL, $this->webhook);
			curl_setopt($curl, CURLOPT_POST, true);
			curl_setopt($curl, CURLOPT_POSTFIELDS, $this->data);
			curl_setopt($curl, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
			curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
			curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
			curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 5);
			curl_setopt($curl, CURLOPT_TIMEOUT, 5);
			curl_setopt($curl, CURLOPT_USERAGENT, "AzyreAC-Discord-Webhook");
			curl_exec($curl);
			curl_close($curl);
		}else{
			$context = stream_context_create([
				"http" => [
					"method" => "POST",
					"header" => "Content-Type: application/json\r\nUser-Agent: AzyreAC-Discord-Webhook\r\n",
					"content" => $this->data,
					"timeout" => 5
				],
				"ssl" => [
					"verify_peer" => false,
					"verify_peer_name" => false
				]
			]);
			@file_get_contents($this->webhook, false, $context);
		}
	}

	/**
	 * Convenience method to asynchronously dispatch an alert log to the configured Discord webhook.
	 *
	 * @param string      $webhook
	 * @param string      $message
	 * @param Server|null $server
	 */
	public static function send($webhook, $message, Server $server = null){
		$webhook = trim((string) $webhook);
		if($webhook === "" or $webhook === "webhook_link_here" or !filter_var($webhook, FILTER_VALIDATE_URL)){
			return;
		}

		if($server === null){
			$server = Server::getInstance();
		}

		if($server !== null){
			$server->getScheduler()->scheduleAsyncTask(new self($webhook, $message));
		}
	}

	/**
	 * Sends a structured punishment log (kick, ban, ip-ban, warn) to the Discord webhook asynchronously.
	 *
	 * @param string      $webhook
	 * @param string      $player
	 * @param string      $action
	 * @param string      $check
	 * @param string      $type
	 * @param int         $vl
	 * @param Server|null $server
	 */
	public static function sendPunishment($webhook, $player, $action, $check, $type, $vl, Server $server = null){
		$webhook = trim((string) $webhook);
		if($webhook === "" or $webhook === "webhook_link_here" or !filter_var($webhook, FILTER_VALIDATE_URL)){
			return;
		}

		$actionLower = strtolower($action);
		$actionTitles = [
			"kick" => "🔨 Expulsión (Kick)",
			"ban" => "⛔ Baneo (Ban)",
			"ip-ban" => "🚫 Baneo de IP (IP-Ban)",
			"warn" => "⚠️ Advertencia (Warn)"
		];
		$actionColors = [
			"kick" => 0xE67E22, // Orange
			"ban" => 0xC0392B, // Dark Red
			"ip-ban" => 0x8E44AD, // Purple
			"warn" => 0xF1C40F // Yellow
		];

		$title = isset($actionTitles[$actionLower]) ? $actionTitles[$actionLower] : "⚖️ Sanción de Anticheat (" . ucfirst($action) . ")";
		$color = isset($actionColors[$actionLower]) ? $actionColors[$actionLower] : 0xE74C3C;

		$embed = [
			"title" => $title,
			"description" => "**" . $player . "** ha sido sancionado con **" . strtoupper($action) . "** por el anticheat.",
			"color" => $color,
			"fields" => [
				[
					"name" => "Jugador",
					"value" => $player,
					"inline" => true
				],
				[
					"name" => "Sanción",
					"value" => ucfirst($action),
					"inline" => true
				],
				[
					"name" => "Check",
					"value" => $check,
					"inline" => true
				],
				[
					"name" => "Tipo / Info",
					"value" => $type !== "" ? $type : "N/A",
					"inline" => true
				],
				[
					"name" => "VL acumulado",
					"value" => (string) $vl,
					"inline" => true
				]
			],
			"footer" => [
				"text" => "AzyreAC Anticheat"
			],
			"timestamp" => gmdate("Y-m-d\TH:i:s\Z")
		];

		$payload = [
			"username" => "AzyreAC",
			"embeds" => [$embed]
		];

		if($server === null){
			$server = Server::getInstance();
		}

		if($server !== null){
			$server->getScheduler()->scheduleAsyncTask(new self($webhook, $payload));
		}
	}
}

/**
 * Functional helper to send logs to Discord webhook.
 *
 * @param string      $webhook
 * @param string      $message
 * @param Server|null $server
 */
function send_log($webhook, $message, Server $server = null){
	SendLogs::send($webhook, $message, $server);
}

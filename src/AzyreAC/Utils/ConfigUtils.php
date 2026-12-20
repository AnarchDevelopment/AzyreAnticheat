<?php

namespace AzyreAC\Utils;

use pocketmine\utils\TextFormat;

class ConfigUtils{

	/**
	 * Anticheat message prefix: &9Azyre &8» &r
	 */
	const PREFIX = TextFormat::BLUE . "Azyre " . TextFormat::DARK_GRAY . "» " . TextFormat::RESET;

	/**
	 * Safely writes content to a file atomically to prevent partial/corrupted writes.
	 *
	 * @param string $filePath
	 * @param string $content
	 *
	 * @return bool
	 */
	public static function safeWrite($filePath, $content){
		$dir = dirname($filePath);
		if(!is_dir($dir)){
			@mkdir($dir, 0777, true);
		}

		$tmp = $filePath . "." . bin2hex(random_bytes(4)) . ".tmp";
		if(@file_put_contents($tmp, $content, LOCK_EX) === false){
			return @file_put_contents($filePath, $content, LOCK_EX) !== false;
		}

		if(DIRECTORY_SEPARATOR === '\\' and file_exists($filePath)){
			@unlink($filePath);
		}

		if(@rename($tmp, $filePath)){
			return true;
		}

		$fallback = @file_put_contents($filePath, $content, LOCK_EX) !== false;
		@unlink($tmp);
		return $fallback;
	}

	/**
	 * Prepends the standard plugin prefix to a message.
	 *
	 * @param string $message
	 *
	 * @return string
	 */
	public static function prefix($message){
		return self::PREFIX . $message;
	}
}

<?php

/**
 *  _  ___             ____  _
 * | |/ (_)_ __   __ _|  _ \| |__  _ __ _ __ ___
 * | ' /| | '_ \ / _` | | | | '_ \| '__| '_ ` _ \
 * | . \| | | | | (_| | |_| | |_) | |  | | | | | |
 * |_|\_\_|_| |_|\__, |____/|_.__/|_|  |_| |_| |_|
 *               |___/
 * - GitHub: https://github.com/KingDbrm
 * 
 */
declare(strict_types=1);

namespace pocketmine\item;

use enchantment\glow\EnchantmentGlow;

use ErrorException;
use pocketmine\block\{VanillaBlocks, Block};

use pocketmine\data\bedrock\EnchantmentIdMap;
use pocketmine\data\SavedDataLoadingException;

use pocketmine\item\enchantment\EnchantmentInstance;
use pocketmine\item\enchantment\StringToEnchantmentParser;
use pocketmine\item\VanillaItems;
use pocketmine\item\Item;
use pocketmine\item\ItemTypeIds;
use pocketmine\item\ItemIdentifier;
use pocketmine\item\LegacyStringToItemParser;
use pocketmine\item\LegacyStringToItemParserException;
use pocketmine\item\StringToItemParser;

use pocketmine\world\format\io\GlobalItemDataHandlers;

use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\LittleEndianNbtSerializer;
use pocketmine\nbt\TreeRoot;

use function count;
use function explode;
use function is_array;
use function is_int;
use function is_numeric;
use function is_string;

class ItemFactory {

	public static function buildItem(int $id, int $meta = 0, int $count = 1, ?CompoundTag $tag = null): ?Item {
		try {
			$itemDataStack = GlobalItemDataHandlers::getUpgrader()->upgradeItemTypeDataInt($id, $meta, $count, $tag);
			$item = GlobalItemDataHandlers::getDeserializer()->deserializeStack($itemDataStack);
		} catch (SavedDataLoadingException $e){
			$item = null;
		}
		return $item;
	}

	public static function get(string|int $id, int $meta = 0, int $count = 1, ?CompoundTag $tag = null): Item {
		$item = null;
		if (is_string($id)){
			if (str_contains($id, ":") and !str_contains($id, "minecraft")){
				[$id, $meta] = explode(":", $id, 2);
				if (is_int($meta)){
					$id = $id . ":" . $meta;
				}
			}
			try {
				$item = StringToItemParser::getInstance()->parse((string)$id) ?? LegacyStringToItemParser::getInstance()->parse((string) $id . ":" . (string) $meta);
			} catch (LegacyStringToItemParserException) {
				if (is_numeric($id)){
					$item = self::buildItem($id, $meta, $count, $tag);
				} else {
					$item = null;
				}
			}
		} else {
			$item = self::buildItem($id, $meta, $count, $tag);
		}

		if ($item === null) {
			$item = VanillaItems::LEATHER();
		}
		$item->setCount($count);
		return $item;
	}

	public static function fromString(string $string): ?Item {
		$item = null;
		try {
			$item = StringToItemParser::getInstance()->parse($string) ?? LegacyStringToItemParser::getInstance()->parse($string);
		} catch (LegacyStringToItemParserException) {
			$item = VanillaBlocks::AIR();
		}

		if ($item instanceof Item) {
			return self::processItem($item);
		}
		return null;
	}

	public static function processItem(Item $item): Item {
		return $item;
	}

	/**
	 * get a custom item!
	 * @param int|string|\pocketmine\item\Item|\pocketmine\block\Block $item
	 * @param array|null $lore
	 * @param array $tags
	 * @param bool $enchant
	 * @param bool $changeName
	 * @return int|Item|string
	 */
	public static function applyTags(int|string|Item|Block $item, array|null $lore = [], array $tags = ['action' => 'noAction'], bool $enchant = false, bool $changeName = true): Item {
		if (is_string($item) || is_int($item)) {
			$item = self::get($item);
		} else if ($item instanceof Block) {
			$item = $item->asItem();
		}

		if ($changeName) {
			$item->setCustomName('§a');
		}

		if ($changeName && !empty($lore)) {
			$item->setCustomName('§r' . $lore[0]);
			$lore[0] = ' ';
		}

		if (is_array($lore) && count($lore) > 0) {
			foreach ($lore as $id => $name) {
				$lore[$id] = '§r' . $name;
			}
			$item->setLore($lore);
		}

		$tag = $item->getNamedTag();
		foreach ($tags as $name => $value) {
			if (is_string($value)) {
				$tag->setString($name, $value);
			} elseif (is_numeric($value)) {
				$tag->setInt($name, $value);
			}
		}
		$item->setNamedTag($tag);
		if ($enchant) {
			EnchantmentGlow::addGlow($item);
		}
		return $item;
	}

	/**
	 * Returns an array of item stack properties that can be serialized to json.
	 *
	 * @return mixed[]
	 * @phpstan-return array{id: int, count?: int, nbt_b64?: string}
	 */
	public static function jsonSerialize(Item $item) : array{
        $data = [
			"id" => StringToItemParser::getInstance()->lookupAliases($item)[0]
		];
		if($item->getCount() !== 1){
			$data["count"] = $item->getCount();
		}
		if($item->hasNamedTag()){
			$data["nbt_b64"] = base64_encode((new LittleEndianNbtSerializer())->write(new TreeRoot($item->getNamedTag())));
		}
		if ($item->hasCustomName()){
			$data["custom-name"] = $item->getCustomName();
		}
		if ($item->hasEnchantments()){
			$enchants = $item->getEnchantments();
			foreach ($enchants as $enchantment){
				$id = EnchantmentIdMap::getInstance()->toId($enchantment->getType());
				if ($id !== null) {
					$data["enchants"][$id] = $enchantment->getLevel();
				}
			}
		}
		return $data;
	}

	public static function jsonDeserialize(array $data): Item {
		if (empty($data)){
			throw new ErrorException("Invalid item data");
		}
		$count = 1;
		if (isset($data["count"])){
			$count = $data["count"];
		}
		$meta = 0;
		if (isset($data["meta"])){
			$meta = $data["meta"];
		}
		$item = self::get($data["id"], $meta, $count);

		//Backwards compatibility
		$nbt = "";
		if(isset($data["nbt"])){
			$nbt = $data["nbt"];
		}elseif(isset($data["nbt_hex"])){
			$nbt = hex2bin($data["nbt_hex"]);
		}elseif(isset($data["nbt_b64"])){
			$nbt = base64_decode($data["nbt_b64"], true);
		}

		if (isset($data["custom-name"])){
			$item->setCustomName($data["custom-name"]);
		}
		
		$compound = $nbt !== "" ? (new LittleEndianNbtSerializer())->read($nbt)->mustGetCompoundTag() : null;
		if ($compound !== null) $item->setNamedTag($compound);

		if (isset($data['enchants']))
		{
			$enchantments = array();
			foreach ($data['enchants'] as $enchantmentId => $level)
			{
				$id = $enchantmentId;
				$level = (int) $level;
				$enchant = self::getEnchantment($id, $level);
				if ($enchant !== null) {
					$item->addEnchantment($enchant);
				}
			}
		}
		return $item;
	}

	public static function getEnchantment(string|int $id, int $level) : ? EnchantmentInstance {
		if (is_string($id)) {
			$enchant = StringToEnchantmentParser::getInstance()->parse($id);
			if ($enchant !== null) {
				return new EnchantmentInstance($enchant, $level);
			}
		} else {
			$enchant = EnchantmentIdMap::getInstance()->fromId($id);
			if ($enchant !== null) {
				return new EnchantmentInstance($enchant, $level);
			}
		}
		return null;
	}
}

<?php

/**
 *
 *  ____                           _   _  ___
 * |  _ \ _ __ ___  ___  ___ _ __ | |_| |/ (_)_ __ ___
 * | |_) | '__/ _ \/ __|/ _ \ '_ \| __| ' /| | '_ ` _ \
 * |  __/| | |  __/\__ \  __/ | | | |_| . \| | | | | | |
 * |_|   |_|  \___||___/\___|_| |_|\__|_|\_\_|_| |_| |_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the MIT License. see <https://opensource.org/licenses/MIT>.
 *
 * @author       PresentKim (debe3721@gmail.com)
 * @link         https://github.com/PresentKim
 * @license      https://opensource.org/licenses/MIT MIT License
 *
 *   (\ /)
 *  ( . .) ♥
 *  c(")(")
 *
 * @noinspection PhpUnused
 */


declare(strict_types=1);

namespace kim\present\configreader;

use kim\present\utils\itemserialize\SnbtItemSerializer;
use pocketmine\data\SavedDataLoadingException;
use pocketmine\item\Item;
use pocketmine\item\LegacyStringToItemParser;
use pocketmine\item\LegacyStringToItemParserException;
use pocketmine\item\StringToItemParser;
use pocketmine\utils\Config;

/**
 * Reads typed values from plugin config data and validates them.
 *
 * A missing value silently falls back to the given default. A value of the wrong type falls back to the default,
 * and a value out of range is clamped into the range, each with a warning that names the full key of the value.
 * Sections made with {@see ConfigReader::section()} share the warnings of the reader they come from, so the
 * warnings of a whole config can be logged at once with {@see ConfigReader::logWarnings()}.
 */
final class ConfigReader{

    public const int TICKS_PER_SECOND = 20;

    /**
     * @param array<array-key, mixed>   $data
     * @param \ArrayObject<int, string> $warnings
     */
    private function __construct(
        private readonly array $data,
        private readonly string $path,
        private readonly \ArrayObject $warnings
    ){}

    /** Creates a reader of all the values of the given config. */
    public static function fromConfig(Config $config) : self{
        return self::fromArray($config->getAll());
    }

    /**
     * Creates a reader of the given data.
     *
     * @param array<array-key, mixed> $data
     * @param string                  $path the key of the data, prepended to the keys in warnings
     */
    public static function fromArray(array $data, string $path = "") : self{
        return new self($data, $path, new \ArrayObject());
    }

    /**
     * Converts the given seconds to ticks, rounding up so that a positive time never becomes 0 ticks.
     *
     * @throws \InvalidArgumentException if the seconds is not a finite number
     */
    public static function secondsToTicks(float $seconds) : int{
        if(!is_finite($seconds)){
            throw new \InvalidArgumentException("Seconds must be a finite number");
        }
        // Round off the float error first, so 0.15 seconds is 3 ticks and not 4
        $ticks = ceil(round($seconds * self::TICKS_PER_SECOND, 6));
        if($ticks >= PHP_INT_MAX || $ticks <= PHP_INT_MIN){
            throw new \InvalidArgumentException("Seconds $seconds is too large to be converted to ticks");
        }
        return (int) $ticks;
    }

    /**
     * Parses an item from its name, like "torch" or "minecraft:torch", a legacy "id:meta" name,
     * or an SNBT compound of {@see SnbtItemSerializer}, like `{Name:"minecraft:diamond_sword",Count:1b}`,
     * which keeps the count, custom name, lore and enchantments of the item.
     *
     * @return Item|null null if no item has the name, or the SNBT is not a valid item
     */
    public static function parseItem(string $name) : ?Item{
        $name = trim($name);
        if($name === ""){
            return null;
        }
        if(str_starts_with($name, "{")){
            try{
                return SnbtItemSerializer::deserialize($name);
            }catch(SavedDataLoadingException){
                return null;
            }
        }
        try{
            return StringToItemParser::getInstance()->parse($name) ?? LegacyStringToItemParser::getInstance()->parse($name);
        }catch(LegacyStringToItemParserException){
            return null;
        }
    }

    /** Returns the key of this reader in the whole config, "" for the root. */
    public function getPath() : string{
        return $this->path;
    }

    /** Returns the full key of the given key of this reader, like "command.name". */
    public function getFullKey(string $key) : string{
        return $this->path === "" ? $key : $this->path . "." . $key;
    }

    /** Returns whether the given key has a value that is not null. */
    public function has(string $key) : bool{
        return isset($this->data[$key]);
    }

    /** Returns the raw value of the given key, null if it has none. */
    public function get(string $key) : mixed{
        return $this->data[$key] ?? null;
    }

    /**
     * Returns the keys of this reader, in the order of the config.
     *
     * @return list<string>
     */
    public function getKeys() : array{
        return array_map(strval(...), array_keys($this->data));
    }

    /**
     * Returns all the raw values of this reader.
     *
     * @return array<array-key, mixed>
     */
    public function getAll() : array{
        return $this->data;
    }

    /**
     * Returns a reader of the section (map) of the given key, sharing the warnings of this reader.
     * A missing section is empty, and a value that is not a section is empty with a warning.
     */
    public function section(string $key) : self{
        $value = $this->get($key);
        if($value !== null && !is_array($value)){
            $this->warn($key, "must be a section of keys and values, ignoring it");
        }
        return new self(is_array($value) ? $value : [], $this->getFullKey($key), $this->warnings);
    }

    /**
     * Reads an integer. Numeric strings and floats without a fraction are accepted.
     *
     * @param int|null $min the smallest allowed value, smaller values are clamped to it
     * @param int|null $max the largest allowed value, larger values are clamped to it
     */
    public function int(string $key, int $default, ?int $min = null, ?int $max = null) : int{
        $value = $this->get($key);
        if($value === null){
            return $default;
        }
        if(is_string($value) && is_numeric($value)){
            $value = $value + 0;
        }
        if(is_float($value) && is_finite($value) && floor($value) === $value && abs($value) < PHP_INT_MAX){
            $value = (int) $value;
        }
        if(!is_int($value)){
            $this->warn($key, "must be an integer, using the default value ($default)");
            return $default;
        }
        return $this->clamp($key, $value, $min, $max);
    }

    /**
     * Reads a finite number. Integers and numeric strings are accepted.
     *
     * @param float|null $min the smallest allowed value, smaller values are clamped to it
     * @param float|null $max the largest allowed value, larger values are clamped to it
     */
    public function float(string $key, float $default, ?float $min = null, ?float $max = null) : float{
        $value = $this->get($key);
        if($value === null){
            return $default;
        }
        if(!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric($value))){
            $this->warn($key, "must be a number, using the default value ($default)");
            return $default;
        }
        $value = (float) $value;
        if(!is_finite($value)){
            $this->warn($key, "must be a finite number, using the default value ($default)");
            return $default;
        }
        return $this->clamp($key, $value, $min, $max);
    }

    /**
     * Reads a time in seconds and converts it to ticks with {@see ConfigReader::secondsToTicks()}.
     *
     * @param float    $defaultSeconds the default time in seconds
     * @param int      $min            the smallest allowed ticks, smaller values are clamped to it
     * @param int|null $max            the largest allowed ticks, larger values are clamped to it
     */
    public function ticks(string $key, float $defaultSeconds, int $min = 0, ?int $max = null) : int{
        $seconds = $this->float($key, $defaultSeconds);
        try{
            $ticks = self::secondsToTicks($seconds);
        }catch(\InvalidArgumentException){
            $this->warn($key, "is too large, using the default value ($defaultSeconds)");
            $ticks = self::secondsToTicks($defaultSeconds);
        }
        if($ticks < $min){
            $this->warn($key, "must be at least " . ($min / self::TICKS_PER_SECOND) . " seconds, using it");
            return $min;
        }
        if($max !== null && $ticks > $max){
            $this->warn($key, "must be at most " . ($max / self::TICKS_PER_SECOND) . " seconds, using it");
            return $max;
        }
        return $ticks;
    }

    /** Reads a boolean. The strings "true", "false", "yes", "no", "on" and "off" are accepted. */
    public function bool(string $key, bool $default) : bool{
        $value = $this->get($key);
        if($value === null || is_bool($value)){
            return $value ?? $default;
        }
        $parsed = is_string($value) ? match(strtolower(trim($value))){
            "true", "yes", "on" => true,
            "false", "no", "off" => false,
            default => null
        } : null;
        if($parsed === null){
            $this->warn($key, "must be true or false, using the default value (" . ($default ? "true" : "false") . ")");
            return $default;
        }
        return $parsed;
    }

    /**
     * Reads a string. Integers and floats are accepted as their string form.
     *
     * @param bool $allowEmpty whether an empty (or whitespace only) string is accepted
     */
    public function string(string $key, string $default, bool $allowEmpty = false) : string{
        $value = $this->get($key);
        if($value === null){
            return $default;
        }
        if(is_int($value) || is_float($value)){
            $value = (string) $value;
        }
        if(!is_string($value)){
            $this->warn($key, "must be a string, using the default value \"$default\"");
            return $default;
        }
        if(!$allowEmpty && trim($value) === ""){
            $this->warn($key, "must not be empty, using the default value \"$default\"");
            return $default;
        }
        return $value;
    }

    /**
     * Reads one of the given choices, ignoring case. Returns the choice as written in the choices.
     *
     * @param non-empty-list<string> $choices
     */
    public function choice(string $key, array $choices, string $default) : string{
        $value = $this->string($key, $default);
        foreach($choices as $choice){
            if(strcasecmp($choice, $value) === 0){
                return $choice;
            }
        }
        $this->warn($key, "must be one of " . implode(", ", $choices) . ", using the default value \"$default\"");
        return $default;
    }

    /**
     * Reads a list of strings. Integers and floats are accepted as their string form, and other entries are skipped
     * with a warning. A single string is accepted as a list of it.
     *
     * @param list<string> $default
     *
     * @return list<string>
     */
    public function stringList(string $key, array $default = [], bool $allowEmpty = false) : array{
        $value = $this->get($key);
        if($value === null){
            return $default;
        }
        if(is_string($value)){
            $value = [$value];
        }
        if(!is_array($value)){
            $this->warn($key, "must be a list of strings, using the default value");
            return $default;
        }
        $list = [];
        foreach($value as $index => $entry){
            if(is_int($entry) || is_float($entry)){
                $entry = (string) $entry;
            }
            if(!is_string($entry) || (!$allowEmpty && trim($entry) === "")){
                $this->warn($key, "has an invalid entry at $index, skipping it");
                continue;
            }
            $list[] = $entry;
        }
        return $list;
    }

    /**
     * Reads an item from its name with {@see ConfigReader::parseItem()}.
     *
     * @return Item|null the default if the value is missing or not an item name
     */
    public function item(string $key, ?Item $default = null) : ?Item{
        $value = $this->get($key);
        if($value === null){
            return $default;
        }
        $item = is_string($value) ? self::parseItem($value) : null;
        if($item === null){
            $this->warn($key, "is not a valid item name, using the default value");
            return $default;
        }
        return $item;
    }

    /**
     * Reads a list of items from their names. Invalid names are skipped with a warning.
     *
     * @return list<Item>
     */
    public function itemList(string $key) : array{
        $items = [];
        foreach($this->stringList($key) as $name){
            $item = self::parseItem($name);
            if($item === null){
                $this->warn($key, "has an invalid item name \"$name\", skipping it");
                continue;
            }
            $items[] = $item;
        }
        return $items;
    }

    /**
     * Adds a warning about the value of the given key, for validation the reader does not do itself.
     *
     * @param string $message the message after the key, like "must be an even number"
     */
    public function warn(string $key, string $message) : void{
        $this->warnings[] = "'" . $this->getFullKey($key) . "' " . $message;
    }

    /**
     * Returns the warnings about the values read so far, including those of the sections.
     *
     * @return list<string>
     */
    public function getWarnings() : array{
        return array_values($this->warnings->getArrayCopy());
    }

    /** Logs the warnings about the values read so far as warnings of the given logger, then clears them. */
    public function logWarnings(\Logger $logger) : void{
        foreach($this->warnings as $warning){
            $logger->warning($warning);
        }
        $this->warnings->exchangeArray([]);
    }

    /**
     * @template T of int|float
     * @phpstan-param T      $value
     * @phpstan-param T|null $min
     * @phpstan-param T|null $max
     * @phpstan-return T
     */
    private function clamp(string $key, int|float $value, int|float|null $min, int|float|null $max) : int|float{
        if($min !== null && $value < $min){
            $this->warn($key, "must be at least $min, using $min");
            return $min;
        }
        if($max !== null && $value > $max){
            $this->warn($key, "must be at most $max, using $max");
            return $max;
        }
        return $value;
    }
}

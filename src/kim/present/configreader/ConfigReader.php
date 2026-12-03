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
use pocketmine\plugin\PluginBase;
use pocketmine\utils\Config;

/**
 * Reads typed values from plugin config data and validates them.
 *
 * A missing value silently falls back to the given default. A value of the wrong type falls back to the default,
 * and a value out of range is clamped into the range, each with a warning that names the full key of the value.
 * Sections made with {@see ConfigReader::section()} share the warnings of the reader they come from, so the
 * warnings of a whole config can be logged at once with {@see ConfigReader::logWarnings()}.
 *
 * A reader made with {@see ConfigReader::fromPlugin()} or {@see ConfigReader::withEnv()} reads environment variables
 * before the config, like the relaxed binding of Spring Boot: the value of "command.max-count" of a plugin named
 * "ChunkLoader" is read from CHUNKLOADER_COMMAND_MAXCOUNT first, so servers that share a config (like Docker
 * containers of a scale-out) can change a value without changing the file.
 * A section that many plugins share, like the database of libdb, can also read variables of a shared prefix with
 * {@see ConfigReader::withSharedEnv()}, and {@see ConfigReader::resolve()} returns it as an array for the library.
 * A variable ending in "_FILE" is read from the file it names, like Docker secrets.
 */
final class ConfigReader{

    public const int TICKS_PER_SECOND = 20;

    public const string FILE_SUFFIX = "_FILE";

    /**
     * @param array<array-key, mixed>              $data
     * @param \ArrayObject<int, string>            $warnings
     * @param string|null                          $envPrefix    the variable prefix of this plugin, null for none
     * @param string|null                          $sharedPrefix the shared variable prefix, null for none
     * @param string                               $sharedRoot   the path that keys of shared variables are relative to
     * @param array<string, string>|null           $env          the variables, null to read them with getenv()
     * @param \ArrayObject<string, string|null>|null $files      the contents of "_FILE" variables read so far
     */
    private function __construct(
        private readonly array $data,
        private readonly string $path,
        private readonly \ArrayObject $warnings,
        private readonly ?string $envPrefix = null,
        private readonly ?string $sharedPrefix = null,
        private readonly string $sharedRoot = "",
        private readonly ?array $env = null,
        private readonly ?\ArrayObject $files = null
    ){}

    /** Creates a reader of all the values of the given config. */
    public static function fromConfig(Config $config) : self{
        return self::fromArray($config->getAll());
    }

    /**
     * Creates a reader of the config of the given plugin, which reads environment variables named after the plugin
     * before the config, like CHUNKLOADER_UPDATEDELAY for "update-delay" of ChunkLoader. See {@see ConfigReader::withEnv()}.
     *
     * @param string|null $envPrefix the environment variable prefix, null for the name of the plugin
     */
    public static function fromPlugin(PluginBase $plugin, ?string $envPrefix = null) : self{
        return self::fromConfig($plugin->getConfig())->withEnv($envPrefix ?? $plugin->getName());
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

    /**
     * Returns a reader of the same values that reads environment variables before them, sharing the warnings.
     *
     * The variable of a key is the prefix and the full key joined with "_" and converted with
     * {@see ConfigReader::toEnvName()}, so "command.max-count" with prefix "ChunkLoader" is CHUNKLOADER_COMMAND_MAXCOUNT.
     * Values of lists are separated with commas, or a JSON array when an entry has a comma (like SNBT items).
     *
     * @param string                     $prefix the prefix of the variables, like the name of the plugin, so the
     *                                           variables of plugins (and the system, like PATH) never collide
     * @param array<string, string>|null $env    the variables, null to read them with getenv() (for tests)
     *
     * @throws \InvalidArgumentException if the prefix is empty
     */
    public function withEnv(string $prefix, ?array $env = null) : self{
        $prefix = self::toEnvName($prefix);
        if($prefix === ""){
            throw new \InvalidArgumentException("Environment variable prefix must not be empty");
        }
        return new self($this->data, $this->path, $this->warnings, $prefix, $this->sharedPrefix, $this->sharedRoot, $env ?? $this->env, new \ArrayObject());
    }

    /**
     * Returns a reader of the same values that also reads variables of a prefix shared by many plugins, after the
     * variables of the plugin and before the config, sharing the warnings.
     *
     * The keys of shared variables are relative to this reader, so a section that many plugins have, like the
     * database of libdb, is configured once for all of them:
     * `$reader->section("database")->withSharedEnv("LIBDB")` reads "mysql.host" from CHUNKLOADER_DATABASE_MYSQL_HOST,
     * then LIBDB_MYSQL_HOST, then the config.
     *
     * @param string                     $prefix the shared prefix, like the name of the library
     * @param array<string, string>|null $env    the variables, null to keep those of this reader (for tests)
     *
     * @throws \InvalidArgumentException if the prefix is empty
     */
    public function withSharedEnv(string $prefix, ?array $env = null) : self{
        $prefix = self::toEnvName($prefix);
        if($prefix === ""){
            throw new \InvalidArgumentException("Environment variable prefix must not be empty");
        }
        return new self($this->data, $this->path, $this->warnings, $this->envPrefix, $prefix, $this->path, $env ?? $this->env, new \ArrayObject());
    }

    /**
     * Converts a key to the form of an environment variable name, like Spring Boot: "." and other characters that are
     * not letters, digits or "_" become "_", "-" is removed, and letters are uppercased.
     * "command.max-count" becomes "COMMAND_MAXCOUNT".
     */
    public static function toEnvName(string $key) : string{
        return strtoupper((string) preg_replace('/[^A-Za-z0-9_]/', "_", str_replace("-", "", $key)));
    }

    /**
     * Returns the name of the plugin environment variable of the given key, null if this reader does not read the
     * environment of the plugin. See {@see ConfigReader::getEnvNames()} for all the variables a key is read from.
     */
    public function getEnvName(string $key) : ?string{
        return $this->envPrefix === null ? null : $this->envPrefix . "_" . self::toEnvName($this->getFullKey($key));
    }

    /**
     * Returns the names of the environment variables of the given key, in the order they are read: the plugin
     * variable, then the shared variable. Each is also read from the file named by the variable with "_FILE".
     *
     * @return list<string>
     */
    public function getEnvNames(string $key) : array{
        $names = [];
        $name = $this->getEnvName($key);
        if($name !== null){
            $names[] = $name;
        }
        if($this->sharedPrefix !== null){
            $fullKey = $this->getFullKey($key);
            $relative = $this->sharedRoot === "" ? $fullKey : substr($fullKey, strlen($this->sharedRoot) + 1);
            $names[] = $this->sharedPrefix . "_" . self::toEnvName($relative);
        }
        return $names;
    }

    /** Returns the key of this reader in the whole config, "" for the root. */
    public function getPath() : string{
        return $this->path;
    }

    /** Returns the full key of the given key of this reader, like "command.name". */
    public function getFullKey(string $key) : string{
        return $this->path === "" ? $key : $this->path . "." . $key;
    }

    /** Returns whether the given key has a value that is not null, in the environment or the config. */
    public function has(string $key) : bool{
        return $this->getEnv($key) !== null || isset($this->data[$key]);
    }

    /** Returns the raw value of the given key, from the environment first, null if it has none. */
    public function get(string $key) : mixed{
        return $this->getEnv($key) ?? $this->data[$key] ?? null;
    }

    /**
     * Returns the value of the environment variable of the given key, null if it is not set or this reader does not
     * read the environment.
     */
    public function getEnv(string $key) : ?string{
        return $this->findEnv($key)[1] ?? null;
    }

    /**
     * Returns the name of the variable the given key is read from, with "_FILE" if it is read from a file, and
     * its value, null if no variable of the key is set.
     *
     * @return array{string, string}|null
     */
    private function findEnv(string $key) : ?array{
        foreach($this->getEnvNames($key) as $name){
            $value = $this->readEnv($name);
            if($value !== null){
                return [$name, $value];
            }
            $file = $this->readEnv($name . self::FILE_SUFFIX);
            if($file !== null){
                $value = $this->readEnvFile($name . self::FILE_SUFFIX, $file);
                if($value !== null){
                    return [$name . self::FILE_SUFFIX, $value];
                }
            }
        }
        return null;
    }

    private function readEnv(string $name) : ?string{
        if($this->env !== null){
            return $this->env[$name] ?? null;
        }
        $value = getenv($name);
        return is_string($value) ? $value : null;
    }

    /**
     * Reads the file of a "_FILE" variable without its trailing line break, once per reader. A file that cannot
     * be read is warned about once and ignored.
     */
    private function readEnvFile(string $name, string $file) : ?string{
        if($this->files !== null && $this->files->offsetExists($name)){
            return $this->files[$name];
        }
        $content = is_file($file) ? @file_get_contents($file) : false;
        if($content === false){
            $this->warnings[] = "Environment variable $name names a file that cannot be read ($file), ignoring it";
            $content = null;
        }else{
            $content = rtrim($content, "\r\n");
        }
        if($this->files !== null){
            $this->files[$name] = $content;
        }
        return $content;
    }

    /**
     * Returns the keys of this reader, in the order of the config. Environment variables do not add keys.
     *
     * @return list<string>
     */
    public function getKeys() : array{
        return array_map(strval(...), array_keys($this->data));
    }

    /**
     * Returns all the raw values of the config of this reader, without the environment variables.
     *
     * @return array<array-key, mixed>
     */
    public function getAll() : array{
        return $this->data;
    }

    /**
     * Returns a reader of the section (map) of the given key, sharing the warnings of this reader.
     * A missing section is empty, and a value that is not a section is empty with a warning.
     * The section reads the environment if this reader does, but a section itself is never read from it.
     */
    public function section(string $key) : self{
        $value = $this->data[$key] ?? null;
        if($value !== null && !is_array($value)){
            $this->warn($key, "must be a section of keys and values, ignoring it");
        }
        return new self(is_array($value) ? $value : [], $this->getFullKey($key), $this->warnings, $this->envPrefix, $this->sharedPrefix, $this->sharedRoot, $this->env, $this->files);
    }

    /**
     * Returns the values of this reader with the environment variables applied, for a library that takes a config
     * section as an array, like `Database::create($plugin, $reader->section("database")->resolve())`.
     *
     * A variable is converted to the type of the value in the config (int, float, bool, string, or a list of
     * strings), so a strict library gets 3306 and not "3306". A variable that cannot be converted keeps the value of
     * the config, with a warning. Sections are resolved too, and other values are kept as they are.
     *
     * @return array<array-key, mixed>
     */
    public function resolve() : array{
        $resolved = [];
        foreach($this->data as $index => $value){
            $key = (string) $index;
            $list = is_array($value) ? self::toStringList($value) : null;
            $resolved[$index] = match(true){
                $list !== null => $this->stringList($key, $list, allowEmpty: true),
                is_array($value) => $this->section($key)->resolve(),
                is_int($value) => $this->int($key, $value),
                is_float($value) => $this->float($key, $value),
                is_bool($value) => $this->bool($key, $value),
                is_string($value), $value === null => $this->getEnv($key) ?? $value,
                default => $value
            };
        }
        return $resolved;
    }

    /**
     * Returns the given list of strings and numbers as strings, null if it is not such a list (or it is a map).
     *
     * @param array<array-key, mixed> $value
     *
     * @return list<string>|null
     */
    private static function toStringList(array $value) : ?array{
        if(!array_is_list($value)){
            return null;
        }
        $list = [];
        foreach($value as $entry){
            if(!is_string($entry) && !is_int($entry) && !is_float($entry)){
                return null;
            }
            $list[] = (string) $entry;
        }
        return $list;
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
     * An environment variable is a list separated with commas ("a, b"), or a JSON array (`["a", "b"]`).
     *
     * @param list<string> $default
     *
     * @return list<string>
     */
    public function stringList(string $key, array $default = [], bool $allowEmpty = false) : array{
        $env = $this->getEnv($key);
        $value = $env !== null ? $this->parseEnvList($key, $env) : ($this->data[$key] ?? null);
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
        $env = $this->findEnv($key);
        $source = $env !== null ? " (environment variable " . $env[0] . ")" : "";
        $this->warnings[] = "'" . $this->getFullKey($key) . "'" . $source . " " . $message;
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
     * Parses a list from an environment variable: a JSON array if it starts with "[", otherwise separated with commas.
     *
     * @return array<array-key, mixed>|null null if the JSON is not an array, with a warning
     */
    private function parseEnvList(string $key, string $value) : ?array{
        $value = trim($value);
        if(str_starts_with($value, "[")){
            $list = json_decode($value, true);
            if(!is_array($list)){
                $this->warn($key, "must be a JSON array or values separated with commas, using the default value");
                return null;
            }
            return $list;
        }
        return $value === "" ? [] : array_map(trim(...), explode(",", $value));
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

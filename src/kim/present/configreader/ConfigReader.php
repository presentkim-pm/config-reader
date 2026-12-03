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
 * The variables applied are logged with the warnings by {@see ConfigReader::logWarnings()}, without their values.
 */
final class ConfigReader{

    public const int TICKS_PER_SECOND = 20;

    public const string FILE_SUFFIX = "_FILE";

    /**
     * @param array<array-key, mixed>   $data
     * @param \ArrayObject<int, string> $warnings
     * @param EnvContext|null           $env the environment variables to read, null to not read them
     */
    private function __construct(
        private readonly array $data,
        private readonly string $path,
        private readonly \ArrayObject $warnings,
        private readonly ?EnvContext $env = null
    ){}

    /** Creates a reader of all the values of the given config. */
    public static function fromConfig(Config $config) : self{
        return self::fromArray($config->getAll());
    }

    /**
     * Creates a reader of the config of the given plugin, which reads environment variables named after the plugin
     * before the config, like CHUNKLOADER_UPDATEDELAY for "update-delay" of ChunkLoader. See {@see ConfigReader::withEnv()}.
     * If the name of the plugin cannot be a prefix (it has no letter or digit), the environment is not read.
     *
     * @param string|null $envPrefix the environment variable prefix, null for the name of the plugin
     */
    public static function fromPlugin(PluginBase $plugin, ?string $envPrefix = null) : self{
        $reader = self::fromConfig($plugin->getConfig());
        if($envPrefix === null && !self::isValidPrefix($plugin->getName())){
            return $reader;
        }
        return $reader->withEnv($envPrefix ?? $plugin->getName());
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
     * Values of lists are separated with commas, or a JSON array when an entry has a comma (like SNBT items or SQL).
     * Keys with characters other than ASCII cannot be read from the environment, since their names would collide.
     *
     * @param string                     $prefix the prefix of the variables, like the name of the plugin, so the
     *                                           variables of plugins (and the system, like PATH) never collide
     * @param array<string, string>|null $env    the variables (for tests), null to keep those of this reader, which
     *                                           are read with getenv() unless given before
     *
     * @throws \InvalidArgumentException if the prefix has no letter or digit, or characters other than ASCII
     */
    public function withEnv(string $prefix, ?array $env = null) : self{
        return new self($this->data, $this->path, $this->warnings, ($this->env ?? EnvContext::create(null))->withPrefix(self::toPrefix($prefix), $env));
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
     * @param array<string, string>|null $env    the variables (for tests), null to keep those of this reader
     *
     * @throws \InvalidArgumentException if this reader is the root of the config, whose keys are not those of a shared
     *                                   section, or the prefix has no letter or digit, or characters other than ASCII
     */
    public function withSharedEnv(string $prefix, ?array $env = null) : self{
        if($this->path === ""){
            throw new \InvalidArgumentException("Shared environment variables must be read by a section, like \$reader->section(\"database\")->withSharedEnv(...)");
        }
        return new self($this->data, $this->path, $this->warnings, ($this->env ?? EnvContext::create(null))->withShared(self::toPrefix($prefix), $this->path, $env));
    }

    /**
     * Converts a key to the form of an environment variable name, like Spring Boot: "." and other characters that are
     * not letters, digits or "_" become "_", "-" is removed, and letters are uppercased.
     * "command.max-count" becomes "COMMAND_MAXCOUNT".
     */
    public static function toEnvName(string $key) : string{
        return strtoupper((string) preg_replace('/[^A-Za-z0-9_]/', "_", str_replace("-", "", $key)));
    }

    private static function isValidPrefix(string $prefix) : bool{
        return preg_match('/^[\x20-\x7e]*[A-Za-z0-9][\x20-\x7e]*$/', $prefix) === 1;
    }

    /** @throws \InvalidArgumentException */
    private static function toPrefix(string $prefix) : string{
        if(!self::isValidPrefix($prefix)){
            throw new \InvalidArgumentException("Environment variable prefix \"$prefix\" must have a letter or digit, and only ASCII characters");
        }
        return self::toEnvName($prefix);
    }

    /** Returns the given key as a part of a variable name, null if it cannot be read from the environment. */
    private static function toEnvKey(string $key) : ?string{
        if($key === "" || preg_match('/^[\x20-\x7e]+$/', $key) !== 1){
            return null;
        }
        foreach(explode(".", $key) as $part){
            if(preg_match('/[A-Za-z0-9]/', $part) !== 1){
                return null;
            }
        }
        return self::toEnvName($key);
    }

    /**
     * Returns the name of the plugin environment variable of the given key, null if this reader does not read the
     * environment of the plugin. See {@see ConfigReader::getEnvNames()} for all the variables a key is read from.
     */
    public function getEnvName(string $key) : ?string{
        $envKey = self::toEnvKey($this->getFullKey($key));
        return $this->env?->prefix === null || $envKey === null ? null : $this->env->prefix . "_" . $envKey;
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
        if($this->env?->sharedPrefix !== null){
            $fullKey = $this->getFullKey($key);
            $envKey = self::toEnvKey(substr($fullKey, strlen($this->env->sharedRoot) + 1));
            if($envKey !== null){
                $names[] = $this->env->sharedPrefix . "_" . $envKey;
            }
        }
        return $names;
    }

    /**
     * Returns the environment variables applied so far, by the full key they set, like
     * `["database.mysql.host" => "LIBDB_MYSQL_HOST"]`.
     *
     * @return array<string, string>
     */
    public function getAppliedEnv() : array{
        return $this->env?->applied->getArrayCopy() ?? [];
    }

    /** Returns the key of this reader in the whole config, "" for the root. */
    public function getPath() : string{
        return $this->path;
    }

    /** Returns the full key of the given key of this reader, like "command.name". */
    public function getFullKey(string $key) : string{
        return $this->path === "" ? $key : $this->path . "." . $key;
    }

    /**
     * Returns whether the given key has a value that is not null, in the environment or the config.
     * A section is never read from the environment.
     */
    public function has(string $key) : bool{
        return isset($this->data[$key]) || $this->getEnv($key) !== null;
    }

    /** Returns the raw value of the given key, from the environment first unless it is a section, null if it has none. */
    public function get(string $key) : mixed{
        $value = $this->data[$key] ?? null;
        return is_array($value) ? $value : $this->getEnv($key) ?? $value;
    }

    /**
     * Returns the value of the environment variable of the given key, null if it is not set or this reader does not
     * read the environment.
     *
     * @throws \RuntimeException if a "_FILE" variable of the key names a file that cannot be read
     */
    public function getEnv(string $key) : ?string{
        return $this->findEnv($key)[1] ?? null;
    }

    /**
     * Returns the name of the variable the given key is read from, with "_FILE" if it is read from a file, and
     * its value, null if no variable of the key is set.
     *
     * @return array{string, string}|null
     *
     * @throws \RuntimeException if a "_FILE" variable of the key names a file that cannot be read
     */
    private function findEnv(string $key) : ?array{
        if($this->env === null){
            return null;
        }
        foreach($this->getEnvNames($key) as $name){
            $value = $this->env->read($name);
            $file = $this->env->read($name . self::FILE_SUFFIX);
            if($value !== null){
                if($file !== null){
                    $this->addWarning("Environment variables $name and $name" . self::FILE_SUFFIX . " are both set, using $name");
                }
                $this->env->applied[$this->getFullKey($key)] = $name;
                return [$name, $value];
            }
            if($file !== null){
                $value = $this->env->readFile($name . self::FILE_SUFFIX, $file);
                $this->env->applied[$this->getFullKey($key)] = $name . self::FILE_SUFFIX;
                return [$name . self::FILE_SUFFIX, $value];
            }
        }
        return null;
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
        return $this->child($key, is_array($value) ? $value : []);
    }

    /** @param array<array-key, mixed> $data */
    private function child(string $key, array $data) : self{
        return new self($data, $this->getFullKey($key), $this->warnings, $this->env);
    }

    /**
     * Returns the values of this reader with the environment variables applied, for a library that takes a config
     * section as an array, like `Database::create($plugin, $reader->section("database")->resolve($defaults))`.
     *
     * A variable is converted to the type of the value in the config (int, float, bool, string, or a list of them),
     * so a strict library gets 3306 and not "3306". A variable that cannot be converted keeps the value of the
     * config, with a warning that does not show either value. Values without a variable are kept as they are.
     *
     * Only keys that the config or the given defaults have can be set. Pass the default config of the library as
     * `$defaults` so that keys missing from an old config can be set too. A variable of the prefix of this section
     * that matches no key is warned about, so a typo or a missing key is never silently ignored.
     *
     * @param array<array-key, mixed> $defaults the default values, used for keys the config does not have
     *
     * @return array<array-key, mixed>
     *
     * @throws \RuntimeException if a "_FILE" variable names a file that cannot be read
     */
    public function resolve(array $defaults = []) : array{
        $known = [];
        $resolved = $this->resolveValues($defaults, $known);
        $this->warnUnknownEnv($known);
        return $resolved;
    }

    /**
     * @param array<array-key, mixed> $defaults
     * @param array<string, true>     $known the names of the variables of the keys resolved
     *
     * @return array<array-key, mixed>
     */
    private function resolveValues(array $defaults, array &$known) : array{
        $data = $this->data;
        foreach($defaults as $index => $default){
            if(!array_key_exists($index, $data)){
                $data[$index] = $default;
            }
        }
        $resolved = [];
        foreach($data as $index => $value){
            $key = (string) $index;
            foreach($this->getEnvNames($key) as $name){
                $known[$name] = true;
            }
            $default = $defaults[$index] ?? null;
            if(is_array($value) && ($value === [] ? is_array($default) && $default !== [] && !array_is_list($default) : !self::isScalarList($value))){
                if($this->findEnv($key) !== null){
                    $this->warn($key, "is a section and cannot be set by an environment variable, set its keys instead");
                    $this->unapply($key);
                }
                $resolved[$index] = $this->child($key, $value)->resolveValues(is_array($default) ? $default : [], $known);
                continue;
            }
            $env = $this->findEnv($key);
            $resolved[$index] = $env === null ? $value : $this->convertEnv($key, $env[1], $value);
        }
        return $resolved;
    }

    /** @param array<array-key, mixed> $value */
    private static function isScalarList(array $value) : bool{
        if(!array_is_list($value)){
            return false;
        }
        foreach($value as $entry){
            if(!is_string($entry) && !is_int($entry) && !is_float($entry) && !is_bool($entry)){
                return false;
            }
        }
        return true;
    }

    /** Converts a variable to the type of the given config value, the config value with a warning if it cannot. */
    private function convertEnv(string $key, string $env, mixed $value) : mixed{
        if(is_array($value)){
            $entries = $this->parseEnvList($key, $env);
            if($entries === null){
                $this->unapply($key);
                return $value;
            }
            $list = [];
            foreach($entries as $index => $entry){
                if(!is_scalar($entry) || trim((string) $entry) === ""){
                    $this->warn($key, "has an empty or invalid entry at $index, skipping it");
                    continue;
                }
                $converted = self::convertScalar((string) $entry, $value[0] ?? "");
                if($converted === null){
                    $this->warn($key, "has an entry at $index that is not " . self::typeName($value[0] ?? "") . ", keeping the config value");
                    $this->unapply($key);
                    return $value;
                }
                $list[] = $converted;
            }
            return $list;
        }
        $converted = self::convertScalar($env, $value);
        if($converted === null){
            $this->warn($key, "must be " . self::typeName($value) . ", keeping the config value");
            $this->unapply($key);
            return $value;
        }
        return $converted;
    }

    /** Forgets that the variable of the given key was applied, when its value is not used. */
    private function unapply(string $key) : void{
        $this->env?->applied->offsetUnset($this->getFullKey($key));
    }

    /** Converts a string to the type of the given value, null if it cannot. */
    private static function convertScalar(string $env, mixed $value) : int|float|bool|string|null{
        $trimmed = trim($env);
        return match(true){
            is_int($value) => is_numeric($trimmed) && preg_match('/^[+-]?\d+$/', $trimmed) === 1 && abs((float) $trimmed) < PHP_INT_MAX ? (int) $trimmed : null,
            is_float($value) => is_numeric($trimmed) && is_finite((float) $trimmed) ? (float) $trimmed : null,
            is_bool($value) => self::parseBool($env),
            default => $env
        };
    }

    private static function typeName(mixed $value) : string{
        return match(true){
            is_int($value) => "an integer",
            is_float($value) => "a number",
            is_bool($value) => "true or false",
            default => "a string"
        };
    }

    /**
     * Warns about the variables of the prefixes of this reader that match no key.
     *
     * @param array<string, true> $known
     */
    private function warnUnknownEnv(array $known) : void{
        if($this->env === null){
            return;
        }
        $prefixes = [];
        if($this->env->prefix !== null){
            $pathKey = $this->path === "" ? "" : self::toEnvKey($this->path);
            if($pathKey !== null){
                $prefixes[] = $this->env->prefix . "_" . ($pathKey === "" ? "" : $pathKey . "_");
            }
        }
        if($this->env->sharedPrefix !== null && $this->env->sharedRoot === $this->path){
            $prefixes[] = $this->env->sharedPrefix . "_";
        }
        $where = $this->path === "" ? "the config" : "'" . $this->path . "'";
        foreach($this->env->all() as $name => $_){
            $name = (string) $name;
            $base = str_ends_with($name, self::FILE_SUFFIX) ? substr($name, 0, -strlen(self::FILE_SUFFIX)) : $name;
            if(isset($known[$base])){
                continue;
            }
            foreach($prefixes as $prefix){
                if(str_starts_with($name, $prefix)){
                    $this->addWarning("Environment variable $name matches no key of $where, ignoring it");
                    break;
                }
            }
        }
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

    /** Reads a boolean. The strings "true", "false", "yes", "no", "on", "off", "1" and "0" are accepted. */
    public function bool(string $key, bool $default) : bool{
        $value = $this->get($key);
        if($value === null || is_bool($value)){
            return $value ?? $default;
        }
        $parsed = is_string($value) ? self::parseBool($value) : null;
        if($parsed === null){
            $this->warn($key, "must be true or false, using the default value (" . ($default ? "true" : "false") . ")");
            return $default;
        }
        return $parsed;
    }

    private static function parseBool(string $value) : ?bool{
        return match(strtolower(trim($value))){
            "true", "yes", "on", "1" => true,
            "false", "no", "off", "0" => false,
            default => null
        };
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
        $name = $this->env?->applied[$this->getFullKey($key)] ?? null;
        $source = $name !== null ? " (environment variable " . $name . ")" : "";
        $this->addWarning("'" . $this->getFullKey($key) . "'" . $source . " " . $message);
    }

    /** Adds a warning unless the same warning was added before, since a value may be read more than once. */
    private function addWarning(string $warning) : void{
        if(!in_array($warning, $this->warnings->getArrayCopy(), true)){
            $this->warnings[] = $warning;
        }
    }

    /**
     * Returns the warnings about the values read so far, including those of the sections.
     *
     * @return list<string>
     */
    public function getWarnings() : array{
        return array_values($this->warnings->getArrayCopy());
    }

    /**
     * Logs the environment variables applied so far as info (names only, never values), and the warnings about the
     * values read so far as warnings of the given logger, then clears both.
     */
    public function logWarnings(\Logger $logger) : void{
        if($this->env !== null){
            foreach($this->env->applied as $key => $name){
                $logger->info("'$key' is set by environment variable $name");
            }
            $this->env->applied->exchangeArray([]);
        }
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
                $this->warn($key, "must be a JSON array or values separated with commas, ignoring it");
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

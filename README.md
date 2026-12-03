<!-- PROJECT BADGES -->
<div align="center">

[![Packagist][packagist-badge]][packagist-url]
[![CI][ci-badge]][ci-url]
[![Stars][stars-badge]][stars-url]
[![License][license-badge]][license-url]

</div>


<!-- PROJECT LOGO -->
<br />
<div align="center">
  <img src="https://raw.githubusercontent.com/presentkim-pm/config-reader/main/assets/icon.png" alt="Logo" width="80" height="80"/>
  <h3>config-reader</h3>
  <p align="center">
    Typed, validating reader for plugin config values of axolotl-pm/PocketMine-MP

[Packagist][packagist-url] · [Changelog](CHANGELOG.md) · [Report a bug][issues-url] · [Request a feature][issues-url]

  </p>
</div>

```php
$reader = ConfigReader::fromConfig($this->getConfig());
$updateDelay = $reader->ticks("update-delay", 0.25, min: 1);  // 0.25 seconds -> 5 ticks
$maxCommands = $reader->int("max-commands", 100, min: 0);
$reader->logWarnings($this->getLogger());                     // 'max-commands' must be an integer, using ...
```

-----

## 📦 Installation

```sh
composer require presentkim/config-reader
```

| Requirement | Version                                                          |
|-------------|------------------------------------------------------------------|
| Server      | [axolotl-pm/PocketMine-MP][axolotl-url] (fork of PocketMine-MP 5) |
| PHP         | **8.4** or newer                                                 |

> Using it in a plugin: plugins built from [presentkim-pm/plugin-template][plugin-template-url] bundle Composer
> libraries into the phar with shaded namespaces at release, so `composer require` is all a plugin needs.

-----

## 🚀 Quick start

```yaml
# config.yml
update-delay: 0.25        # [float: seconds]
max-commands: 100         # [int]
command:
  name: "chunkloader"
  aliases: ["cl"]
item: "minecraft:torch"
```

```php
use kim\present\configreader\ConfigReader;

$reader = ConfigReader::fromConfig($this->getConfig());

$updateDelay = $reader->ticks("update-delay", 0.25, min: 1);   // int ticks, rounded up
$maxCommands = $reader->int("max-commands", 100, min: 0);

$command = $reader->section("command");                        // warnings say 'command.name'
$name = $command->string("name", "chunkloader");
$aliases = $command->stringList("aliases");

$item = $reader->item("item", VanillaBlocks::TORCH()->asItem());

$reader->logWarnings($this->getLogger());
```

Reading never throws for a bad value:

- A **missing** value (or `null`) returns the default without a warning.
- A value of the **wrong type** returns the default with a warning.
- A value **out of range** is clamped into the range with a warning.

Every warning names the full key of the value, like `'command.name' must be a string, using the default value "chunkloader"`.
Sections share the warnings of the reader they come from, so one `logWarnings()` call logs them all.

-----

## 🐳 Environment variables

A reader made with `ConfigReader::fromPlugin($this)` reads an **environment variable before the config** for every
value, like the relaxed binding of Spring Boot. Servers that share one config, like Docker containers of a scale-out,
can change a value per server (or for all of them) without changing the file.

```php
$reader = ConfigReader::fromPlugin($this);   // = fromConfig($this->getConfig())->withEnv($this->getName())
```

The name of the variable is the **plugin name** and the **full key** joined with `_`, uppercased, with `.` (and any other
character that is not a letter, digit or `_`) turned into `_` and `-` removed:

| Plugin      | Key                 | Environment variable           |
|-------------|---------------------|--------------------------------|
| ChunkLoader | `update-delay`      | `CHUNKLOADER_UPDATEDELAY`      |
| ChunkLoader | `command.name`      | `CHUNKLOADER_COMMAND_NAME`     |
| ChunkLoader | `command.aliases`   | `CHUNKLOADER_COMMAND_ALIASES`  |

```yaml
# docker-compose.yml
services:
  lobby:
    environment:
      CHUNKLOADER_UPDATEDELAY: "1.5"
      CHUNKLOADER_COMMAND_ALIASES: "cl, loader"
```

- The plugin name prefix keeps the variables of plugins apart, and away from system variables like `PATH`.
  Pass your own prefix with `fromPlugin($this, "MY_PREFIX")` or `withEnv("MY_PREFIX")` if two plugins share a name.
- Values are strings, read with the same rules as the config: `"1.5"` is a number, `"yes"`/`"off"` are booleans.
- A list is separated with commas (`"cl, loader"`), or a JSON array when an entry has a comma, like an SNBT item
  (`'["{Name:\"minecraft:apple\",Count:3b}", "torch"]'`). An empty variable is an empty list.
- A bad value falls back to the default like a bad config value, and the warning names the variable:
  `'update-delay' (environment variable CHUNKLOADER_UPDATEDELAY) must be a number, ...`
- Variables override values; they do not add keys to `getKeys()`, are not in `getAll()`, and cannot replace a whole
  `section()`. Read single values of a map with the key, like `$section->int($name, 0)`.
- `fromConfig()` and `fromArray()` do not read the environment, so existing plugins behave the same until they move
  to `fromPlugin()`.

-----

## 📖 API reference

All classes are in `kim\present\configreader`.

| Method                                                                 | Description                                                                    |
|------------------------------------------------------------------------|--------------------------------------------------------------------------------|
| `ConfigReader::fromConfig(Config $config)`                             | Reader of all the values of a config                                           |
| `ConfigReader::fromArray(array $data, string $path = "")`              | Reader of the given data, `$path` prefixes the keys in warnings                |
| `ConfigReader::fromPlugin(PluginBase $plugin, ?string $envPrefix)`     | Reader of the plugin config that reads environment variables first             |
| `withEnv(string $prefix, ?array $env = null) : ConfigReader`           | Same values, environment variables first (`$env` replaces `getenv()` in tests) |
| `getEnvName(key) : ?string`, `getEnv(key) : ?string`                   | The variable name of a key, and its value if set                               |
| `int(key, int $default, ?int $min, ?int $max) : int`                   | Integer, also from numeric strings and floats without a fraction               |
| `float(key, float $default, ?float $min, ?float $max) : float`         | Finite number, also from integers and numeric strings                          |
| `ticks(key, float $defaultSeconds, int $min = 0, ?int $max) : int`     | Seconds in the config, converted to ticks (rounded up). `$min`/`$max` in ticks |
| `bool(key, bool $default) : bool`                                      | Boolean, also from `"true"`, `"yes"`, `"on"`, `"false"`, `"no"`, `"off"`       |
| `string(key, string $default, bool $allowEmpty = false) : string`      | String, also from numbers                                                      |
| `choice(key, array $choices, string $default) : string`                | One of the choices, ignoring case                                              |
| `stringList(key, array $default = [], bool $allowEmpty = false)`       | List of strings, invalid entries skipped                                       |
| `item(key, ?Item $default = null) : ?Item`                             | Item from its name (`torch`, `minecraft:torch`, legacy `50:0`) or SNBT         |
| `itemList(key) : list<Item>`                                           | Items from a list of names, invalid names skipped                              |
| `section(key) : ConfigReader`                                          | Reader of a nested section, sharing the warnings                               |
| `has(key)`, `get(key)`, `getKeys()`, `getAll()`                        | Raw access, e.g. to iterate a map of item names                                |
| `warn(key, string $message)`                                           | Adds your own warning about a value, with the full key                         |
| `getWarnings() : list<string>`, `logWarnings(\Logger $logger)`         | The warnings so far; `logWarnings()` logs and clears them                      |
| `ConfigReader::secondsToTicks(float $seconds) : int`                   | Seconds to ticks, rounded up so a positive time is never 0 ticks               |
| `ConfigReader::parseItem(string $name) : ?Item`                        | Item from its name or SNBT, `null` if there is none                            |
| `ConfigReader::toEnvName(string $key) : string`                        | Key to variable form: `command.max-count` → `COMMAND_MAXCOUNT`                 |

An item value that starts with `{` is read as SNBT with
[`SnbtItemSerializer`](https://github.com/presentkim-pm/item-serialize-utils), so the count, custom name, lore and
enchantments of the item can be written in the config too:

```yaml
reward: '{Name:"minecraft:diamond_sword",Count:1b,tag:{display:{Name:"Excalibur"}}}'
```

Example of a map of item names, with a warning of your own:

```php
$levels = $reader->section("item-light-levels");
foreach($levels->getKeys() as $name){
    $item = ConfigReader::parseItem($name);
    if($item === null){
        $levels->warn($name, "is not a valid item name, ignoring it");
        continue;
    }
    $registry->set($item, $levels->int($name, 0, min: 0, max: 15));
}
```

-----

## 🧪 Development

```sh
composer install --ignore-platform-req='ext-*'
composer analyse
composer test
```

The server's native extensions are not needed for the tests, so `ext-*` requirements are ignored on install.

-----

## 📄 License

Distributed under the **MIT** License. See [LICENSE][license-url] for more information.


[packagist-badge]: https://img.shields.io/packagist/v/presentkim/config-reader.svg?style=for-the-badge

[packagist-url]: https://packagist.org/packages/presentkim/config-reader

[ci-badge]: https://img.shields.io/github/actions/workflow/status/presentkim-pm/config-reader/ci.yml?branch=main&style=for-the-badge

[ci-url]: https://github.com/presentkim-pm/config-reader/actions/workflows/ci.yml

[stars-badge]: https://img.shields.io/github/stars/presentkim-pm/config-reader.svg?style=for-the-badge

[license-badge]: https://img.shields.io/github/license/presentkim-pm/config-reader.svg?style=for-the-badge

[stars-url]: https://github.com/presentkim-pm/config-reader/stargazers

[issues-url]: https://github.com/presentkim-pm/config-reader/issues

[license-url]: https://github.com/presentkim-pm/config-reader/blob/main/LICENSE

[axolotl-url]: https://github.com/axolotl-pm/PocketMine-MP

[plugin-template-url]: https://github.com/presentkim-pm/plugin-template

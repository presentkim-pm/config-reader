# Changelog

## 1.2.0 (2026-12-03)

### ✨ Features
- Environment variables are read before the config, like the relaxed binding of Spring Boot, so servers that share a
  config (like Docker containers of a scale-out) can change values without changing the file.
  `ConfigReader::fromPlugin($plugin)` reads `<PLUGIN>_<KEY>` variables, like `CHUNKLOADER_COMMAND_NAME` for
  `command.name` of ChunkLoader. `withEnv($prefix)` sets another prefix.
- Lists are read from variables separated with commas, or from a JSON array.
- Warnings about a value of a variable name the variable.
- New `fromPlugin()`, `withEnv()`, `toEnvName()`, `getEnvName()` and `getEnv()`. `fromConfig()` and `fromArray()`
  do not read the environment, so nothing changes for existing plugins.

## 1.1.0 (2026-12-02)

### ✨ Features
- `item()`, `itemList()` and `parseItem()` read an SNBT compound of
  [item-serialize-utils](https://github.com/presentkim-pm/item-serialize-utils)' `SnbtItemSerializer` (a value that
  starts with `{`), which keeps the count, custom name, lore and enchantments of the item.
- Requires `presentkim/item-serialize-utils` `^4.1`.

## 1.0.0 (2026-12-02)

### ✨ Features
- Initial release: `ConfigReader` reads typed config values (int, float, seconds to ticks, bool, string, choice, string list, item, item list, section) and collects warnings with the full key instead of throwing.

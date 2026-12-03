# Changelog

## 1.4.0 (2026-12-03)

### ✨ Features
- `resolve($defaults)` takes the default values of the library, so variables can set keys an old config does not
  have, and warns about variables of the prefixes of the section that match no key (like a typo) instead of ignoring
  them.
- `logWarnings()` also logs the variables applied (names only, never values), and `getAppliedEnv()` returns them.
- `bool()` and variables accept `"1"` and `"0"`.

### 🐛 Fixes
- `resolve()` keeps values without a variable exactly as they are (lists of numbers stayed strings, `{}` became a
  list), converts list variables to the type of the list entries, and skips empty entries.
- A warning of `resolve()` never shows the config or variable value, so a password cannot reach the log.
- A variable set for a section is warned about instead of silently ignored, and `has()`/`get()` never read a section
  from the environment.
- A `_FILE` variable whose file cannot be read (or is larger than 1 MiB) throws a `RuntimeException` instead of
  silently falling back to another value. Setting both the plain and the `_FILE` variable is warned about.
- Keys with characters other than ASCII are not read from the environment (their names collided), and a prefix must
  have a letter or digit and only ASCII characters. `fromPlugin()` does not read the environment for such a name.
- `withSharedEnv()` throws on the root reader, where its names would include the section name.
- The same warning is only added once, even if a value is read twice.
- Fixed the README example of shared sections, which used an undefined `$reader`.

## 1.3.0 (2026-12-03)

### ✨ Features
- `withSharedEnv($prefix)` reads variables of a prefix shared by many plugins, keyed relative to the section, after the
  variables of the plugin and before the config. A section like the database of libdb can be configured once for all
  plugins with `LIBDB_MYSQL_HOST` and so on.
- `resolve()` returns the values with the variables applied, converted to the types of the config values, for
  libraries that take a config section as an array (`Database::create($plugin, $reader->section("database")->resolve())`).
- A variable ending in `_FILE` is read from the file it names, like Docker secrets.
- `getEnvNames()` returns all the variables a key is read from, and warnings name the variable that was read.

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

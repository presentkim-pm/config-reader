# Changelog

## 1.1.0 (2026-12-02)

### ✨ Features
- `item()`, `itemList()` and `parseItem()` read an SNBT compound of
  [item-serialize-utils](https://github.com/presentkim-pm/item-serialize-utils)' `SnbtItemSerializer` (a value that
  starts with `{`), which keeps the count, custom name, lore and enchantments of the item.
- Requires `presentkim/item-serialize-utils` `^4.1`.

## 1.0.0 (2026-12-02)

### ✨ Features
- Initial release: `ConfigReader` reads typed config values (int, float, seconds to ticks, bool, string, choice, string list, item, item list, section) and collects warnings with the full key instead of throwing.

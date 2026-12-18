---
title: dev:log
---

Toggle Magento's development log setting (`system.log` and `exception.log`).

## Usage

```bash
n98-magerun2 dev:log [--on|--off] [--global] [<store>]
```

Without `--on` or `--off`, the command toggles the current value. Use `--global` to change the default/global scope, or pass a store code/ID to change a store-view value.

## Examples

```bash
# Enable development logging globally
n98-magerun2 dev:log --global --on

# Disable it for the default store view
n98-magerun2 dev:log --off

# Toggle the setting for a specific store
n98-magerun2 dev:log admin
```

The command writes `dev/log/active` through Magento's configuration and flushes the cache.

## Related commands

- [dev:log:size](./dev-log-size.md) - Get size of log files

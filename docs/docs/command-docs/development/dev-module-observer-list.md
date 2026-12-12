---
title: dev:module:observer:list
---

## List Observers

:::info
This command lists all event observers registered in your Magento installation. You can filter by event name or area to focus on specific observers.
:::

```sh
n98-magerun2.phar dev:module:observer:list [--sort] [--format=FORMAT] [<event> [<area>]]
```

**Arguments:**

| Argument | Description |
|----------|-------------|
| event    | Filter observers for specific event. |
| area     | Filter observers in specific area. One of [global,adminhtml,frontend,crontab,webapi_rest,webapi_soap,graphql,doc,admin] |

A non-global area includes global observers with that area's overrides applied. The `Fires` column shows the observer class, and `Disabled` indicates whether Magento skips the observer in the selected area.

Pass a valid area when running without an interactive terminal or with `--no-interaction`.

**Options:**

| Option            | Description                                         |
|-------------------|-----------------------------------------------------|
| --sort            | Sort output ascending by event name                 |
| --format=FORMAT   | Output Format. One of [csv,tsv,json,json_array,jsonl,yaml,markdown,xml]. Aliases: yml,md,ndjson|

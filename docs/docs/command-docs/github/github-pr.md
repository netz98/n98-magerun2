---
title: github:pr
---

# github:pr

Gets infos about Github Pull Requests.

:::note
If no Github Repository is defined by `---repository` (-r) option the default Magento 2 Github Repository `magento/magento2` is used. For the [Mage-OS](https://github.com/mage-os/mageos-magento2) repository, use the shortcut option `--mage-os`.
:::

:::warning
The command uses the GitHub API which has rate limits for unauthenticated users.
:::

:::tip
To avoid the rate limit, set a GitHub token in your environment (`GITHUB_TOKEN`) or use the `--github-token` option.
:::

## Usage
```sh
# Magento 2 Open Source
n98-magerun2.phar github:pr <number>
# Mage-OS
n98-magerun2.phar github:pr --mage-os <number>
```

## Arguments
| Argument | Description         |
|----------|---------------------|
| `number` | Pull Request Number |

## Options
| Option                         | Description                                                                 |
|--------------------------------|-----------------------------------------------------------------------------|
| `-r, --repository[=REPOSITORY]`| Repository to fetch from [default: "magento/magento2"]                      |
| `--mage-os`                    | Shortcut option to use the mage-os/mageos-magento2 repository.              |
| `-d, --patch`                  | Download patch and prepare it for applying                                  |
| `-a, --apply`                  | Apply patch to current working directory                                    |
| `--composer`                   | Write one patch per Composer package and register them in composer.json for cweagans/composer-patches |
| `--patch-dir=PATCH-DIR`        | Directory for the patch files written by `--composer` [default: "patches"]  |
| `--skip-tests`                 | Remove test files (`Test/` and `dev/tests/` directories) from the patch     |
| `--diff`                       | Raw diff download                                                           |
| `--json`                       | Show pull request data as json                                              |
| `--github-token[=GITHUB-TOKEN]`| Github API token to avoid rate limits (can also be set via ENV variable GITHUB_TOKEN) |

## Example: Create a patch file from PR
```sh
n98-magerun2.phar github:pr --patch <number>
```

## Example: Apply a PR with composer-patches
```sh
n98-magerun2.phar github:pr --composer <number>
```

`--composer` splits the pull request into one patch per Composer package, for example `magento/module-catalog` or `magento/framework`. Paths in each patch are relative to the package root, so [cweagans/composer-patches](https://github.com/cweagans/composer-patches) applies them on every `composer install`. The command:

- writes the patches to `patches/PR-<number>-<vendor>-<package>.patch` (change the directory with `--patch-dir`)
- adds them to `extra.patches` in `composer.json`, or to the patches file when `extra.patches-file` (composer-patches 1) or `extra.composer-patches.patches-file` (composer-patches 2) is set
- keeps existing patch entries, in both the compact and the expanded format
- lists files outside a Composer package, such as `dev/tests/` or `setup/`, and leaves them out

Run it in the project root, then run `composer install`. `--composer` cannot be combined with `--apply`.

:::note
The file is rewritten with 4-space indentation, Composer's default. Inline arrays and objects in `composer.json` are expanded.
:::

## Example: Create a patch file without test files
```sh
n98-magerun2.phar github:pr --patch --skip-tests <number>
```

Pull requests usually change tests next to the fix. Test directories are often missing from a Composer installation, so those parts of the patch fail to apply. `--skip-tests` drops every file under a `Test/` directory or `dev/tests/` and lists each skipped file.

---

:::note
This command was introduced with version 7.1.0.
:::

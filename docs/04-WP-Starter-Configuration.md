---
title: Configuration
nav_order: 4
---

# Configuration
{: .no_toc }

## Table of contents
{: .no_toc .text-delta }

- TOC
{:toc}

## All configuration is optional

**WP Starter can work without any setup at all**. However, one of its greatest features is the flexibility that allows fine-grained customization of every aspect according to the project requirements.



## Configuration in `composer.json`

Like other Composer plugins, WP Starter configuration goes into the `extra` section of `composer.json`.

More specifically, it goes into a `wpstarter` sub-object in the `extra` section.

```json
{
    "extra": {
        "wpstarter": {
            "config-name": "config value"
        }
    }
}
```



## Configuration in `wpstarter.json`

For better readability and portability, it is also possible to have, in the same folder as `composer.json`, a file named **`wpstarter.json`** containing only WP Starter configuration (anything that would go in the `extra.wpstarter` object):

```json
{
    "config-name": "config value"
}
```

If that file is present, WP Starter will recognize it and load the configuration from there.



## Configuration in a custom file

Instead of using a file named `wpstarter.json` in the root folder, it is also possible to tell WP Starter to load the configuration from a different file.

A use case could be reusing the same WP Starter configuration for many websites that reside under the same parent folder.

To do this, use the `extra.wpstarter` configuration in `composer.json` to set the path of the custom file. The path must be relative to the folder containing the `composer.json` (absolute paths are not supported: a leading slash is stripped, so `"/config/wpstarter.json"` is the same as `"config/wpstarter.json"`):

```json
{
    "extra": {
        "wpstarter": "../wpstarter-shared-config.json"
    }
}
```

This also makes it possible to have the configuration file in a separate Composer package and make it available to WP Starter by pointing to the file in the vendor folder:

```json
{
    "extra": {
        "wpstarter": "./vendor/my-company/wp-starter-shared/config.json"
    }
}
```



## Configuration precedence

When there are both a `wpstarter.json` file and an `extra.wpstarter` section in `composer.json`, WP Starter loads the configuration from both. If the same setting is in both places, the `wpstarter.json` file takes precedence, even when `extra.wpstarter` is not a literal object but a path to a separate configuration file.

Please note that the merge is "shallow": when a setting is in both places, the value in `wpstarter.json` _replaces_ the other one entirely, even if it is an object. For example, if both places have a `scripts` setting, only the scripts in `wpstarter.json` are used.



## Generic configuration

There are two configuration values that affect WP Starter that **cannot** be placed inside the `extra.wpstarter` object, nor can they be set in `wpstarter.json`:

- `"wordpress-install-dir"`
- `"wordpress-content-dir"`

These two configuration values can contain a custom path where to place, respectively, WordPress core files and WordPress "content packages": plugins, themes, MU plugins, and dropins.

`"wordpress-install-dir"` is not even WP Starter-specific configuration: it was first introduced by [John P. Bloch's WordPress core installer](https://packagist.org/packages/johnpbloch/wordpress-core-installer) and later also supported by [the Roots one](https://packagist.org/packages/roots/wordpress-core-installer).

Regardless of whether any of the above WordPress core installers is used, **the `wordpress-install-dir` configuration is required** to tell WP Starter where WordPress core files are located. It defaults to `"./wordpress"`, meaning a `wordpress` folder inside the project root.

`"wordpress-content-dir"` was introduced by WP Starter, and it is placed differently from other WP Starter settings for symmetry with `"wordpress-install-dir"`. It defaults to `"./wp-content"`, meaning a `wp-content` folder inside the project root.




------

**Next:** [WP Starter Steps](05-WP-Starter-Steps.md)

---

- [Introduction](01-Introduction.md)
- [Environment Variables](02-Environment-Variables.md)
- [WordPress Integration](03-WordPress-Integration.md)
- ***WP Starter Configuration***
- [WP Starter Steps](05-WP-Starter-Steps.md)
- [A Commented Sample `composer.json`](06-A-Commented-Sample-Composer-Json.md)
- [Custom Steps Development](07-Custom-Steps-Development.md)
- [Settings Cheat Sheet](08-Settings-Cheat-Sheet.md)
- [Command-line Interface](09-Command-Line-Interface.md)

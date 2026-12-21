---
title: composer.json Example
nav_order: 6
---

# A `composer.json` example
{: .no_toc }

## Table of contents
{: .no_toc .text-delta }

- TOC
{:toc}

## The code

The sample `composer.json` below is not very different from what could be used in a real-world WP Starter-powered website:

```json
{
    "name": "my-company/my-project",
    "type": "project",
    "description": "My Project Description",
    "license": "proprietary",
    "minimum-stability": "dev",
    "prefer-stable": true,
    "require": {
        "php": ">=8.2",
        "composer/installers": "^2.2",
        "wecodemore/wpstarter": "^4",
        "roots/wordpress": ">=7.2",
        "inpsyde/wonolog": "^3",
        "wp-theme/twentytwentyfive": "1.0.*",
        "wp-plugin/wordfence": "^9.2",
        "wp-plugin/memcached": "^4.0",
        "wp-plugin/batcache": "^1.5"
    },
    "config": {
        "optimize-autoloader": true,
        "allow-plugins": {
            "composer/installers": true,
            "wecodemore/wpstarter": true,
            "roots/wordpress-core-installer": true
        }
    },
    "extra": {
        "wordpress-content-dir": "public/wp-content",
        "wordpress-install-dir": "public/wp",
        "installer-paths": {
            "vendor/{$vendor}/{$name}": [
                "wp-plugin/memcached",
                "type:wordpress-dropin"
            ],
            "public/wp-content/mu-plugins/{$name}": [
                "type:wordpress-muplugin",
                "wp-plugin/batcache"
            ],
            "public/wp-content/themes/{$name}": [
                "type:wordpress-theme"
            ],
            "public/wp-content/plugins/{$name}": [
                "type:wordpress-plugin"
            ]
        }
    },
    "repositories": [
        {
      		"name": "wp-packages",
      		"type": "composer",
      		"url": "https://repo.wp-packages.org"
    	}
    ]
}
```

For readability’s sake, the WP Starter-specific configuration is placed in a separate `wpstarter.json` file that could look like this:

```json
{
    "content-dev-dir": "./",
    "dropins": [
        "./public/wp-content/mu-plugins/batcache/advanced-cache.php",
        "./vendor/wpackagist-plugin/memcached/object-cache.php"
    ],
    "env-bootstrap-dir": "./config",
    "early-hook-file": "./bootstrap.php",
    "env-dir": "./env",
    "db-check": "health"
}
```

The exact same configuration could have been placed in an **`extra.wpstarter`** object in `composer.json`, with the same result.



## `composer.json` step by step

The `"name"`, `"type"`, `"description"`, `"license"`, `"minimum-stability"`, and `"prefer-stable"` root properties are Composer settings not specific to WP Starter. Please refer to the [Composer documentation](https://getcomposer.org/doc/) if you are not familiar with them.

### Require

The [`require`](https://getcomposer.org/doc/01-basic-usage.md#the-require-key) section of `composer.json` is where we tell Composer which packages we need, and in which versions.

[**`"composer/installers"`**](http://composer.github.io/installers/) is a Composer plugin that provides custom installers for application- or framework-specific files. In our case, by requiring this package, we ensure WordPress plugin and theme packages are placed in the target wp-content folder instead of the standard "vendor" folder.

**`"wecodemore/wpstarter"`** is the present package.

The two packages above are the only required packages in a WP Starter-powered website.

[**`"roots/wordpress"`**](https://packagist.org/packages/roots/wordpress) is an unofficial WordPress package maintained by [Roots](https://roots.io/). Although it is neither required nor the only way to add WordPress core to the project, it is currently the most common way (with millions of downloads) to handle core installation in projects managed by Composer.

The package is actually no more than a "wrapper" that provides two different packages: `roots/wordpress-core-no-content`, which provides only the WordPress core code, and `roots/wordpress-core-installer`, an installer Composer plugin that tells Composer where to place WordPress core files and folders.

[**`"inpsyde/wonolog"`**](https://inpsyde.github.io/Wonolog/) is just an example of a library (not a plugin) that we might want to add to our website. Because it is available on Packagist, we just add it to the requirements. It can depend on other dependencies, which can depend on other dependencies, and so on. Composer will recursively discover all the dependencies and install everything for us. If there's a conflict in dependency versions, we will discover it on install, so conflicting code can never be released.

[**`"wp-theme/twentytwentyfive"`**](https://wordpress.org/themes/twentytwentyfive/) is the official 2025 theme. It does not support Composer, but we can require it via *WordPress Packages*, because we have included that in our `"repositories"` setting.

[**`"wp-plugin/wordfence"`**](https://wordpress.org/plugins/wordfence/) is an example of a plugin we might want to add to our website. We also get it via *WordPress Packages*.

[**`"wp-plugin/batcache"`**](https://wordpress.org/plugins/batcache/) is a plugin that is also available on *WordPress Packages*. It represents a special case. Looking at its [source](https://plugins.trac.wordpress.org/browser/batcache/tags/1.5), it contains *both* a *MU plugin* ([`batcache.php`](https://plugins.trac.wordpress.org/browser/batcache/tags/1.5/batcache.php)) and a *dropin* ([`advanced-cache.php`](https://plugins.trac.wordpress.org/browser/batcache/tags/1.5/advanced-cache.php)). Moreover, its Composer type is `wordpress-plugin`, because the wp.org repository only allows regular plugins, neither MU plugins nor dropins. We will see how, despite this messy situation, with minimal configuration WP Starter handles it perfectly, placing everything in the right place without any manual intervention or custom scripts.

[**`"wp-plugin/memcached"`**](https://wordpress.org/plugins/memcached) is a dropin. Once again, it has the `wordpress-plugin` type because of the wp.org limitation, and once again we can get it working easily with minimal configuration.

### Config

The `config.allow-plugins` property is used to allow plugins, this is required by Composer. See the [documentation](https://getcomposer.org/doc/06-config.md#allow-plugins).

### Extra

`extra` is the `composer.json` section that Composer reserves for plugin configuration. That is exactly what we are using it for: providing configuration for our three plugins:

- WP core installer
- WP Starter
- Composer installers

#### WP core installer configuration

WP core installer is an ["installer Composer plugin"](https://getcomposer.org/doc/articles/custom-installers.md). It tells Composer where to place packages of type `"wordpress-core"`, which are not supported by Composer Installers. By default, the plugin tells Composer to install WordPress in the `./wordpress` directory, but it provides the **`extra.wordpress-install-dir`** setting to customize it.

In our sample, we are telling it to place WP in the `public/wp` folder, because we want a "public" folder with the WordPress folder inside it.

#### WP content configuration

The WP content folder is *indirectly* defined by the paths we set for plugins and themes via `"extra.installer-paths"` (more on this below). In fact, if we tell Composer to put plugins in `public/wp-content/plugins`, we are kind of *implying* that `public/wp-content` is the content folder.

However, WP Starter needs the content folder to be explicitly declared.

We inform WP Starter about the location of the WP content folder via the **`extra.wordpress-content-dir`** setting, which is designed to be symmetrical to `wordpress-install-dir` and is therefore placed outside `extra.wpstarter`, where all the other WP Starter settings reside.

#### Composer Installers configuration

We require Composer Installers to allow WordPress plugins, themes, MU plugins, and dropins to be placed inside the WP content folder instead of the default vendor folder.

By default, Composer Installers tells Composer to place those WordPress-related packages in the `/wp-content` folder inside the project root folder.

However, that does not work for us: first, because we are customizing the content folder (placing it outside the WP core folder), and second, because we are also customizing the WP core folder.

Luckily, Composer Installers supports configuration via the **`"extra.installer-paths"`** entry. See the [documentation](https://github.com/composer/installers#custom-install-paths).

With the configuration in our sample file, we are telling Composer Installers to place:

- Packages of type `"wordpress-dropin"`, as well as the `wp-plugin/memcached` package (which we know is a dropin with the wrong Composer type), in the vendor folder. The dropin files are put in place by WP Starter, but Composer needs to put them somewhere, and here we tell it to use the vendor folder, like for any other non-WordPress dependency.
- Packages of type `"wordpress-muplugin"`, as well as the `wp-plugin/batcache` package (which we know is also an MU plugin with the wrong type), in the `public/wp-content/mu-plugins/{$name}` folder, where `$name` is replaced by the package *name*, e.g., *"batcache"* for `wp-plugin/batcache` (where *"wpackagist-plugin"* is the *vendor*);
- Packages of type `"wordpress-theme"` in the `public/wp-content/themes/{$name}/` folder, which is where WordPress will look for them.
- Packages of type `"wordpress-plugin"` in the `public/wp-content/plugins/{$name}/` folder, which is where WordPress will look for them.

It is worth noting that while this setup works for plugins and themes, it does **not** work out of the box for MU plugins and dropins. WordPress looks for MU plugins placed *directly* inside `wp-content/mu-plugins/` (no subfolders), and dropins need to be *directly* inside `wp-content/`.

WP Starter handles this issue for us.

The `MuLoaderStep` takes care of creating an MU plugin that acts as a "loader" for other MU plugins that Composer placed in subfolders of `wp-content/mu-plugins`, and the `DropinsStep` takes care of placing the dropin files directly into `wp-content`.

The `"wp-plugin/batcache"` package contains *both* an *MU plugin* and a *dropin*, and WP Starter handles this situation pretty well with a single line of configuration. More on this below.

### Repositories

In the sample `composer.json`, we used the [`"repositories"`](https://getcomposer.org/doc/05-repositories.md) setting to tell Composer to use [WordPress Packages](https://wp-packages.org/). This is a free Composer repository (maintained by [Roots](https://roots.io/)) that exposes plugins and themes available on the official [wp.org](https://wordpress.org/) repository as Composer packages.

The official Composer repository, [Packagist](https://packagist.org/), is already checked by Composer, so there's no need to add it.




## WP Starter-specific configuration

**`"extra.wpstarter"`** is the place for all the WP Starter configuration. However, WP Starter also supports a separate **`wpstarter.json`** file located at the project root, and that is what we are using in our sample.

The [*"Configuration"* chapter](04-WP-Starter-Configuration.md) explains in detail how that works, and the [*"Settings Cheat Sheet"* chapter](08-Settings-Cheat-Sheet.md) lists all the available WP Starter settings.

Below is a step-by-step explanation of just the settings used in our sample `wpstarter.json`.

Please note that **all the settings are optional**.



### `content-dev-dir`

The [*"WP Starter Steps"* chapter](05-WP-Starter-Steps.md#contentdevstep) has a detailed explanation of what "development content" means in WP Starter.

In a nutshell, those are themes, plugins, MU plugins, and dropins that are placed in the same repository as the project but kept outside the WP content directory, because that directory contains third-party dependencies, and keeping them in a separate folder makes VCS handling easier.

By default, WP Starter expects those files and folders to be placed in a `/content-dev` folder inside the root. By setting `content-dev-dir` to `"./"`, we are telling WP Starter that the "development content" parent folder is the project root.

This means, for example, that any plugin inside `/plugins` will be symlinked into `/public/wp-content/plugins`, where WordPress will find it. The same goes for themes, MU plugins, dropins, and translation files.

For example, a `wonolog-configuration.php` MU plugin file (to configure the Wonolog library we required) located in `/mu-plugins` will be placed by WP Starter in `/public/wp-content/mu-plugins`, where WordPress will find it. That way we can ignore the `/public` folder in our VCS, but keep `wonolog-configuration.php` under version control, as we surely want.



### `dropins`

The `"wp-plugin/batcache"` package will be placed in `./public/wp-content/mu-plugins/batcache/` thanks to the Composer Installers settings. That path works for the *MU plugin* file it actually ships (thanks to the loader that WP Starter creates), but not for the *dropin* file the package *also* provides.

Similarly, `"wp-plugin/memcached"` will be placed in `./vendor/wp-plugin/memcached/`, but we need the `object-cache.php` it contains in the wp-content root.

The `dropins` setting in our sample `wpstarter.json` is an array of dropin file paths that WP Starter has to place in the proper folder. By simply listing the source paths, WP Starter will know what to do, and everything will be set up without any additional script or manual intervention.



### `env-dir`

This is the folder where WP Starter will look for `.env` files. If not provided, it is the project root. Refer to the [*"Environment Variables"* chapter](02-Environment-Variables.md#introducing-env-files) for details.



### `env-bootstrap-dir`

Besides environment variables, WP Starter also allows for environment-specific PHP files. These are PHP files named after the environment, e.g., `production.php`. These files are loaded very early and can be used to configure WordPress per environment.

The [*"WordPress Integration"* chapter](03-WordPress-Integration.md#environment-specific-php-file) has more details about this.

By default, these files are searched for in the same folder that contains `.env` files, but this setting allows us to set a different folder.



### `early-hook-file`

This is a file that WP Starter loads very early, and it can be used to add early configuration. Even if WordPress is not fully loaded (so we can't *directly* use most WP functions), we can use WP actions and filters.

The [*"WordPress Integration"* chapter](03-WordPress-Integration.md#early-hook-file) has more details about this.



### `db-check`

WP Starter has a step that finds database credentials in the environment, it checks that the database is reachable. By setting this configuration to `health`, we are telling WP Starter to do a more advanced health check using the `mysqlcheck` binary, which in this case must be availble on the system.

The `mysqlcheck` binary must be available on the system; otherwise, WP Starter prints an error. The database credentials (including host, port or socket from `DB_HOST`) are passed to `mysqlcheck` safely escaped. A failed health check is reported as an error but does not stop WP Starter.

See the section in the [*"WP Starter Steps"* chapter](05-WP-Starter-Steps.md) that describe this steps and the possible option values for `db-check`.




## A look at the folder structure

Looking at the sample `composer.json` above, we can guess a possible folder structure of the project _before_ and *after* Composer and WP Starter run, with the files and folders created by WP Starter highlighted:

![folder structure before and after](img/wpstarter-folders-before-afters.png)

*(Note: most of the files in the WP root have been removed for readability’s sake)*

In between, Composer and WP Starter run, with this output:

![WP Starter output](img/wpstarter-output.png)

When WP Starter finishes, if the webroot correctly points to `/public` and the `.env` file contains the necessary DB configuration, our website is already working.



------

**Next:** [Custom Steps Development](07-Custom-Steps-Development.md)

---

- [Introduction](01-Introduction.md)
- [Environment Variables](02-Environment-Variables.md)
- [WordPress Integration](03-WordPress-Integration.md)
- [WP Starter Configuration](04-WP-Starter-Configuration.md)
- [WP Starter Steps](05-WP-Starter-Steps.md)
- ***A Commented Sample `composer.json`***
- [Custom Steps Development](07-Custom-Steps-Development.md)
- [Settings Cheat Sheet](08-Settings-Cheat-Sheet.md)
- [Command-line Interface](09-Command-Line-Interface.md)

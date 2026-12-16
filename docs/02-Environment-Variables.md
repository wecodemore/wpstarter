---
title: Environment Variables
nav_order: 2
---

# Environment Variables
{: .no_toc }

## Table of contents
{: .no_toc .text-delta }

- TOC
{:toc}

## The issue with configuration files

- **`wp-config.php` will very likely contain "secrets"** that should **not** be kept under version control, but because WordPress requires the file, it is hard to reconcile the two things.
- **`wp-config.php` does not support multiple environments**. If the same code is deployed to, for example, both a "staging" and a "production" server, two versions of the file are necessary. This is possible using separate VCS "branches" (if the VCS of choice supports them), but then we fall back into the previous issue of being forced to keep secrets under version control.

A modern approach to this issue (see [The Twelve-Factor App](https://12factor.net/)) is to use **environment variables** to save configuration values.



## What are environment variables?

Environment variables can be set in the webserver ([Apache](https://httpd.apache.org/docs/2.4/env.html), [nginx](http://nginx.org/en/docs/ngx_core_module.html#env)) making the configuration very specific to the server that runs the application. Not being code, env vars don't need to be kept under version control, avoiding the issue of having to keep "secrets" in VCS.

Admittedly, setting values on the "bare environment" during development can be quite cumbersome. This is why many applications and tools support "env files".

In the rest of the documentation, we use "actual environment" to mean variables set on the server itself, as opposed to variables set by parsing env files.



## Introducing env files

An env file is nothing more than a shell script that contains no commands, only variables.

```shell
HELLO="Hello"
GREETING="${HELLO} World!"
```

Tools that support such files read them and set values on the environment "on the fly".

By convention, those files are often named `.env`.



## PHP and env vars

PHP has two functions, [`getenv`](http://php.net/manual/en/function.getenv.php) and [`putenv`](http://php.net/manual/en/function.putenv.php), that respectively read and write env vars on the server in an OS-agnostic way.

There are different PHP libraries that work with env files, WP Starter uses **[Symfony Dotenv Component](https://symfony.com/doc/current/components/dotenv.html).**



## WP Starter and env vars

WP Starter uses the Symfony Dotenv Component to load an `.env` file found in the project root folder (the folder and the file name can be configured, if necessary).

The env vars loaded from the file will never overwrite variables that are set in the actual environment.

Moreover, **if the "actual environment" contains all the variables WP Starter and WordPress need, there's no need to load and parse env files, and this is the suggested approach in production**.

To make WP Starter **bypass** the loading of env files, use the **`WPSTARTER_ENV_LOADED`** env variable: when set, it tells WP Starter to assume all variables are in the actual environment.

Please note:

- WP Starter checks `WPSTARTER_ENV_LOADED` via the `$_ENV` and `$_SERVER` superglobals, not via `getenv()`, so the variable must be visible there (for `$_ENV`, that depends on the PHP [`variables_order`](https://www.php.net/manual/en/ini.core.php#ini.variables-order) setting).
- `WPSTARTER_ENV_LOADED` bypasses all env files: both the "main" env file (by default `.env`) and the [environment-specific env file](03-WordPress-Integration.md#environment-specific-env-file) (e.g., `.env.production`).

## WordPress and env vars

Although WP Starter loads env vars, WordPress still needs configuration PHP constants to work properly.

WP Starter generates a `wp-config.php` file that reads env variables and declares PHP constants "on the fly" when an env var matching a WP configuration constant is found.

For example, by having an env file like the following:

```shell
DB_NAME=mydb
DB_USER=mydb_user
DB_PASSWORD=mysecret!
```

WP Starter will load it, set the related environment variables, and also **define `DB_NAME`, `DB_USER`, and `DB_PASSWORD` PHP constants** so that WordPress can work properly.

If the same env vars were set in the actual environment instead of in an env file, nothing would change.

Note that **only variables matching the names of WordPress configuration constants known to WP Starter will be defined as constants**. Those are the WordPress core constants plus a few widely used ones (e.g., `WP_LOCAL_DEV`). Moreover, WP Starter always defines the `WP_ENV` and `WP_ENVIRONMENT_TYPE` constants (see the [*"WordPress Integration"* chapter](03-WordPress-Integration.md#wp-starter-environment-vs-wordpress-environment)).

If a plugin supports a constant like `"AWESOME_PLUGIN_CONFIG"`, setting the related env var will *not* make WP Starter declare the constant automatically.

So you might need to write code like:

```php
$config = getenv('AWESOME_PLUGIN_CONFIG');
if ($config !== false) {
    define('AWESOME_PLUGIN_CONFIG', $config);
}
```

There are many places where such code can go, for example, an MU plugin.

Alternatively, WP Starter can be instructed to do this automatically.

### Let WP Starter define constants for custom env vars

WP Starter supports an environment variable called `WP_STARTER_ENV_TO_CONST` containing a comma-separated list of environment variables to be turned into constants:

```shell
WP_STARTER_ENV_TO_CONST="AWESOME_PLUGIN_CONFIG,ANOTHER_VAR,YET_ANOTHER"
```

With such an env variable set, WP Starter will declare constants for the three env variables.

Please note that env variables are always strings, while PHP constants can be any static type. For WordPress constants, that is not an issue because WP Starter knows the expected type and casts the value before defining the constant. For custom variables, a different type can be specified using the `NAME:TYPE` syntax. For example:

```shell
# This tells WP Starter to create a bool constant for AWESOME_PLUGIN_CONFIG variable
WP_STARTER_ENV_TO_CONST="AWESOME_PLUGIN_CONFIG:BOOL,ANOTHER_VAR"

# This sets the variable that WP Starter will also turn into a constant
AWESOME_PLUGIN_CONFIG=true
```

With an env file like the above, WP Starter will define the `AWESOME_PLUGIN_CONFIG` constant as a boolean, like so:

```php
define('AWESOME_PLUGIN_CONFIG', true);
```

Supported types are: `BOOL`, `INT`, `FLOAT`, `STRING`, `RAW_STRING`, `INT_OR_BOOL`, `STRING_OR_BOOL`, and `OCTAL_MOD` (case-insensitive). An unknown type is ignored, and the value is defined as a string.



## WP Starter-specific env vars

As described above, all WordPress configuration constants are natively supported by WP Starter.

Moreover, there are a few env variables that have a special meaning for WP Starter.

### DB check env vars

During its bootstrap process, before doing any operation on the system, WP Starter checks if the environment is already set up for a database connection.
If so, WP Starter attempts a connection and runs a very simple SQL command. Thanks to that, it can determine if a connection is possible, if the WP DB exists, and if WP is installed.

This information is stored in three env vars whose names are stored in `WeCodeMore\WpStarter\Util\DbChecker` class constants:

- `DbChecker::WPDB_ENV_VALID` - is non-empty if a connection to the DB is possible
- `DbChecker::WPDB_EXISTS` - is non-empty if DB exists and is usable
- `DbChecker::WP_INSTALLED` - is non-empty if WordPress is installed

The three env vars are registered in the order they are listed above. If any of the three env vars is already set (e.g., in the actual environment), the DB check is not done.

Sometimes it might be desirable to bypass this DB check, which can be done by setting the `db-check` setting to `false`.

Learn more about that setting in the [_"Settings Cheat Sheet"_ chapter](08-Settings-Cheat-Sheet.md).

### WordPress Configuration

There are a few env vars used in the `wp-config.php` that WP Starter generates.

They are documented in the [*"WordPress Integration"* chapter](03-WordPress-Integration.md).



## Cached Environment

Parsing env files to set up environment variables, and then setting up WordPress constants based on the environment, is a bit expensive.

Half of the reason is the env file parsing itself (which can be avoided by setting environment variables in the actual environment). The other half is that WP Starter has no way to know which environment variables matching WP constants are set before trying to access them. This means WP Starter needs to loop through **all** the possible WordPress constants, try to access an environment variable with the same name for each of them, and define a constant for any it finds.

To avoid this overhead on every request, WP Starter's `wp-config.php` registers a function to be run on "shutdown" that *dumps* the environment variables successfully accessed during the first request into a PHP file, so that on subsequent requests the environment "bootstrap" is much faster.

This cache file is saved in the same folder that contains the `.env` file (the `env-dir` setting) and is named `.env.cached.php`.

However, a **cached environment means that any change to it requires the cache file to be deleted**. WP Starter does that via one of its steps (["*flush-env-cache*"](05-WP-Starter-Steps.md#flushenvcachestep)), so after every Composer install/update, or after running the WP Starter command, the environment cache is always clean.

It is also possible to clear the environment cache on demand by running:

```shell
composer wpstarter flush-env-cache
```

(Read more about running specific steps via the `wpstarter` command in the [*"Command-line interface"* chapter](09-Command-Line-Interface.md))

The cache is only created when the `DB_NAME` and `DB_USER` constants have been defined from environment variables during the request.

There are several ways to prevent WP Starter from generating and using a cached environment in the first place:

- when the WP Starter environment (the value of `WP_ENV`, `WORDPRESS_ENV`, or `WP_ENVIRONMENT_TYPE`, the first that is set, see the [*"WordPress Integration"* chapter](03-WordPress-Integration.md#wp-starter-environment-vs-wordpress-environment)) is `"local"`, the cache is not created by default.
- when the `WP_DEVELOPMENT_MODE` constant is set to a non-empty value, the cache is not created by default. Note that WP Starter sets `WP_DEVELOPMENT_MODE` to `"all"` when the WordPress environment type is `"local"` (see the [*"WordPress Integration"* chapter](03-WordPress-Integration.md#default-environments)).
- when the **`cache-env`** configuration is `false`, the cache is not created.
- there's a WordPress filter `'wpstarter.skip-cache-env'` that can be used to disable the cache creation (or to enable it in the cases above).

The `'wpstarter.skip-cache-env'` filter is interesting because it allows disabling the cache in specific environments, thanks to [environment-specific PHP files](03-WordPress-Integration.md#environment-specific-php-file).
For example, it is possible to skip the environment cache in the "development" environment with a `development.php` file that contains:

```php
add_filter('wpstarter.skip-cache-env', '__return_true');
```

The filter is executed very late (so it can be added in MU plugins, plugins, and even themes) and also passes the environment name as the second parameter.

For example, to only allow the cache in production, code like the following can be used:

```php
add_filter('wpstarter.skip-cache-env', function (bool $skip, string $envName): bool {
    return $skip || ($envName !== 'production');
});
```



## Important security note about the `.env` file

WP Starter loads an `.env` file found in the project root folder, and it is worth noting that, without additional configuration, the project root is also assumed to be the project webroot.

This can be quite a serious issue on anything that goes online. In fact, an `.env` file inside the webroot could expose the secrets stored in it (at the very least, DB credentials).

There are at least three ways to avoid this issue:

- Create a subfolder inside the project root and use it as webroot, keeping the `.env` file one level above, in the project root. This is the approach shown in the [*"A Commented Sample `composer.json`"*](06-A-Commented-Sample-Composer-Json.md) chapter.
- Configure WP Starter to load the `.env` file from a folder that is not publicly accessible, like the parent folder of the project root (if the project root is also the webroot). This can be done via the `env-dir` setting. Learn more in the [*"Settings Cheat Sheet"*](08-Settings-Cheat-Sheet.md) chapter.
- Don't use an env file in production at all, and store env vars in the actual environment. See the documentation on how to do it in [Apache](https://httpd.apache.org/docs/2.4/env.html), and [nginx](http://nginx.org/en/docs/ngx_core_module.html#env). Note that Docker supports an `.env` file as well (see [documentation](https://docs.docker.com/compose/environment-variables/)).

------

**Next:** [WordPress Integration](03-WordPress-Integration.md)

---

- [Introduction](01-Introduction.md)
- ***Environment Variables***
- [WordPress Integration](03-WordPress-Integration.md)
- [WP Starter Configuration](04-WP-Starter-Configuration.md)
- [WP Starter Steps](05-WP-Starter-Steps.md)
- [A Commented Sample `composer.json`](06-A-Commented-Sample-Composer-Json.md)
- [Custom Steps Development](07-Custom-Steps-Development.md)
- [Settings Cheat Sheet](08-Settings-Cheat-Sheet.md)
- [Command-line Interface](09-Command-Line-Interface.md)




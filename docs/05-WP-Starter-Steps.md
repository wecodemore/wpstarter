---
title: Steps
nav_order: 5
---

# WP Starter Steps
{: .no_toc }

## Table of contents
{: .no_toc .text-delta }

- TOC
{:toc}

## What's a step

At its core, WP Starter is a command-line script that performs, in order, a set of tasks that are called **"steps"**.

In WP Starter code, a step is nothing more than a PHP class performing a specific operation.



## Default steps

The (current) list of default WP Starter steps is (in order of execution):

| Slug              | Class Name<sup>1</sup> | Notes                 |
|-------------------|------------------------|-----------------------|
| checkdb           | `CheckDbStep`          |                       |
| checkpaths        | `CheckPathStep`        | blocking              |
| wpconfig          | `WpConfigStep`         | create file, blocking |
| index             | `IndexStep`            | create file, blocking |
| flushenvcache     | `FlushEnvCacheStep`    |                       |
| build-mu-loader   | `MuLoaderStep`         | create file           |
| envexample        | `EnvExampleStep`       | create file, optional |
| dropins           | `DropinsStep`          | partial               |
| movecontent       | `MoveContentStep`      | optional              |
| publishcontentdev | `ContentDevStep`       | optional, partial     |
| wpcliconfig       | `WpCliConfigStep`      | create file           |
| vcsignorecheck    | `VcsIgnoreCheckStep`   | optional              |

<sup>1</sup> All class names are in the namespace `\WeCodeMore\WpStarter\Step`.

### Clarification on the "Notes" column above

- "*blocking*" indicates a step that, in case of failure, prevents WP Starter from proceeding with subsequent steps.
- "*create file*" indicates a step that creates a file from a template. For these steps, if the file already exists, WP Starter checks the `prevent-overwrite` setting before running the step.
- "*optional*" indicates a step that (might) ask the user for confirmation before running.
- "*partial*" indicates a step that processes several items and can partially succeed (see [*"Extending steps via scripts"*](#extending-steps-via-scripts) below).



## Customizable templates

Several steps produce files. Files are built using "templates" as a base, where placeholders are replaced with values calculated by the step.

Templates are located in the `/templates` directory under the WP Starter root.

However, users can replace all or some templates via the `templates-dir` configuration.

If the `templates-dir` configuration is set, any file in it with the same name as one in the default templates directory will be used in place of the default template.

If the `templates-dir` setting is not valid, or points to a folder that does not exist, WP Starter prints an error and uses the default templates.

Considering that `templates-dir` could be any folder, and that WP Starter always runs _after_ Composer install/update, it is possible to have Composer packages containing WP Starter templates, making templates reusable across projects.



## Steps details

### `CheckDbStep`

When this steps finds database credentials in the environment, it checks that the database is reachable. By default it uses the `mysqlcheck` binary, and if that is not available in teh system, tries a connection using `mysqli` extension, the same that WordPress uses.

When WP Starter is executed in a different environment compared to WordPress, it makes sense to disable this step, by including in the `skip-steps` configuration. Alternatively, it is possble to set the `db-check` configuration to false. 
The difference of the two approaches is that skipping the steps will not prevent it from running when it is explicitly called as a subcommand: `composer wpstarter checkdb`.

The `db-check` configuration, can be any of `true`, `false`, `"auto"`, `"health"`, `"mysqli"`, and invalid value is assumed `false`, a missing value is assumed `"auto"`.

The latter correspond the default behavior (`mysqlcheck` if possible, fallback to `mysqli`), and `true` does the exact same thing. `"health"` limits the command to `mysqlcheck`, directly failing if that si not available, and `"mysqli"` never tries `mysqlcheck`.

The step is non-blocking. It prints an erro in case of failure, but never stops WP Starter to continue its job.



### `CheckPathStep`

This task checks that WP Starter is able to reach the required paths: that the WordPress and WP content folders exist and that the Composer autoload file is found.

This ensures that subsequent steps will perform operations in the right paths. Moreover, it ensures that by the time WP Starter performs its steps, Composer has finished installing all dependencies.

WP Starter will not proceed with other steps if this one fails.



### `WpConfigStep`

This is the main WP Starter step. It creates a `wp-config.php` (by default in the project root, see the [*"WordPress Integration"* chapter](03-WordPress-Integration.md#where-wp-configphp-is-saved)) that sets up WordPress based on environment variables and adds WP Starter-specific features, as described in the [*"WordPress Integration"* chapter](03-WordPress-Integration.md).

Just like any other step that builds a file, overriding the template makes it possible to have a completely different outcome. Everything in this documentation refers to the behavior of the file generated with the _default_ template.

The settings involved in this step are:

- `cache-env` - When false (default is true), this prevents the environment from being cached in a PHP file, so it is always loaded on the fly. See the *"WordPress Integration"* chapter for more details.
- `register-theme-folder` - When true, the folder of the default themes (those shipped with the WordPress package) will be registered via [`register_theme_directory`](https://developer.wordpress.org/reference/functions/register_theme_directory/), so default themes will be available in WordPress.
- `env-dir` and `env-file` - These two settings make it possible to load a different env file instead of the default `.env` located under the project root.
- `early-hook-file` - If a file path is provided via this setting, WordPress will load the file very early, but after WP Starter has "manually" loaded `plugin.php`, so that it is possible to add callbacks to hooks fired very early. See the *"WordPress Integration"* chapter for more details.
- `env-bootstrap-dir` - A custom directory where to look for environment-specific bootstrap files. Environment-specific bootstrap files are PHP files named after the current WP Starter environment (the lowercased value of the first non-empty env var among `WP_ENV`, `WORDPRESS_ENV`, and `WP_ENVIRONMENT_TYPE`) that are loaded very early (right after `plugin.php` is loaded by WP Starter), allowing WordPress to be fine-tuned for specific environments. See the *"WordPress Integration"* chapter for more details.

Besides these configurations, a few path-related settings in `composer.json` will affect this step as well:

- the [`vendor-dir`](https://getcomposer.org/doc/06-config.md#vendor-dir) Composer configuration affects the step because it specifies where to look for the autoload file.
- `wordpress-install-dir`, specific to the [WordPress core installer](https://github.com/johnpbloch/wordpress-core-installer), tells where WordPress `ABSPATH` is located.
- `wordpress-content-dir` tells where the content folder is located. This is used to declare the [`WP_CONTENT_DIR`](https://codex.wordpress.org/Determining_Plugin_and_Content_Directories#Constants) constant so that WordPress can correctly handle a content folder located outside the WordPress core folder.

WP Starter will not proceed with other steps if this fails for any reason.

The default `wp-config.php` template used by WP Starter supports "sections", which allow implementors to append/prepend/replace only *parts* of the generated `wp-config.php` without using a custom template. The [*"WordPress Integration"* chapter](03-WordPress-Integration.md#advanced-customization-of-wp-starter-wp-configphp) documents this feature.



### `IndexStep`

In a typical WP Starter-powered installation, WordPress is not installed at the webroot, meaning that the WordPress `ABSPATH` (the directory that contains `/wp-includes` and `/wp-admin`) is not the webroot.

This is a fairly common setup even for installations not using WP Starter. There's a Codex page that explains the approaches to [give WordPress its own directory](https://codex.wordpress.org/Giving_WordPress_Its_Own_Directory).

As described there, we need to create an `index.php` file located at the webroot. This step does exactly that.

The only setting affecting this step is `wordpress-install-dir`, which tells Composer where to place WordPress files and folders.

WP Starter will not proceed with other steps if this fails for any reason.



### `FlushEnvCacheStep`

This step clears the environment cache file, if found. See the [*"Environment Variables"* chapter](02-Environment-Variables.md#cached-environment) for more info about the cached environment.

The only setting affecting this step is `env-dir`, because the cache file is saved in the same folder as the env file.



### `MuLoaderStep`

MU plugins (aka "*Must-use plugins*") are special single-file plugins that WordPress always executes; in fact, they can't be activated and deactivated like regular plugins.

MU plugins are supported by [Composer Installers](http://composer.github.io/installers/), so Composer packages containing MU plugins are correctly installed in the `/mu-plugins` subfolder inside the WP content folder.

However, Composer places each of them in its **own subdirectory**, and unfortunately WordPress is not able to load MU plugins from subfolders: for WordPress, an MU plugin is a single file placed *directly* inside `wp-content/mu-plugins`.

This step creates an MU plugin, placed in the `wp-content/mu-plugins` folder, that loads all the MU plugins that Composer placed in their own subfolders.

There's no configuration affecting this step. WP Starter identifies the MU plugins to load by looking at installed Composer packages of [type](https://getcomposer.org/doc/04-schema.md#type) `"wordpress-muplugin"`. If no such packages are installed via Composer, the step is skipped.

When a package of type `"wordpress-muplugin"` contains only *one* PHP file in its root folder, it is assumed to be the MU plugin file and is loaded.

WP Starter also supports Composer packages containing *multiple* MU plugins. In that case, only PHP files having the standard `Plugin Name` header will be loaded.



### `EnvExampleStep`

It is fairly standard practice for applications that support `.env` files to provide a `.env.example` file as a blueprint of the available configuration.

WP Starter ships with a template for such a file that includes all the env var names that match WP configuration constants, and this step copies that file, as `.env.example`, into the folder of the env file (the `env-dir` setting, by default the project root folder).

The step outcome changes based on the `env-example` setting. When it is set to `false`, the step is entirely skipped. Moreover, the step is also skipped if an `.env.example` or an `.env` file are found in that folder. When the `env-example` setting is `true`, WP Starter copies the template into the env file folder, and when the setting is `"ask"`, WP Starter asks the user before copying.

The `env-example` setting can also be a path to copy the example file from, or even a URL to download it from. The latter is not recommended, because no security check is done on the downloaded file, so at the very least make sure to point to a trusted server and use HTTPS instead of plain HTTP.

When using the default template, the generated `.env.example` file will have random salt keys in it, which is recommended to set (see the [*"WordPress Integration"* chapter](03-WordPress-Integration.md)).

Please note: the name of the `.env` file can be changed via the `env-file` configuration, but the example file is always named `.env.example`.



### `DropinsStep`

WordPress supports special files called "dropins" that, if placed in the WP content folder, are loaded very early and can be used to customize different aspects of WordPress.

There seems to be no official documentation listing all the available dropins, so the "source of truth" in this case is the source code itself, namely the source code of the [`_get_dropins()`](https://developer.wordpress.org/reference/functions/_get_dropins/) function.

According to that function, the dropins always supported are:

- `advanced-cache.php`
- `db.php`
- `db-error.php`
- `install.php`
- `maintenance.php`
- `object-cache.php`

plus a few more supported only on multisite installations:

- `sunrise.php`
- `blog-deleted.php`
- `blog-inactive.php`
- `blog-suspended.php`

Documentation can be found online for many of them.

Even though these files are supported by Composer Installers, they face the same issue as MU plugins: WordPress will not recognize them in a subfolder.

Unlike with MU plugins, for dropins the issue can't be solved via a "loader", because WordPress only loads specific file names. So the only way to make dropins installable via Composer and also recognizable by WordPress is to either **symlink or copy them into the content folder** after the installation.

This step does exactly that. The dropin files WP Starter will symlink or copy are determined in two ways:

- installed Composer packages of `wordpress-dropin` type
- files entered in the `dropins` WP Starter configuration

Dropins maintained in the same repository as the project can use the "content dev" feature (see `ContentDevStep` below). Dropins placed in separate packages can either use the `wordpress-dropin` package type, or be listed in a configuration like:

```json
{
    "extra": {
        "wpstarter": {
            "dropins": {
                "advanced-cache.php": "./vendor/acme/advanced-cache/advanced-cache.php"
            }
        }
    }
}
```

Such a configuration makes it possible to have a package of a different type that _also_ ships a dropin.

Instead of a local path, like in the example above, the `dropins` configuration also supports arbitrary URLs as a source. That is not recommended, because no security check is done on the downloaded file, so at the very least make sure to point to a trusted server and use HTTPS instead of plain HTTP.



### `MoveContentStep`

WP Starter assumes that WordPress is installed via Composer, and popular WordPress packages include default themes and plugins ("TwentySomething" themes, "Hello Dolly" plugin).

Because WP Starter normally uses a non-standard WP content folder located outside the WordPress folder, those default themes and plugins are not recognized by WordPress.

The purpose of this step is to move the default plugins and themes from the WP package's `/wp-content` folder to the project's content folder, so that WordPress can recognize them.

The main setting affecting this step is `move-content`, which can be set to `true` to enable the step. When `false` (default), this step is skipped. The setting can also be *"ask"*, in which case WP Starter asks the user before moving the files.

When the `register-theme-folder` setting is not `false` (so when it is either `true` or `"ask"`), WP Starter also skips this step, because default themes will be available anyway, and otherwise a non-existing theme folder would be registered.

When the `prevent-overwrite` setting is used, files are moved one by one, and files whose target path is protected by that setting are not moved (or, when `prevent-overwrite` is `"ask"`, WP Starter asks for confirmation before overwriting each existing file). Otherwise, the whole folder content is moved at once.



### `ContentDevStep`

Often a WP Starter project is made of a `composer.json` and little else, because WordPress "content" packages (plugins, themes, and MU plugins) are pulled from *separate* Composer packages.

However, project developers sometimes want to place project-specific "content" packages in the same repository as the project, because it's not worth having a separate package for them, or because, being very project-specific, there's nowhere to reuse them and consequently no reason to maintain them separately.

One way to do this is to just place those project-specific plugins or themes in the project WP content folder, which is the folder that makes them recognizable by WordPress, but it is also the folder where Composer places plugins and themes pulled via separate packages.

This complicates VCS management, because the developer most likely wants to keep Composer-managed dependencies out of version control, yet surely wants to keep project-specific plugins and themes under version control. So, in practice, the content folder can't be entirely Git-ignored (nor entirely disposable).

WP Starter offers a different, totally optional, approach to this issue.

Plugins and themes developed in the project repository can be placed in a dedicated folder, and WP Starter will either symlink or copy them to the project WP content folder, so that WordPress can find them with no issue.

`ContentDevStep` is responsible for exactly that.

In WP Starter, "*development content*" refers to any content, such as plugins, themes, dropins, and translation files, that WordPress expects in the "wp-content" folder.

There are two settings that affect how the step works: `content-dev-op` and `content-dev-dir`.

`content-dev-dir` tells WP Starter where to look for "development content" folders. By default, it is the `/content-dev` folder under the project root.

So, by default, this step will symlink (or copy, if symlinking fails):

- `./content-dev/plugins/*` to `./wp-content/plugins/*`
- `./content-dev/themes/*` to `./wp-content/themes/*`
- `./content-dev/mu-plugins/*` to `./wp-content/mu-plugins/*`
- `./content-dev/languages/*` to `./wp-content/languages/*`
- all dropin files in `./content-dev/` to `./wp-content/`

When the base "source" folder is not found, the step is completely skipped.

The default operation (symlink, and copy on failure) can be changed with the `content-dev-op` option.

`content-dev-op` can be one of *"auto"* (default), "*symlink*", *"copy"*, or *"none"*. The latter means WP Starter will not do anything.

Note for **Windows** users: if symlinking fails, make sure to run the terminal application **as administrator**.



### `VcsIgnoreCheckStep`

When using version control, there are two reasons to keep some paths out of it:

- files that are dynamically generated
- files that contain sensitive data

Considering WP Starter deals with both kinds of files, this step attempts to determine the VCS
software in use (Git, Mercurial, SVN) and whether those files are ignored.

The paths that should be ignored are the vendor folder, the WordPress folder, the WP content
folder, the env file, the generated `wp-config.php` (and the "loader" one, if any), the generated
`index.php` and `wp-cli.yml`, and the environment-specific PHP files in the `env-bootstrap-dir`
folder, if any. Only the paths that actually exist are considered.

When Git is in use, WP Starter can effectively check (via `git check-ignore`) that the
paths are ignored, and it outputs an error listing the paths that are not.

When either Git or Mercurial is in use, and no `.gitignore`/`.hgignore` is found, WP Starter can
create one using a "template" file as a base. In the created file, each path to ignore is listed
on its own line, relative to the project root (folders end with a slash). The `.hgignore` file
uses the `syntax: rootglob` syntax for those paths, which requires Mercurial 4.9+.

When the existing `.gitignore`/`.hgignore` was generated by WP Starter, no further check is done.

In all other cases (VCS not determined, neither Git nor Mercurial, or Mercurial with an `.hgignore`
not generated by WP Starter), WP Starter will output a warning about the paths that should be
ignored. The warning is printed only in "verbose" mode, or when the step is explicitly selected
via the `wpstarter` command.

There are two configurations that control this step:

- `check-vcs-ignore` which can be a boolean or the string "ask". When `false`, none of the checks
  described above happens. When `ask`, WP Starter will ask whether to perform the check.
  Default is `true`.
- `create-vcs-ignore-file` which can be a boolean or the string "ask". When `false`, WP Starter
  will never attempt to write a `.gitignore`/`.hgignore` file, even if not found.
  When `ask`, it will ask before creating the file. Default is `true`.



### `WpCliConfigStep`

This step automatically generates in the project root a [`wp-cli.yml`](https://make.wordpress.org/cli/handbook/config/#config-files) that contains the setting for the WordPress path, allowing WP-CLI commands to be run from the project root without passing the `--path` argument every time (see the WP-CLI [documentation](https://make.wordpress.org/cli/handbook/config/#global-parameters)).

The file also contains an `exec` setting that sets the `WP_CONFIG_PATH` environment variable to the path of the generated `wp-config.php`, so that WP-CLI uses it.

The only setting that affects this step is `wordpress-install-dir`, specific to the [WordPress core installer](https://github.com/johnpbloch/wordpress-core-installer), which tells where WordPress is located.



## Add, replace or remove steps to run

By default, WP Starter runs all the steps, even if some of them are skipped at runtime because the conditions to run them are not met. For example, the dropins step will not run if there are no dropins to install.

WP Starter allows customizing which steps run in different ways:

- by naming steps that should be skipped entirely
- by adding new custom steps
- by replacing some default steps with custom ones

### Skipping steps

To skip some steps, set the `skip-steps` configuration to an array of **step names** to be skipped, for example:

```json
{
    "skip-steps": [
        "index"
    ]
}
```

### Adding custom steps

It is also possible to add completely custom steps. That can be done via the `custom-steps` setting.

It must be a map of unique step names to step classes, for example:

```json
{
    "custom-steps": {
        "custom-step-one": "MyCompany\\MyProject\\StepClassNameOne",
        "custom-step-two": "MyCompany\\MyProject\\StepClassNameTwo"
    }
}
```

Each step name must match what the step class `name()` method returns; otherwise, the step is not run and WP Starter prints an error.

The setting can also be a list of step classes (without names). In that case, the name of each step is the class name without namespace (e.g., `"StepClassNameOne"`), so that only works for steps whose `name()` method returns exactly that.

For how to actually develop the step class, please refer to the [*"Custom Steps Development"* chapter](07-Custom-Steps-Development.md).

Note: the word `config` is reserved, and cannot be used as step name.

### Replacing default steps

Replacing an existing default step is no different from adding a custom step whose name matches the name of the default step.

For example:

```json
{
    "custom-steps": {
        "wpconfig": "MyCompany\\MyProject\\WpConfigBuilder"
    }
}
```



## Extending steps via scripts

Before and after each step, WP Starter allows users to run "scripts", which are nothing more than PHP callbacks (because of JSON limitations, only plain PHP functions or static class methods are supported).

The scripts to run must be added to the `scripts` WP Starter setting, which must be a map from script slugs to arrays of fully qualified callback names.

A slug must be composed of a `pre-` (meaning "before") or `post-` (meaning "after") prefix, followed by the target step slug (custom steps work as well).

```json
{
    "scripts": {
        "pre-wpconfig": [
            "MyCompany\\MyProject\\Scripts::beforeWpConfigStep",
            "AnotherCompany\\AnotherProject\\beforeWpConfigStep"
        ],
        "post-custom-step-one": [
            "MyCompany\\MyProject\\runAfterCustomStepOne"
        ]
    }
}
```

The function signature for script callbacks must be:

```php
function (int $result, Step $step, Locator $locator, Composer $composer);
```

Where:

- `$result` is an integer that can be compared with `WeCodeMore\WpStarter\Step\Step` class constants:
    - `Step::ERROR` - the step failed
    - `Step::SUCCESS` - the step succeeded or was executed
    - `Step::NONE` - the step was not executed/skipped
    
    `$result` is meaningful only for _post_ scripts. For _pre_ scripts, it is always `Step::NONE`. Please note that any check on this value should use a bitmask check, not a direct comparison. In fact, some "composed" steps, e.g., the "dropins" step, might return an integer equal to `Step::SUCCESS | Step::ERROR`, meaning they *partially* succeeded.
- `$step` is the target step object, an instance of `\WeCodeMore\WpStarter\Step\Step`.
- `$locator` is an instance of `WeCodeMore\WpStarter\Util\Locator`, an object that provides instances of other WP Starter objects. The [*"Custom Steps Development"* chapter](07-Custom-Steps-Development.md) has more details about this object.
- `$composer` is an instance of `Composer\Composer`, the main Composer object.

Pre scripts only run if the step is going to run (e.g., they don't run when the step's conditions are not met or the user declined to run an optional step). Post scripts run after the step has run, whatever its result.

### Halting steps from scripts

The value returned by script callbacks is ignored, unless it is an instance of `WeCodeMore\WpStarter\Step\ScriptHaltSignal`. That object can be obtained via one of its static constructors, all accepting a "reason" string that WP Starter prints:

- `ScriptHaltSignal::haltStep($reason)` - when returned by a *pre* script, the step is not run and the remaining scripts for the same step are not run.
- `ScriptHaltSignal::haltStepContinuePropagation($reason)` - when returned by a *pre* script, the step is not run, but the remaining *pre* scripts for the same step still run.
- `ScriptHaltSignal::stopPropagation($reason)` - the remaining scripts (*pre* or *post*) for the same step are not run, but the step itself runs.

Halting a step has no effect when returned by *post* scripts (the step already ran), but `haltStep` still stops the remaining scripts. The same is true for `pre-wpstarter` scripts (see below): they can't prevent the steps from running. Note that a halted step does not count as a failed step, so subsequent steps are run anyway.

### WP Starter scripts

Besides the scripts for the *actual* steps, there is an additional pair of pre/post scripts, `pre-wpstarter` and `post-wpstarter`, that run, respectively, before any step starts and after all the steps are completed.

For this "special" pair of scripts, the step object passed as the second parameter is an instance of `WeCodeMore\WpStarter\Step\Steps`, a sort of "steps runner" that implements the `Step` interface as well. This is especially interesting for the `pre-wpstarter` script, because callbacks attached to it can call the `Steps::addStep()` / `Steps::removeStep()` methods of the passed `Steps` object, adding or removing steps "on the fly".

The `$result` passed to `post-wpstarter` callbacks is always `Step::SUCCESS`, even if some steps failed. Moreover, `post-wpstarter` scripts don't run at all if a "blocking" step failed.



## Listing commands

The command:

```shell
composer wpstarter --list
```

executes nothing but lists all available steps, including custom ones, excluding those disabled in the configuration or explicitly passed using the `--skip` flag.

It can be used in combination with other flags like `--skip`, `--skip-custom`, and `--ignore-skip-config`.

------

**Next:** [A Commented Sample `composer.json`](06-A-Commented-Sample-Composer-Json.md)

---

- [Introduction](01-Introduction.md)
- [Environment Variables](02-Environment-Variables.md)
- [WordPress Integration](03-WordPress-Integration.md)
- [WP Starter Configuration](04-WP-Starter-Configuration.md)
- ***WP Starter Steps***
- [A Commented Sample `composer.json`](06-A-Commented-Sample-Composer-Json.md)
- [Custom Steps Development](07-Custom-Steps-Development.md)
- [Settings Cheat Sheet](08-Settings-Cheat-Sheet.md)
- [Command-line Interface](09-Command-Line-Interface.md)


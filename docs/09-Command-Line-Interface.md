---
title: Command-line Interface
nav_order: 9
---

# Command-line Interface
{: .no_toc }

## Table of contents
{: .no_toc .text-delta }

- TOC
{:toc}

## The `wpstarter` Command

By default, **WP Starter runs every time `composer update` or `composer install` is run**, including the very first time a project's dependencies are installed.

Sometimes it might be desirable to *only* perform WP Starter steps (according to configuration) without also updating Composer dependencies.

This can be done via the `wpstarter` Composer command.

```shell
composer wpstarter
```



## Command Options and Arguments

What's shown above is just the simplest form of the command, which tells WP Starter to run all the steps, including those in the `custom-steps` setting, but skipping those in the `skip-steps` setting.

Running `composer help wpstarter` provides more info about the command options and arguments. The output (stripped of "generic" Composer options) is something like:

```
Description:
  Run WP Starter workflow.

Usage:
  wpstarter [options] -- [<steps>]...
  wpstarter config [<key>]

Arguments:
  steps                     Which steps to run (or to skip).
                            Separate step names with a space.
Options:
      --skip                Enable opt-out mode: provided step names
                            are those to skip, not those to run.
      --skip-custom         Skip any step defined in "custom-steps" setting.
      --ignore-skip-config  Ignore "skip-steps" config.
      --list                List available commands.
```



### Customizing steps to run ("opt-in" mode)

The first thing to notice is that it is possible to pass a list of steps to run by listing them after the command, for example:

```shell
composer wpstarter publishcontentdev wpcliconfig
```

In the example above, only the *"publishcontentdev"* and *"wpcliconfig"* steps would be executed.

### Skip ("opt-out" mode)

By using the `--skip` option, it is possible to run the command in "opt-out" mode: the step names provided to the command are those to be skipped, not those to be run.

This is useful when there are fewer steps to skip than steps to run.

Note that when using this option, one or more step names are required. Running the command with only `--skip` and no step names will make the command fail.

```shell
composer wpstarter --skip publishcontentdev wpcliconfig
```

In the example above, WP Starter would run all the default steps plus all custom steps, skipping *"publishcontentdev"*, *"wpcliconfig"*, and any step listed in the `skip-steps` config.

### Skip custom

Sometimes it might be desirable to only run the default steps, skipping those listed in the `custom-steps` setting.

This could surely be done by using the `--skip` option and listing all the step names present in the config, but there's a simpler way: the `--skip-custom` flag.

For example:

```shell
composer wpstarter --skip-custom
```

The command above would have the same effect as:

```shell
composer wpstarter --skip step-one step-two
```

assuming that "*step-one*" and "*step-two*" are all the steps listed in the `custom-steps` setting.

Note that this flag is ignored when listing one or more steps without using the `--skip` flag. So if the command is run like:

```shell
composer wpstarter step-one --skip-custom
```

"step-one" will be run, even if it is a custom step listed in the `custom-steps` setting.

In general, when listing steps to run (without `--skip`), the explicitly listed steps always run, regardless of `--skip-custom` or the `skip-steps` configuration.

### Ignore skip config

The `--ignore-skip-config` flag tells WP Starter to ignore the `skip-steps` configuration.

It can be used alone:

```shell
composer wpstarter --ignore-skip-config
```

This means: run all the default steps plus the custom steps, no matter what is in the `skip-steps` configuration.

Or it can be used in combination with `--skip` and `--skip-custom`. For example:

```shell
composer wpstarter --ignore-skip-config --skip wpcliconfig
```

means: run all the default steps plus the custom steps, but don't run the *"wpcliconfig"* step. Or even:

```shell
composer wpstarter --ignore-skip-config --skip-custom --skip wpcliconfig
```

which basically means: run all the default steps except *"wpcliconfig"*.

Note that this flag is ignored when listing one or more steps without using the `--skip` flag. When listing steps to run (without `--skip`), the explicitly listed steps always run, regardless of the `skip-steps` configuration. So when cherry-picking the steps to run, `--ignore-skip-config` is implied.

### Note on the simplest command form

The simplest form of the command:

```shell
composer wpstarter
```

has to be considered an "opt-out" form where no steps are selected to be skipped, rather than an "opt-in" form where no steps are selected to run. This is why `--ignore-skip-config` and `--skip-custom` can be used as the only option, even though they are ignored in "opt-in" mode.



## Command-only steps

The step names passed as arguments to the `wpstarter` command in "opt-in" mode must be recognized as valid steps.

This means they are either default steps or steps added to the `custom-steps` configuration.

In both cases, those steps would also run every time Composer installs or updates dependencies, or when the `wpstarter` command is run in its simplest form.

Sometimes, however, it might be desirable to run some steps on demand ("opt-in" mode) but **not** after every Composer install or update.

That can be done by adding steps to the `command-steps` setting. Its format is identical to `custom-steps`, but steps added to `command-steps` **are only taken into account when running the command in "opt-in" mode**, allowing them to be "picked" explicitly.

For example, imagine a custom step that runs `yarn` for each package of type "wordpress-plugin" or "wordpress-theme" from a specific vendor. Such a script could be written without making a WP Starter step, but using WP Starter is convenient because it provides an:

- easy way to access relevant paths
- easy way to find target packages, thanks to the WP Starter `PackageFinder` object
- easy (and OS-agnostic) way to run shell processes via the WP Starter `SystemProcess` object, built on top of [Symfony `Process` component](https://symfony.com/doc/current/components/process.html).

What's relevant here about such a step class would be:

```php
namespace MyCompany\MyProject;

class YarnStep implements \WeCodeMore\WpStarter\Step\Step {
    // ...
    public function name(): string {
        return 'yarn';
    }
    // ...
}
```

By adding this step to the `command-steps` setting like this:

```json
{
    "command-steps": {
        "yarn": "MyCompany\\MyProject\\YarnStep"
    }
}
```

it would be possible to run:

```shell
composer wpstarter yarn
```

to run the step on demand, while the step is ignored when WP Starter runs after Composer install/update, or even when the command is run in "opt-out" mode.

Note that steps in `command-steps` can be combined in "opt-in" mode with other steps, either default or custom. For example:

```shell
composer wpstarter yarn wpcliconfig step-one
```

will run the three steps with no issue.


## Listing commands

```shell
composer wpstarter --list
```

executes nothing but lists all available steps, including custom ones, excluding those disabled in the configuration or explicitly passed using the `--skip` flag.

It can be used in combination with other flags like `--skip`, `--skip-custom`, and `--ignore-skip-config`.



## Printing configuration

The `config` sub-command executes nothing but prints WP Starter configuration as JSON, which is useful for debugging, and for scripts that need to know any of the WP Starter configuration.

```shell
composer wpstarter config [key]
```

If no key is provided, the command prints the whole configuration: every setting, with the value WP Starter actually uses. That means the value after validation, so relative paths are resolved to absolute paths, and the default value for settings that are not configured. Custom settings added by extensions are included as well if a validator is registered for them.

Passing a setting name prints only its value. Use dot notation to reach a value nested in an array setting:

```shell
composer wpstarter config custom-steps.my-step
```

### Printing paths

The special `paths` key prints the paths WP Starter calculated for the project:

```shell
composer wpstarter config paths
```

A single path is printed with `paths.<name>`, where `<name>` is one of `root`, `vendor`, `bin`, `wp`, `wp-parent`, `wp-content`, `wp-starter`, or `templates`:

```shell
composer wpstarter config paths.wp-content
```

### Limitations

- Dots always separate names, so a key for a custom config provided by an extension that contains a dot can not be printed directly via this command.
- Only values that can be encoded as JSON are supported. Any setting added by an extension whose value is a not-JSON-encodable object can not be read via the command.

---

- [Introduction](01-Introduction.md)
- [Environment Variables](02-Environment-Variables.md)
- [WordPress Integration](03-WordPress-Integration.md)
- [WP Starter Configuration](04-WP-Starter-Configuration.md)
- [WP Starter Steps](05-WP-Starter-Steps.md)
- [A Commented Sample `composer.json`](06-A-Commented-Sample-Composer-Json.md)
- [Custom Steps Development](07-Custom-Steps-Development.md)
- [Settings Cheat Sheet](08-Settings-Cheat-Sheet.md)
- ***Command-line Interface***


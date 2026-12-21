---
title: Custom Steps
nav_order: 7
---

# Custom Steps Development
{: .no_toc }

## Table of contents
{: .no_toc .text-delta }

- TOC
{:toc}

## Why custom steps?

It may often be desirable to perform custom operations to automate the setup of websites.

A "natural" solution would be to use shell scripts or simple PHP scripts for this purpose. However, when something beyond the most trivial tasks is required, such solutions become more complex to write, maintain, and reuse.

Moreover, if we write custom steps integrated into WP Starter (and so also into Composer), we are able to:

- access Composer configuration;
- access WP Starter configuration;
- access tools provided by WP Starter;
- easily make the custom step configurable.



## The interface

A custom WP Starter step is nothing more than a class implementing the `WeCodeMore\WpStarter\Step\Step` interface, which is quite simple, having just five methods:

```php
interface Step
{
    const ERROR = 1;
    const SUCCESS = 2;
    const NONE = 4;
    
    public function name(): string;
    
    public function success(): string;
    
    public function error(): string;
    
    public function allowed(Config $config, Paths $paths): bool;
    
    public function run(Config $config, Paths $paths): int;
}
```

- `name()` just has to return a name for the step. It should be all lowercase, without spaces or special characters, so that the WP Starter command can be used to run this step programmatically. The name must match the key used for the step in the `custom-steps` (or `command-steps`) setting; otherwise, WP Starter will not run the step and will print an error. The word `'config'` is reserved and can not be used as step name.
- `success()` and `error()` have to return a feedback message for the user, depending on whether the step execution was successful or not.
- `allowed()` must return true if the step should be run. For example, a step that copies a file will return false in this method if the source file is not found.
- `run()` is where the actual execution of the step happens. This method is never called if `allowed()` returns false, so if some checks are done in that method, there's no need to perform them again or to manually call `allowed()` inside `run()`.
  The method should return one of the interface constants, `Step::SUCCESS` or `Step::ERROR`, depending on whether the step was successful. `Step::NONE` should be returned if the step is aborted for any reason without an outcome that can be considered either successful or erroneous.

The first three methods are very simple and pretty much logicless.

The last two methods receive the same parameters: objects that provide information about the WP Starter and Composer configuration to inform the methods' logic.

### Constructor

WP Starter instantiates step classes by passing two arguments to the constructor: an instance of the WP Starter `Locator` object (see below) and the `Composer\Composer` object. So the constructor of a step class should look like this:

```php
public function __construct(\WeCodeMore\WpStarter\Util\Locator $locator, \Composer\Composer $composer)
```

Having no constructor, or a constructor that only accepts the `Locator`, works as well. If the constructor throws an exception, the step is not run and WP Starter prints an error.

### Other step interfaces

Besides `Step`, WP Starter ships other interfaces (all in the `WeCodeMore\WpStarter\Step` namespace, and all extending `Step`) that a step class can implement to obtain specific behaviors:

- `FileCreationStep` - for steps that create a file. See [*"An example step"*](#an-example-step) below.
- `BlockingStep` - a "marker" interface (no additional methods): when a step implementing it fails, WP Starter does not run the subsequent steps.
- `OptionalStep` - for steps that might ask the user for confirmation before running. Its `askConfirm(Config $config, Io $io): bool` method is called before running the step, and if it returns `false`, the step is skipped and the message returned by its `skipped(): string` method is printed. `askConfirm()` is not called when steps are explicitly selected via the `wpstarter` command (see the [*"Command-line Interface"* chapter](09-Command-Line-Interface.md)).
- `ConditionalStep` - for steps that might not run because of some condition. When `allowed()` returns `false`, the message returned by its `conditionsNotMet(): string` method is used to tell the user why the step did not run.
- `PostProcessStep` - for steps that need to do something after *all* the steps have run. Its `postProcess(Io $io): void` method is called after all the steps have run, whatever the result of the step itself. It is not called if the step did not run (e.g., because its `allowed()` method returned `false`, or because a "pre" script halted it), nor if a "blocking" step failed.

### Config object

The `Config` object (fully qualified name `WeCodeMore\WpStarter\Config\Config`) provides access to all the WP Starter settings, those set in the `extra.wpstarter` object in `composer.json` or in the `wpstarter.json` file (see the [*"WP Starter Configuration"* chapter](04-WP-Starter-Configuration.md)).

Settings are accessed via the `get()` method, and `has()` can be used to check whether a setting exists. The keys are the exact same keys used in the JSON config files, e.g., `$config->get('env-dir')`.

Accessing a value does **not** return the "plain" value as set in the JSON files, but an instance of a `Result` object. This is a wrapper that helps avoid exceptions in case of missing configuration and provides helpers to get or check the "wrapped" value.

The most relevant methods of the `Result` object are:

- `unwrapOrFallback()` - returns the wrapped value or, in case of error or missing value, the fallback passed as argument, or `null`.
- `unwrap()` - returns the wrapped value but throws an exception in case of error (e.g., if the value set in configuration files is not compatible with the expected format).
- `notEmpty()` - returns true if the wrapped value is a non-error, non-null value.
- `is()` - compares the passed argument with the wrapped value and returns true if they match.
- `not()` - compares the passed argument with the wrapped value and returns true if they don't match.
- `either()` - compares all the passed variadic arguments with the wrapped value and returns true if the wrapped value is one of them.

`Result` objects can be created via static constructors:

- `Result::ok($value)` - wraps a valid value.
- `Result::none()` - represents a missing value.
- `Result::error($throwable)` and `Result::errored($message)` - represent an error, either from a `Throwable` object or from an error message.
- `Result::promise($callback)` - a "lazy" result: the callback is called, and its return value is wrapped, only when the value is accessed for the first time.

Those are useful, for example, when adding a validator for a custom setting via the `Config::appendValidator()` method, which accepts the name of the setting and a callback that receives the raw value and returns either the validated value or a `Result` (an exception thrown by the callback makes the setting value an error).

Please note that `Config` also allows writing settings via the `set()` method (`$config->set('my-setting', 'value')`), which is a way to pass data across steps, but only for settings that are not set yet or still have their default value.

### Paths object

The `Paths` object (fully qualified name `WeCodeMore\WpStarter\Util\Paths`) wraps the configuration for all the relevant folders of the project.

It has several methods, one for each path:

- `root()` - returns the project root folder
- `vendor()` - returns the project Composer vendor folder, according to the configuration in `composer.json`
- `bin()` - returns the project Composer bin folder, according to the configuration in `composer.json`
- `wp()` - returns the project WordPress folder, according to the configuration in `composer.json`. This equals `ABSPATH` in the WordPress context.
- `wpParent()` - returns the parent folder of the WordPress folder, which is usually the webroot, and where the WordPress `index.php` is saved. Note that `wp-config.php` is saved by default in the project root (see the [*"WordPress Integration"* chapter](03-WordPress-Integration.md#where-wp-configphp-is-saved)).
- `wpContent()` - returns the project WordPress content folder (which contains plugins, themes...), according to the configuration in `composer.json`.
- `template()` - takes a `$filename` argument and returns the full path of the given file, searching in the WP Starter templates folder, which can be customized in `composer.json` or `wpstarter.json`.

**Each** of the methods accepts a relative path to be appended. For example, if `$paths->wpContent()` returns `/html/my-project/wp-content/`, then `$paths->wpContent('plugins/plugin.php')` will return `/html/my-project/wp-content/plugins/plugin.php`. And so on.

### Locator object

The `Locator` object (fully qualified name `WeCodeMore\WpStarter\Util\Locator`) is passed to step constructors and to script callbacks, and gives access to the objects used by WP Starter.



## Making steps classes autoloadable

When creating custom steps, or even extending steps via scripts, step classes and script callbacks must be autoloadable; otherwise, WP Starter can't run them.

The obvious way to do that is to add entries to the [`autoload`](https://getcomposer.org/doc/01-basic-usage.md#autoloading) setting in `composer.json`. That works, but considering that Composer is used to require WordPress, and that Composer's autoload is loaded on every WordPress request, "polluting" it with things not meant to run in production is probably not a good idea, as the autoloader can have quite a substantial impact on request time.

WP Starter itself registers a custom autoloader just in time before running its steps, and only registers the bare minimum in the `composer.json` autoload, that is, its plugin class and little more.

WP Starter also lets users require a PHP file before running WP Starter steps. This file can then be used to manually require files, declare functions, or register autoloaders.

WP Starter looks for a file named, by default, `"wpstarter-autoload.php"` in the project root, but the path can be configured using the **`autoload`** setting.

For example, in `wpstarter.json`:

```json
{
    "autoload": "./utils/functions.php",
    "scripts": {
        "pre-wpstarter": "MyCompany\\MyProject\\sayHelloBeforeStarting"
    }
}
```

and in `utils/functions.php` inside the project root:

```php
<?php
namespace MyCompany\MyProject;

use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Util\Locator;

function sayHelloBeforeStarting(int $result, Step $step, Locator $locator) {
    $locator->io()->writeCenteredColorBlock('magenta', 'black', "Hello there!\n");
}
```

An even more powerful yet simpler way to obtain autoload for custom steps is via WP Starter extensions.



## WP Starter extensions

Many WP Starter settings allow pointing to local files, including files in packages pulled via Composer. This means that creating Composer packages to extend WP Starter is an effective way to, for example, add shared configuration, custom scripts, and custom steps.

In such packages, especially in custom scripts and steps, it is very likely necessary to use WP Starter objects, which means WP Starter should probably be a dependency.

However, when installing (or updating) Composer packages that declare WP Starter as a dependency, right after Composer finishes the installation (or update), WP Starter kicks in, trying to run its steps.

A special **package type**, **`wpstarter-extension`**, can be used in such packages to avoid that issue: when WP Starter recognizes that the root package has the `wpstarter-extension` type, it does nothing on Composer installation or update.

Moreover, packages of type `wpstarter-extension` can use the `extra.wpstarter-autoload` setting to set up an autoload strategy that is only used when WP Starter performs its tasks, without affecting the regular application autoload.

### WP Starter autoload

The `wpstarter-autoload` setting inside the `extra` setting of packages of type `wpstarter-extension` is modeled on the Composer `autoload` setting, but it supports only a subset of the Composer autoload types:

- `psr-4`
- `files`

For example, a package with a `composer.json` like this:

```json
{
    "name": "my-company/my-wpstarter-extension",
    "type": "wpstarter-extension",
    "require": {
        "wecodemore/wpstarter": "^4"
    },
    "extra": {
        "wpstarter-autoload": {
            "files": [
                "helpers.php"
            ],
            "psr-4": {
                "MyCompany\\WpStarterExtension\\": "src/"
            }
        }
    }
}
```

will make the `helpers.php` file in the package root load right before WP Starter runs its steps, and any PSR-4-compatible class inside its `src/` folder will be available for use.



## An example step

A good way to explain how to build something is by example. Here we show **how to write a custom step for creating an `.htaccess` file** in the webroot.

The step will integrate with the WP Starter configuration and will accept user input via the CLI if necessary.

### The basics

Let's start by creating the class file and implementing the interface.

```php
namespace WPStarter\Examples;

use WeCodeMore\WpStarter\Step\FileCreationStep;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Util\Paths;

class HtaccessStep implements FileCreationStep {
    
    public function name(): string
    {
        return 'build-htaccess';
    }
    
    public function success(): string
    {
        return '.htaccess created successfully.';
    }
    
    public function error(): string
    {
        return '.htaccess creation failed.';
    }
    
    public function targetPath(Paths $paths): string
    {
        return $paths->wpParent('.htaccess');
    }
    
    public function allowed(Config $config, Paths $paths): bool
    {
        return true;
    }
    
    public function run(Config $config, Paths $paths): int
    {
        // TODO
    }
}
```

First of all, notice that the implemented interface is not `Step`, but `FileCreationStep`: another interface provided by WP Starter that must be implemented by steps that create files, which is our case.

That interface extends `Step` by only adding the `targetPath` method, which has to return the full path where the created file will be saved.

Thanks to that method, WP Starter checks if the file exists before even attempting to create it, and tries to overwrite it only if the `prevent-overwrite` WP Starter setting permits it. For example, if `prevent-overwrite` is set to `"ask"`, WP Starter will ask the user for confirmation before overwriting the existing file, and if `prevent-overwrite` is explicitly set not to overwrite `.htaccess`, the entire step will be skipped.

Considering that WP Starter makes sure for us that any overwrite respects user settings, we have no real reason not to run this step. This means the `allowed()` method can just return `true`.

Finally, it's time to build the step routine, that is, the `run()` method.

What we need to do, basically, is write a file. We could surely use plain PHP functions to do it, but WP Starter ships with a `Filesystem` class that makes the job easier by addressing edge cases, nicely handling errors, and so on.

To obtain an instance of this object, we can use the WP Starter `Locator` object, which is always passed as the first argument to step class constructors.

```php
namespace WPStarter\Examples;

use WeCodeMore\WpStarter\Step\FileCreationStep;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Util\Paths;
use WeCodeMore\WpStarter\Util\Locator;

class HtaccessStep implements FileCreationStep {
    
    private $filesystem;
    
    public function __construct(Locator $locator)
    {
        $this->filesystem = $locator->filesystem();
    }
    
    // ...
}
```

Now, we need the content of the file. For readability's sake, we move the file content into a separate private method. Something like this:

```php
    // ...

    public function run(Config $config, Paths $paths): int
    {
        $content = $this->fileContent();
        if ($this->filesystem->writeContent($content, $this->targetPath($paths))) {
            return Step::SUCCESS;
        }
        
        return Step::ERROR;
    }

    private function fileContent(): string
    {
        $content = <<<'HTACCESS'
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} -f [OR]
RewriteCond %{REQUEST_FILENAME} -d
RewriteRule ^ - [L]
RewriteRule ^(wp-(content|admin|includes).*) wordpress/$1 [L]
RewriteRule ^(.*\.php)$ wordpress/$1 [L]
RewriteRule . index.php [L]
</IfModule>        
HTACCESS;
        
        return $content;
    }

	// ...
```

And we are done... Or not?

Looking at the content of the `.htaccess`, notice the following two lines:

```
RewriteRule ^(wp-(content|admin|includes).*) wordpress/$1 [L]
RewriteRule ^(.*\.php)$ wordpress/$1 [L]
```

We are telling Apache that when a URL like `example.com/wp-admin/` is requested, it should be rewritten to `example.com/wordpress/wp-admin/`. This way, even though WordPress is installed in the `/wordpress` subfolder, we can access the WP dashboard without adding the subfolder name to the URL.

This is nice, but the `/wordpress` subfolder is hardcoded here, and it is just the default folder, which could be configured to something different in `composer.json`.

Maybe the project we are targeting now just uses the default, so the step code is fine as is, but if we aim to reuse this step, it is worth adjusting it to take user settings into account.

Basically, we need the relative path from the folder where the `.htaccess` will be placed to the WordPress folder. And we need to take into account the case in which WordPress is placed in the root (this is discouraged but can be done via configuration).

To calculate relative paths, there is a `Filesystem` object provided by Composer (not the same as the WP Starter `Filesystem` object) with a `findShortestPath` method that calculates the relative path between two absolute paths passed as arguments.

That object can also be obtained via the `Locator`:

```php
namespace WPStarter\Examples;

use WeCodeMore\WpStarter\Step\FileCreationStep;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Util\Paths;
use WeCodeMore\WpStarter\Util\Locator;

class HtaccessStep implements FileCreationStep {
    
    private $filesystem;
    private $composerFilesystem;
    
    public function __construct(Locator $locator)
    {
        $this->filesystem = $locator->filesystem();
        $this->composerFilesystem = $locator->composerFilesystem();
    }
    
    // ...
}
```

Now let's add a bit of logic to our `run()` method to calculate the relative path:

```php
    // ...

    public function run(Config $config, Paths $paths): int
    {
        $from = $paths->wpParent('/');
        $to = $paths->wp('/');
        $relative = $from === $to
            ? ''
            : $this->composerFilesystem->findShortestPath($from, $to, true);
        
        $content = $this->fileContent($relative);
            
        if ($this->filesystem->writeContent($content, $this->targetPath($paths))) {
            return Step::SUCCESS;
        }
        
        return Step::ERROR;
    }

    // ...
```

So we are calculating the relative path and passing it to the `fileContent()` method. When the two paths are the same, the relative path is just an empty string.

Finally, in the `fileContent()` method, we can use the relative path passed as argument to dynamically build the file content:

```php
    // ...

    private function fileContent(string $relative): string
    {
        $start = <<<'HTACCESS'
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} -f [OR]
RewriteCond %{REQUEST_FILENAME} -d
RewriteRule ^ - [L]
HTACCESS;
        
        $end = <<<'HTACCESS'
RewriteRule . index.php [L]
</IfModule>      
HTACCESS;
        
        if (!$relative) {
            return "{$start}\n{$end}";
        }
        
        $middle = <<<'HTACCESS'
RewriteRule ^(wp-(content|admin|includes).*) %1$s/$1 [L]
RewriteRule ^(.*\.php)$ %1$s/$1 [L]
HTACCESS;
        
        return $start . "\n" . sprintf($middle, $relative) . "\n" . $end;
    }

	// ...
```

This time we are really done. We have built a flexible step that can be reused in many projects and adapts its output according to the settings.

What's left is to add the step to the `custom-steps` configuration in `extra.wpstarter` or `wpstarter.json`:

```json
{
    "custom-steps": {
        "build-htaccess": "WPStarter\\Examples\\HtaccessStep"
    }
}
```

and to make the class autoloadable, via the [`autoload`](https://getcomposer.org/doc/01-basic-usage.md#autoloading) setting in `composer.json` or via the `autoload` WP Starter file (see [*"Making steps classes autoloadable"*](#making-steps-classes-autoloadable) above for more info about the latter).

Note how the slug in the `"custom-steps"` configuration matches the string returned by the step object `name()` method.

For the record, this is the whole class code we have written:

```php
namespace WPStarter\Examples;

use WeCodeMore\WpStarter\Step\FileCreationStep;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Util\Paths;
use WeCodeMore\WpStarter\Util\Locator;

class HtaccessStep implements FileCreationStep {

    private $filesystem;
    private $composerFilesystem;
    
    public function __construct(Locator $locator)
    {
        $this->filesystem = $locator->filesystem();
        $this->composerFilesystem = $locator->composerFilesystem();
    }
    
    public function name(): string
    {
        return 'build-htaccess';
    }
    
    public function success(): string
    {
        return '.htaccess created successfully.';
    }
    
    public function error(): string
    {
        return '.htaccess creation failed.';
    }
    
    public function targetPath(Paths $paths): string
    {
        return $paths->wpParent('.htaccess');
    }
    
    public function allowed(Config $config, Paths $paths): bool
    {
        return true;
    }
    
    public function run(Config $config, Paths $paths): int
    {
        $from = $paths->wpParent('/');
        $to = $paths->wp('/');
        $relative = $from === $to
            ? ''
            : $this->composerFilesystem->findShortestPath($from, $to, true);
        
        $content = $this->fileContent($relative);
            
        if ($this->filesystem->writeContent($content, $this->targetPath($paths))) {
            return Step::SUCCESS;
        }
        
        return Step::ERROR;
    }
    
    private function fileContent(string $relative): string
    {
        $start = <<<'HTACCESS'
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} -f [OR]
RewriteCond %{REQUEST_FILENAME} -d
RewriteRule ^ - [L]
HTACCESS;
        
        $end = <<<'HTACCESS'
RewriteRule . index.php [L]
</IfModule>      
HTACCESS;
        
        if (!$relative) {
            return "{$start}\n{$end}";
        }
        
        $middle = <<<'HTACCESS'
RewriteRule ^(wp-(content|admin|includes).*) %1$s/$1 [L]
RewriteRule ^(.*\.php)$ %1$s/$1 [L]
HTACCESS;
        
        return $start . "\n" . sprintf($middle, $relative) . "\n" . $end;
    }
}
```

With a pretty simple class, we have implemented a flexible behavior that integrates with the configuration and with the WP Starter workflow (for example, avoiding overwriting, or asking before doing it, based on project settings).

For those who want to explore further, WP Starter also ships a `FileContentBuilder` object (obtained from the `Locator` via its `fileContentBuilder()` method) that can render the content of a file from a "template" file containing placeholders and a set of variables to fill them.

By using that object in combination with the custom templates folder that WP Starter supports via its `templates-dir` setting (or the `Paths::useCustomTemplatesDir()` method), it would be possible to make the step even more flexible, while also making the step class more readable, more "elegant", and quite a bit smaller, since it would not have to deal with the `.htaccess` content inside the class code.



------

**Next:** [Settings Cheat Sheet](08-Settings-Cheat-Sheet.md)

---

- [Introduction](01-Introduction.md)
- [Environment Variables](02-Environment-Variables.md)
- [WordPress Integration](03-WordPress-Integration.md)
- [WP Starter Configuration](04-WP-Starter-Configuration.md)
- [WP Starter Steps](05-WP-Starter-Steps.md)
- [A Commented Sample `composer.json`](06-A-Commented-Sample-Composer-Json.md)
- ***Custom Steps Development***
- [Settings Cheat Sheet](08-Settings-Cheat-Sheet.md)
- [Command-line Interface](09-Command-Line-Interface.md)

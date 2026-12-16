---
title: Settings Cheat Sheet
nav_order: 8
---

# Settings Cheat Sheet

Alphabetically ordered:

|           Key            | Description                                                                                                                                                                                                                                                                                |       Default value        |
|:------------------------:|:-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|:--------------------------:|
|        `autoload`        | PHP file loaded before WP Starter runs its steps.<br />Path to the file, relative to root.                                                                                                                                                                                                 | "./wpstarter-autoload.php" |
|       `cache-env`        | Whether to cache env for WP requests.                                                                                                                                                                                                                                                      |            true            |
|    `check-vcs-ignore`    | Whether to check for VCS-ignored paths.<br>By default `true`; can be set to `false` to skip any check.<br>Can also be set to `"ask"`, in which case WP Starter will ask the user what to do.                                                                                               |            true            |
|     `command-steps`      | Map of custom step names to step classes to be run *only* via the WP Starter command in "opt-in" mode.<br />Values must be step FQCNs, keys the step names, matching what `Step::name()` returns.<br />Given classes must be autoloadable.                                                 |            null            |
|    `content-dev-dir`     | Source folder for "development content".<br />Path to the folder, relative to root.                                                                                                                                                                                                        |      "./content-dev"       |
|     `content-dev-op`     | Operation to perform for "development content",<br />that is, plugins, themes, MU plugins, translations, and dropins shipped with the project.<br />Valid values are "auto", "symlink", "copy", and "none".<br />`true` is the same as "auto", `false` the same as "none".<br />Can also be set to `"ask"`, in which case WP Starter will ask the user what to do. |           "auto"           |
| `create-vcs-ignore-file` | Whether to create a VCS-ignore file if it does not exist.<br/>By default `true`; can be set to `false` to never create it.<br/>Can also be set to `"ask"`, in which case WP Starter will ask the user what to do.                                                                          |            true            |
|      `custom-steps`      | Map of custom step names to custom step classes.<br />Keys must match what `Step::name()` returns.<br />Classes must be autoloadable.                                                                                                                                                      |            null            |
|        `db-check`        | Determines if and how the DB check is done.<br />By default `true`; can be set to `false` to skip any check, or to `"health"` to do a health check using the `mysqlcheck` binary.                                                                                                          |            true            |
|        `dropins`         | Dropin files to place in the WP content folder.<br />Can be local paths or remote URLs.<br />Either an array of sources, or a map of target file names to sources.                                                                                                                         |            null            |
|       `dropins-op`       | Operation to perform for dropins.<br />Valid values are "auto", "symlink", "copy", and "none".<br />`true` is the same as "auto", `false` the same as "none".<br />Can also be set to `"ask"`, in which case WP Starter will ask the user what to do.                                      |           "auto"           |
|    `early-hook-file`     | PHP file that adds callbacks to early hooks.<br />Path to the file, relative to root.                                                                                                                                                                                                      |             ""             |
|   `env-bootstrap-dir`    | Folder where to look for env bootstrap files.<br />Path to the folder, relative to root.                                                                                                                                                                                                   |            null            |
|        `env-dir`         | Folder where to look for the `.env` file.<br />Path to the folder, relative to root.<br />When not set, the project root is used.                                                                                                                                                          |            null            |
|      `env-example`       | How to handle the `.env.example` file. Can be:<br />- `true` (copy default example file to `env-dir`)<br />- `false` (do nothing)<br />- a path, relative to root, of an example file to copy.<br />- a URL of an example file to download.<br />- `"ask"` (user will be asked what to do) |            true            |
|        `env-file`        | Name of the `.env` file.<br />Searched for inside `env-dir`.                                                                                                                                                                                                                               |           ".env"           |
|      `move-content`      | Whether to move default themes and plugins<br />to the project wp-content folder.<br />Can be set to `"ask"`, in which case WP Starter will ask the user what to do.                                                                                                                       |           false            |
|   `prevent-overwrite`    | Paths to protect from overwriting. Can be:<br />- an array of paths, relative to root, which can use glob patterns.<br />- `true` (never overwrite existing files)<br />- `false` or `null` (always overwrite)<br />- `"ask"` (WP Starter will ask for confirmation before *each* overwrite attempt). |            null            |
| `register-theme-folder`  | Whether to register default themes.<br />Can be set to `"ask"`, in which case WP Starter will ask the user what to do.                                                                                                                                                                     |           false            |
|       `require-wp`       | Whether to check that a WP package is required.                                                                                                                                                                                                                                            |            true            |
|        `scripts`         | Scripts to run before or after steps.<br />An object where each key is in the format<br />`"pre-{$step}"` or `"post-{$step}"`<br />and each value is a callback or an array of callbacks.<br />Callbacks must be autoloadable.                                                             |             []             |
|       `skip-steps`       | Array of step *names* to skip.                                                                                                                                                                                                                                                             |            null            |
|     `templates-dir`      | Folder where to look for custom templates.<br />Path relative to root.                                                                                                                                                                                                                     |            null            |
|       `wp-version`       | The WP version to use when WP Starter can't determine the version of the installed WordPress package (e.g., when using a development version).<br />Only relevant when `require-wp` is `true`.                                                                                             |            null            |



------

**Next:** [Command-line Interface](09-Command-Line-Interface.md)

---

- [Introduction](01-Introduction.md)
- [Environment Variables](02-Environment-Variables.md)
- [WordPress Integration](03-WordPress-Integration.md)
- [WP Starter Configuration](04-WP-Starter-Configuration.md)
- [WP Starter Steps](05-WP-Starter-Steps.md)
- [A Commented Sample `composer.json`](06-A-Commented-Sample-Composer-Json.md)
- [Custom Steps Development](07-Custom-Steps-Development.md)
- ***Settings Cheat Sheet***
- [Command-line Interface](09-Command-Line-Interface.md)

A project to test `composer wpstarter` commpand with multiple options. The project:

- Never overwrites existing files (`"prevent-overwrite": true`)
- Has two custom steps `AlphaStep`, and `BetaStep` which is disabled via `"skip-steps"`
- Has a step only available via command: `e2e-gamma`
- Loads steps classes from `wpstarter-autoload.php`
- Is a Git repository with a hand-written `.gitignore`, which does not ignore `wp-cli.yml`

We test:

- Which steps run on `composer install` and `composer update`
- `composer wpstarter <steps>`: only those steps run, even if disabled in the configuration
- `composer wpstarter --skip`, `--skip-custom`, and `--ignore-skip-config`
- `composer wpstarter --list`
- What is ignored and what errors on wrong command input
- "prevent-overwrite" keeps existing files, but missing files are created
- A .gitignore that misses a path is reported but not changed
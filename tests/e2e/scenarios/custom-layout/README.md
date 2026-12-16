A project that moves and customizes everything it can, via `wpstarter.json`:

- The webroot is `./public`, with WordPress in `./public/wp` and content in `./public/content`
- Env vars are in `env/settings.env` and `env/settings.env.preprod`, but `WP_POST_REVISIONS` is 
  also set in the actual environment (`environment.env`)
- The environment is "preprod", a custom name that WP Starter maps to WordPress' "staging"
- PHP files with configuration are in `./config`
- `index.php` is built from a custom template
- Plugins, themes, etc. under development are symlinked from `./dev-content` 
- Dropins and MU plugins come from packages, plus one dropin from a local file
- The env cache is off, and `wp-cli.yml`, which exists already, must not be overwritten

We test:

- Generated files are in the right place, custom template and existing files are respected
- Paths, URLs and table prefix WordPress ends up with
- Which env file or PHP file wins, and the debug settings of a "staging" environment
- MU plugins, dropins and development content are published, and WordPress loads them
- HTTPs detection behind a proxy, and other settings that only exist as env vars
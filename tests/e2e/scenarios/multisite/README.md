A single site installation that is converted into a multisite only by changing env vars, as one
would do in a real WP Starter project:

1. WP-CLI creates the network tables, without changing `wp-config.php`
2. We add the multisite env vars to the env file
3. We flush the env cache
4. We create a second site

`sunrise.php`, a MU plugin, and the theme come from packages.

We test:

- Env vars are enough to enable multisite
- Each site has its own URL, name and pages, even if WP Starter defines `WP_HOME`
- `WP_DEFAULT_THEME` is used for every site
- `sunrise.php` and the MU plugin are published, and WordPress loads them
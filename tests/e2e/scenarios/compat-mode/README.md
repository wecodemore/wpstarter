A project that used an earlier version. That version wrote `wp-config.php` in the webroot, not in
the project root. When WP Starter finds one of its `wp-config.php` files there, it keeps writing
it there: that is "compatibility mode". Moreover:

- Env vars are in `config/app.env` and `config/app.env.local` (`"env-dir", "env-file"`)
- The environment is "Local" (`WORDPRESS_ENV`), but `WP_ENVIRONMENT_TYPE` is "staging"
- An early hooks file turns on the env cache via filter, which is off by default in "local"
- `WP_HOME` is HTTPs
- Only one of the salts keys (`AUTH_KEY`) is in the env file
- The env file has values of every type WP Starter knows, and some invalid values

We test:

- Compatibility mode: where wp-config.php is, and which paths WP Starter uses
- What depends on the WP Starter environment, and what on the WordPress environment type
- Every type of env var, with and without env cache
- The filter to turn on the env cache
- Salts in env files are used, the others are generated
- WP Starter information in Site Health
The simplest possible project, with WP Starter's defaults:

- WordPress goes in `./wordpress`, content in `./wp-content`, and the project root is the webroot
- The only setting is `"register-theme-folder"`
- Env vars are in `.env`, some overridden in `.env.production` (the environment is "production")
- A `production.php` file, next to `.env`, defines a constant

We test:

- Which files WP Starter generates, and which it must not
- A `.gitignore` is created, and it covers everything that should not be committed
- Paths, URLs, database settings and salts WordPress ends up with
- Env vars become PHP constants of the right type, and the right env file wins
- The themes shipped with WordPress are registered and usable
- The env cache: who creates it, how to flush it, and that WordPress works when using it
A project that resembles a container platform project, with no env files:

- All env vars are in the actual environment (`environment.env`), including WPSTARTER_ENV_LOADED,
  which tells WP Starter not to load env files
- An .env.develop file exists, as a decoy: it must be ignored
- There is no `WP_HOME`: WP Starter must calculate it from each request
- WordPress is not a Composer package (`"require-wp": false`)
- WordPress themes and plugins are moved to the content folder (`"move-content": true`)
- The `.env.example` is copied from a custom file
- Tables are checked with mysqlcheck (`"db-check": "health"`)

We test:

- Env vars from the environment become constants, and env files are ignored
- URLs follow the host of the request
- Default themes and plugins are moved, and WordPress finds them
- Debug settings of a "development" environment
- The database check passes
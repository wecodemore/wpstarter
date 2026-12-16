A project that extends WP Starter with its own steps and scripts:

- Configuration is in `config/wpstarter.json`, and `./wpstarter.json` overrides part of it
- New steps: `e2e-htaccess` and `e2e-section-editor` (which edits `wp-config.php`)
- A step replacing the default "index" step
- Steps that must not run: `e2e-skipped` (in "skip-steps"),` e2e-not-allowed` (its `allowed()` is
false), `e2e-halted` (stopped by a script), `e2e-command-only` (in "command-steps")
- `e2e-extension` is a step from a package of type "wpstarter-extension"
- `e2e-runtime-added` is a step that the "pre-wpstarter" script adds
- Scripts before and after some of the steps
- The environment is "local", with env vars in `.env` and `.env.local`

We test:

- Which of the two configuration files wins
- Which steps run, in which order, and that custom steps can create and edit files
- When scripts run, what they receive, and how they can stop a step or other scripts
- Debug settings of a "local" environment, where env is never cached
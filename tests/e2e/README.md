# End-to-End Tests

## Run

From the repository root:

```shell
composer test:e2e
```

This runs test into Docker via docker-compose, both are a requirement to run e2e tests.

Note: Docker services will still be running after the tests. This alos allows to run the tests
multipel times (e.g. with different `--filter`). To stop the containers, and remove network and
volumes run `composer test:e2e:stop`.

## Scenarios

Each folder in `scenarios/` has:

- `project/`: the project WP Starter runs on
- `environment.env`, optional: env vars to simulate real environment in the tests
- `README.md`: A description of the project, and what tests are executed on it

| Scenario | In short |
|---|---|
| `actual-environment` | No env files, no `WP_HOME`, WordPress not installed by Composer |
| `cli-commands` | `composer wpstarter` and all its options |
| `compat-mode` | `wp-config.php` in the webroot, every type of env var |
| `content-and-ask` | Content from packages, files and URLs, default answers to questions |
| `custom-layout` | Webroot in `./public`, everything customized in `wpstarter.json` |
| `custom-steps` | Steps and scripts from the project and from an extension package |
| `multisite` | A network with 2 sites, enabled via env vars |
| `root-layout` | The simplest project, with WP Starter's defaults |

## Cases

The `cases/` folder contains the PHPUnit test case classes, including the abstract 
`EndToEndTestCase.php` that contains the shared code and custom assertions that all other test cases
extend.
Excluding the abstract case, each test case references to one scenario in the `scenarios/` folder,
and the target scenario is returned from the static `targetScenario()` method that is defined as 
`abstract` in the base `EndToEndTestCase` class.

## Docker

The `docker/` folder contains the docker-compose setup, and the custom Dockerfile.
By default the tests are executed on a PHP 8.4 container, to use another PHP version, set the 
`PHP_VERSION` env var.

## Writing tests

- `setUpBeforeClass()` installs the project, once for all the tests in the class. Each test needs to
  build the status it needs. Project status is shared with all tests, unless reset in `setUp()` or 
  `tearDown()` methods, which do notexists in all tests cases.
- `EndToEndTestCase.php` has the shared code: `shell()` runs a command in the project
- The web server is PHP's built-in one, so `.htaccess` files are ignored. It runs on the host in the
  `HOST` constant of the test class, which must be listed in `docker-compose.yml`.
- The repository is mounted in the container at `/wpstarter`, read-only, and projects require
  WP Starter from there via a Composer `path` repository.
- The PHP container contaisn Composer and requires Symfony Process and HTTP Client components. The
  latter is not a project dependency, so opening the test cases in the IDE will report a missing
  dependency. This also means that the tests assume the provided Docker setup, and will not work
  outside of it.

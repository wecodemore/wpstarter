# Mutation Tests

## Run

From the repository root:

```shell
composer test:mutation
```

This runs Infection in Docker via docker-compose, both are a requirement.

**Do not run Infection directly on your machine.** WP Starter writes, moves, and deletes files, and
its mutated code does that in unexpected places, including outside the repository.

## Docker

The `docker/` folder contains the docker-compose setup, the custom Dockerfile, and its entrypoint.

- The repository is mounted read-only. It is copied inside the container, where dependencies are
  installed, and the copy is discarded when the container stops. Only the `build/` folder, which is
  git-ignored is mounted as writebale in the container, and this is where infection from the 
  container will write logs.
- Infection is not in the project's `composer.json`. The entrypoint adds it, and allows its Composer
  plugin, in the container's copy.
- Results saved in `build/infection` (git-ignored) as HTML, plus a plain text summary.
- By default PHP 8.4 is used, to use another version (8.3 or newer), set the `PHP_VERSION` env var.

Composer cache is kept in a Docker volume. To remove it:

```shell
composer test:mutation:down
```

## Configuration

Infection is configured in `infection.json5`, in `tests/mutation` folder. Paths in it are relative
to the file.

The "Mutation tests" GitHub workflow uses the same configuration, but not this Docker setup: it uses
infection from `shivammathur/setup-php`'s `tools`.
In both `docker/entrypoint.sh` and `.github/workflows/php-mutation.yml` Infection is required
without specifying a version, so it gets last stable, and there's no need to update both files to
get latest version.

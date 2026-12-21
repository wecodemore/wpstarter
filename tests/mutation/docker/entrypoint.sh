#!/bin/sh

set -e

# The repository is mounted read-only: work on a copy that is discarded with the container.
# Only what is needed is copied, so the host's "vendor" and "composer.lock" are not used.
# Infection's configuration is copied as part of the "tests" folder.
cd /wpstarter
cp -R composer.json phpunit.xml.dist phpstan.neon.dist src templates tests /app/

cd /app

# Infection is not a dependency of the project, it is only added to this copy
composer config allow-plugins.infection/extension-installer true
composer require infection/infection --dev --no-update --quiet
composer install --no-progress --quiet

exec php ./vendor/infection/infection/bin/infection \
    --configuration=tests/mutation/infection.json5 \
    --threads=max \
    --show-mutations=max \
    "$@"

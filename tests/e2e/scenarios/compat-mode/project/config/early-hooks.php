<?php

const E2E_EARLY_HOOKS_LOADED = true;

add_filter(
    'wpstarter.skip-cache-env',
    static function (bool $skip, string $envType): bool {
        $args = json_encode(['skip' => $skip, 'env' => $envType]);
        file_put_contents(dirname(__DIR__) . '/.e2e-skip-cache-env.json', $args);

        return false;
    },
    10,
    2
);

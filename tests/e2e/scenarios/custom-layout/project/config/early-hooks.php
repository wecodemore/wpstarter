<?php

const E2E_EARLY_HOOKS_LOADED = true;

define('E2E_EARLY_HOOKS_AFTER_ENV_PHP', defined('E2E_ENV_PHP_FILE'));

add_filter('pre_option_blogdescription', static fn () => 'Set by the early hooks file');

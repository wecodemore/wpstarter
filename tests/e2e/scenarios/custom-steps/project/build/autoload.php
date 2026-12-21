<?php

// Loaded by WP Starter before "autoload" setting, Not in Composer autoload.

require_once __DIR__ . '/src/StepsLogger.php';
require_once __DIR__ . '/src/MarkerStep.php';
require_once __DIR__ . '/src/Scripts.php';

spl_autoload_register(
    static function (string $class): void {
        $prefix = 'WpStarterEndToEnd\\CustomSteps\\';
        if (str_starts_with($class, $prefix)) {
            $file = __DIR__ . '/src/' . substr($class, strlen($prefix)) . '.php';
            is_file($file) and require_once $file;
        }
    }
);

<?php

/**
 * Plugin Name: WP Starter MU plugins loader
 * Description: Loads MU plugins installed by Composer in subfolders.
 */

declare(strict_types=1);

/** @param list<string> $muPluginsList */
(static function (array $muPluginsList): void {

    if (!function_exists('add_filter')) {
        return;
    }

    $muPlugins = [];
    foreach ($muPluginsList as $muPlugin) {
        $muPlugin = trim($muPlugin);
        /** @var string $baseDir */
        $baseDir = defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : __DIR__;
        if (($muPlugin !== '') && is_file("{$baseDir}/{$muPlugin}")) {
            $muPlugins[$muPlugin] = "{$baseDir}/{$muPlugin}";
        }
    }

    add_filter(
        'plugins_list',
        static function (mixed $plugins) use ($muPlugins): mixed {
            if (!is_array($plugins) || !is_array($plugins['mustuse'] ?? null)) {
                return $plugins;
            }

            foreach ($muPlugins as $key => $file) {
                $data = (array) get_plugin_data($file, false, false);
                if (($data['Name'] ?? '') === '') {
                    $data['Name'] = basename(dirname($file));
                }
                $plugins['mustuse'][$key] = $data;
            }
            uasort($plugins['mustuse'], '_sort_uname_callback');

            return $plugins;
        }
    );

    add_filter(
        'plugin_row_meta',
        static function (mixed $meta, mixed $file) use ($muPlugins): mixed {
            if (is_array($meta) && is_string($file) && isset($muPlugins[$file])) {
                $meta[] = 'Loaded by WP Starter';
            }
            return $meta;
        },
        10,
        2
    );

    $loader = static function (string $filepath): void {
        require_once $filepath;
    };
    foreach ($muPlugins as $muPluginPath) {
        $loader($muPluginPath);
        do_action('mu_plugin_loaded', $muPluginPath);
    }
})(explode(',', '{{{MU_PLUGINS_LIST}}}'));

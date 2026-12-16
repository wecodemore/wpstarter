<?php

namespace WpStarterE2e\Cli;

use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Util\Locator;

/**
 * Records which steps ran, as one JSON line per step in e2e-log/events.jsonl.
 *
 * Default steps are tracked by "post-*" scripts (which only run for processed steps), custom
 * steps record themselves.
 */
final class Tracker
{
    public static function ran(int $result, Step $step, Locator $locator): void
    {
        self::record($locator, $step->name(), $result, 'script');
    }

    public static function record(Locator $locator, string $step, int $result, string $via = 'step'): void
    {
        $config = $locator->config();
        $flag = static fn (string $name): bool => $config->get($name)->is(true);

        $event = [
            'step' => $step,
            'result' => $result,
            'via' => $via,
            'composer-install' => $flag('is-composer-install'),
            'composer-update' => $flag('is-composer-update'),
            'command' => $flag('is-wpstarter-command'),
            'selected-command' => $flag('is-wpstarter-selected-command'),
        ];

        $dir = $locator->paths()->root('e2e-log');
        is_dir($dir) or mkdir($dir, 0777, true);
        file_put_contents("{$dir}/events.jsonl", json_encode($event) . "\n", FILE_APPEND);
    }
}

<?php

namespace WpStarterEndToEnd\Extension;

use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Step\Steps;
use WeCodeMore\WpStarter\Util\Locator;

function record(Locator $locator, string $type, string $name, array $data = []): void
{
    $isCommand = $locator->config()->get('is-wpstarter-command')->is(true);
    $event = array_merge(
        ['type' => $type, 'name' => $name, 'mode' => $isCommand ? 'command' : 'composer'],
        $data
    );

    $dir = $locator->paths()->root('e2e-log');
    is_dir($dir) or mkdir($dir, 0777, true);
    file_put_contents("{$dir}/events.jsonl", json_encode($event) . "\n", FILE_APPEND);
}

/**
 * Used as "post-wpstarter" script.
 */
function afterWpStarter(int $result, Step $step, Locator $locator): void
{
    record($locator, 'script', 'afterWpStarter', [
        'step' => $step->name(),
        'result' => $result,
        'is_steps_runner' => $step instanceof Steps,
    ]);
}

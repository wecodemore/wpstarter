<?php

namespace WpStarterEndToEnd\CustomSteps;

use WeCodeMore\WpStarter\Util\Locator;

final class StepsLogger
{
    /**
     * @param Locator $locator
     * @param string $type
     * @param string $name
     * @param array $data
     * @return void
     */
    public static function write(Locator $locator, string $type, string $name, array $data = []): void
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
}

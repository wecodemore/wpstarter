<?php

namespace WpStarterE2e\Cli;

use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Util\Locator;
use WeCodeMore\WpStarter\Util\Paths;

/**
 * A step that only records that it ran.
 */
abstract class TrackedStep implements Step
{
    public function __construct(private Locator $locator)
    {
    }

    public function allowed(Config $config, Paths $paths): bool
    {
        return true;
    }

    public function run(Config $config, Paths $paths): int
    {
        Tracker::record($this->locator, $this->name(), Step::SUCCESS);

        return Step::SUCCESS;
    }

    public function success(): string
    {
        return "{$this->name()} ran.";
    }

    public function error(): string
    {
        return "{$this->name()} failed.";
    }
}

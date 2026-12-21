<?php

namespace WpStarterEndToEnd\CustomSteps;

use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Util\Locator;
use WeCodeMore\WpStarter\Util\Paths;

abstract class MarkerStep implements Step
{
    /**
     * @param Locator $locator
     */
    public function __construct(protected Locator $locator)
    {
    }

    /**
     * @return string
     */
    public function success(): string
    {
        return "{$this->name()} ran.";
    }

    /**
     * @return string
     */
    public function error(): string
    {
        return "{$this->name()} failed.";
    }

    /**
     * @param Config $config
     * @param Paths $paths
     * @return bool
     */
    public function allowed(Config $config, Paths $paths): bool
    {
        return true;
    }

    /**
     * @param Config $config
     * @param Paths $paths
     * @return int
     */
    public function run(Config $config, Paths $paths): int
    {
        StepsLogger::write($this->locator, 'step', $this->name());

        return self::SUCCESS;
    }
}

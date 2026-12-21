<?php

namespace WpStarterEndToEnd\Extension;

use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Util\Locator;
use WeCodeMore\WpStarter\Util\Paths;

/**
 * Autoloaded via the "wpstarter-autoload" PSR-4 setting of this extension package.
 */
final class ExtensionStep implements Step
{
    public function __construct(private Locator $locator)
    {
    }

    public function name(): string
    {
        return 'e2e-extension';
    }

    public function success(): string
    {
        return 'e2e-extension ran.';
    }

    public function error(): string
    {
        return 'e2e-extension failed.';
    }

    public function allowed(Config $config, Paths $paths): bool
    {
        return true;
    }

    public function run(Config $config, Paths $paths): int
    {
        record($this->locator, 'step', $this->name());

        return self::SUCCESS;
    }
}

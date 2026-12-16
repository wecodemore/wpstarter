<?php

namespace WpStarterEndToEnd\CustomSteps;

use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Step\ConditionalStep;
use WeCodeMore\WpStarter\Util\Paths;

/**
 * allowed() is false: neither the step nor its pre- scripts must run.
 */
final class NotAllowedStep extends MarkerStep implements ConditionalStep
{
    public function name(): string
    {
        return 'e2e-not-allowed';
    }

    public function allowed(Config $config, Paths $paths): bool
    {
        return false;
    }

    public function conditionsNotMet(): string
    {
        return 'not allowed in e2e tests';
    }
}

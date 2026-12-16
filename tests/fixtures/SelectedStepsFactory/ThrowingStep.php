<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Fixtures\SelectedStepsFactory;

use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Util\Paths;

class ThrowingStep implements Step
{
    public function __construct()
    {
        throw new \RuntimeException('Throwing step constructor failure.');
    }

    public function name(): string
    {
        return 'throwing';
    }

    public function allowed(Config $config, Paths $paths): bool
    {
        return true;
    }

    public function run(Config $config, Paths $paths): int
    {
        return Step::NONE;
    }

    public function error(): string
    {
        return '';
    }

    public function success(): string
    {
        return '';
    }
}

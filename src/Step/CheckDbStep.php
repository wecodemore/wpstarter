<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Step;

use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Env\WordPressEnvBridge;
use WeCodeMore\WpStarter\Util\DbChecker;
use WeCodeMore\WpStarter\Util\Locator;
use WeCodeMore\WpStarter\Util\Paths;

/**
 * Checks DB status.
 */
final class CheckDbStep implements ConditionalStep
{
    public const NAME = 'checkdb';

    private readonly DbChecker $checker;
    private readonly WordPressEnvBridge $env;
    private string $reason = '';

    /**
     * @param Locator $locator
     */
    public function __construct(Locator $locator)
    {
        $this->checker = $locator->dbChecker();
        $this->env = $locator->env();
    }

    /**
     * @return string
     */
    public function name(): string
    {
        return self::NAME;
    }

    /**
     * @param Config $config
     * @param Paths $paths
     * @return bool
     */
    public function allowed(Config $config, Paths $paths): bool
    {
        $check = $config->get(Config::DB_CHECK)->unwrapOrFallback(false);

        if ($check === false) {
            $this->reason = sprintf('disabled via "%s" config', Config::DB_CHECK);

            return false;
        }

        $env = $this->env->readMany('DB_NAME', 'DB_USER');
        if ((($env['DB_NAME'] ?? '') === '') || (($env['DB_USER'] ?? '') === '')) {
            $this->reason = 'DB credentials not found';

            return false;
        }

        if ($this->checker->hasChecked()) {
            $this->reason = 'already checked';

            return false;
        }

        return true;
    }

    /**
     * @return string
     */
    public function skipped(): string
    {
        return 'DB check skipped.';
    }

    /**
     * @param Config $config
     * @param Paths $paths
     * @return int
     */
    public function run(Config $config, Paths $paths): int
    {
        return $this->checker->check() ? self::SUCCESS : self::ERROR;
    }

    /**
     * @return string
     */
    public function error(): string
    {
        return $this->checker->error();
    }

    /**
     * @return string
     */
    public function success(): string
    {
        return $this->checker->success();
    }

    /**
     * @return string
     */
    public function conditionsNotMet(): string
    {
        return $this->reason;
    }
}

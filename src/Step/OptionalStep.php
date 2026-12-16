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
use WeCodeMore\WpStarter\Io\Io;

/**
 * Optional steps, depending on settings this step can be skipped based on user interaction.
 */
interface OptionalStep extends Step
{
    public const ASK = 'ask';

    /**
     * Ask a confirmation and return result.
     *
     * To actually display the question on screen, use `$io->confirm()`.
     * @param  Config $config
     * @param  Io $io
     * @return bool
     *
     * @see Io::askConfirm()
     */
    public function askConfirm(Config $config, Io $io): bool;

    /**
     * The message that should be printed when users say they want to skip this step.
     *
     * @return string
     */
    public function skipped(): string;
}

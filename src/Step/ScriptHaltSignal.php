<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Step;

final readonly class ScriptHaltSignal
{
    /**
     * @param string $reason
     * @return ScriptHaltSignal
     */
    public static function stopPropagation(string $reason): ScriptHaltSignal
    {
        return new self($reason, propagationStopped: true, stepHalted: false);
    }

    /**
     * @param string $reason
     * @return ScriptHaltSignal
     */
    public static function haltStep(string $reason): ScriptHaltSignal
    {
        return new self($reason, propagationStopped: true, stepHalted: true);
    }

    /**
     * @param string $reason
     * @return ScriptHaltSignal
     */
    public static function haltStepContinuePropagation(string $reason): ScriptHaltSignal
    {
        return new self($reason, propagationStopped: false, stepHalted: true);
    }

    /**
     * @param string $reason
     * @param bool $propagationStopped
     * @param bool $stepHalted
     */
    private function __construct(
        private string $reason,
        private bool $propagationStopped,
        private bool $stepHalted
    ) {
    }

    /**
     * @return string
     */
    public function reason(): string
    {
        return $this->reason;
    }

    /**
     * @return bool
     */
    public function isPropagationStopped(): bool
    {
        return $this->propagationStopped;
    }

    /**
     * @return bool
     */
    public function isStepHalted(): bool
    {
        return $this->stepHalted;
    }
}

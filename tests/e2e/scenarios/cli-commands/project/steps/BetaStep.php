<?php

namespace WpStarterE2e\Cli;

/**
 * Beta: a custom step disabled by "skip-steps".
 */
final class BetaStep extends TrackedStep
{
    public function name(): string
    {
        return 'BetaStep';
    }
}

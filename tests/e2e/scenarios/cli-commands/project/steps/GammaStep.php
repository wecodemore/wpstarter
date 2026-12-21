<?php

namespace WpStarterE2e\Cli;

/**
 * Gamma: a command-only step.
 */
final class GammaStep extends TrackedStep
{
    public function name(): string
    {
        return 'e2e-gamma';
    }
}

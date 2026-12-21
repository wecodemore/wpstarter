<?php

namespace WpStarterE2e\Cli;

/**
 * Alpha: a custom step configured by class name only.
 */
final class AlphaStep extends TrackedStep
{
    public function name(): string
    {
        // "custom-steps" as a list: the step name is the class basename.
        return 'AlphaStep';
    }
}

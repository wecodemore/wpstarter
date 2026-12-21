<?php

namespace WpStarterEndToEnd\CustomSteps;

final class CommandOnlyStep extends MarkerStep
{
    public function name(): string
    {
        return 'e2e-command-only';
    }
}

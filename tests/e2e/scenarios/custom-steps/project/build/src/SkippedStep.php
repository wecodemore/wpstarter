<?php

namespace WpStarterEndToEnd\CustomSteps;

final class SkippedStep extends MarkerStep
{
    public function name(): string
    {
        return 'e2e-skipped';
    }
}

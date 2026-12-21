<?php

namespace WpStarterEndToEnd\CustomSteps;

final class HaltedStep extends MarkerStep
{
    public function name(): string
    {
        return 'e2e-halted';
    }
}

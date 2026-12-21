<?php

namespace WpStarterEndToEnd\CustomSteps;

use WeCodeMore\WpStarter\Step\ScriptHaltSignal;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Step\Steps;
use WeCodeMore\WpStarter\Util\Locator;

final class Scripts
{
    /**
     * @param int $result
     * @param Step $step
     * @param Locator $locator
     * @return void
     */
    public static function preWpStarter(int $result, Step $step, Locator $locator): void
    {
        self::record(
            __FUNCTION__,
            $result,
            $step,
            $locator,
            ['is_steps_runner' => $step instanceof Steps]
        );

        if ($step instanceof Steps) {
            $step->addStep(new RuntimeAddedStep($locator));
        }
    }

    /**
     * @param int $result
     * @param Step $step
     * @param Locator $locator
     * @return void
     */
    public static function pre(int $result, Step $step, Locator $locator): void
    {
        self::record(__FUNCTION__, $result, $step, $locator);
    }

    /**
     * @param int $result
     * @param Step $step
     * @param Locator $locator
     * @return void
     */
    public static function post(int $result, Step $step, Locator $locator): void
    {
        self::record(__FUNCTION__, $result, $step, $locator);
    }

    /**
     * @param int $result
     * @param Step $step
     * @param Locator $locator
     * @return ScriptHaltSignal
     */
    public static function haltStep(int $result, Step $step, Locator $locator): ScriptHaltSignal
    {
        self::record(__FUNCTION__, $result, $step, $locator);

        return ScriptHaltSignal::haltStep('e2e halts this step');
    }

    /**
     * @param int $result
     * @param Step $step
     * @param Locator $locator
     * @return ScriptHaltSignal
     */
    public static function stopPropagation(int $result, Step $step, Locator $locator): ScriptHaltSignal
    {
        self::record(__FUNCTION__, $result, $step, $locator);

        return ScriptHaltSignal::stopPropagation('e2e stops other scripts');
    }

    /**
     * @param string $callback
     * @param int $result
     * @param Step $step
     * @param Locator $locator
     * @param array $data
     * @return void
     */
    private static function record(
        string $callback,
        int $result,
        Step $step,
        Locator $locator,
        array $data = []
    ): void {

        $data = array_merge(['step' => $step->name(), 'result' => $result], $data);

        StepsLogger::write($locator, 'script', $callback, $data);
    }
}

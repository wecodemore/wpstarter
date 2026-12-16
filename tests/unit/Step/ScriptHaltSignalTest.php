<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Step;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Step\ScriptHaltSignal;
use WeCodeMore\WpStarter\Tests\TestCase;

#[CoversClass(ScriptHaltSignal::class)]
class ScriptHaltSignalTest extends TestCase
{
    #[Test]
    #[DataProvider('provideFactories')]
    public function factoriesSetFlags(
        string $factory,
        bool $propagationStopped,
        bool $stepHalted
    ): void {

        /** @var callable(string): ScriptHaltSignal $callback */
        $callback = [ScriptHaltSignal::class, $factory];
        $signal = $callback('Some reason');

        static::assertSame('Some reason', $signal->reason());
        static::assertSame($propagationStopped, $signal->isPropagationStopped());
        static::assertSame($stepHalted, $signal->isStepHalted());
    }

    /**
     * @return iterable<string, array{string, bool, bool}>
     */
    public static function provideFactories(): iterable
    {
        yield 'stop propagation' => ['stopPropagation', true, false];
        yield 'halt step' => ['haltStep', true, true];
        yield 'halt step, continue propagation' => ['haltStepContinuePropagation', false, true];
    }
}

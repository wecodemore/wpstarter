<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Step;

use Composer\Composer;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Io\Io;
use WeCodeMore\WpStarter\Step\BlockingStep;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Step\Steps;
use WeCodeMore\WpStarter\Tests\DummyStep;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Tests\TestIo;
use WeCodeMore\WpStarter\Util\Paths;

class StepsTest extends TestCase
{
    /**
     * @return array<string, array{bool}>
     */
    public static function modesDataProvider(): array
    {
        return [
            'command mode' => [true],
            'composer mode' => [false],
        ];
    }

    /**
     * @test
     * @dataProvider modesDataProvider
     */
    public function testRunReturnsSuccessWhenAllStepsSucceed(bool $commandMode): void
    {
        $steps = $this->factorySteps($commandMode);
        $steps->addStep($this->factoryDummyStep('one', true));

        $result = $steps->run($this->factoryConfig(), $this->factoryPaths());

        static::assertSame(Step::SUCCESS, $result);
        static::assertNull($steps->failedBlockingStep());
    }

    /**
     * @test
     * @dataProvider modesDataProvider
     */
    public function testRunReturnsErrorWhenNonBlockingStepFails(bool $commandMode): void
    {
        $steps = $this->factorySteps($commandMode);
        $steps->addStep(
            $this->factoryDummyStep('one', false),
            $this->factoryDummyStep('two', true)
        );

        $result = $steps->run($this->factoryConfig(), $this->factoryPaths());

        static::assertSame(Step::ERROR, $result);
        static::assertNull($steps->failedBlockingStep());
    }

    /**
     * @test
     * @dataProvider modesDataProvider
     */
    public function testRunReturnsErrorAndStopsWhenBlockingStepFails(bool $commandMode): void
    {
        $after = $this->factoryDummyStep('after', true);
        $steps = $this->factorySteps($commandMode);
        $steps->addStep($this->factoryDummyStep('blocking', false, true), $after);

        $result = $steps->run($this->factoryConfig(), $this->factoryPaths());

        static::assertSame(Step::ERROR, $result);
        static::assertSame('blocking', $steps->failedBlockingStep());
        static::assertFalse($after->ran);
    }

    /**
     * @test
     * @dataProvider modesDataProvider
     */
    public function testRunReturnsErrorAndStopsWhenBlockingStepThrows(bool $commandMode): void
    {
        $blocking = new class extends DummyStep implements BlockingStep {
            public function run(Config $config, Paths $paths): int
            {
                throw new \RuntimeException('Something went wrong.');
            }
        };
        $blocking->name = 'blocking';

        $after = $this->factoryDummyStep('after', true);
        $steps = $this->factorySteps($commandMode);
        $steps->addStep($blocking, $after);

        $result = $steps->run($this->factoryConfig(), $this->factoryPaths());

        static::assertSame(Step::ERROR, $result);
        static::assertSame('blocking', $steps->failedBlockingStep());
        static::assertFalse($after->ran);
    }

    /**
     * @test
     * @dataProvider modesDataProvider
     */
    public function testBlockingStepWithPartialErrorDoesNotStopRun(bool $commandMode): void
    {
        $blocking = new class extends DummyStep implements BlockingStep {
            public function run(Config $config, Paths $paths): int
            {
                return Step::SUCCESS | Step::ERROR;
            }
        };
        $blocking->name = 'blocking';

        $after = $this->factoryDummyStep('after', true);
        $steps = $this->factorySteps($commandMode);
        $steps->addStep($blocking, $after);

        $result = $steps->run($this->factoryConfig(), $this->factoryPaths());

        static::assertSame(Step::ERROR, $result);
        static::assertNull($steps->failedBlockingStep());
        static::assertTrue($after->ran);
    }

    /**
     * @test
     * @dataProvider modesDataProvider
     */
    public function testSuccessfulBlockingStepIsNotReportedAsFailed(bool $commandMode): void
    {
        $steps = $this->factorySteps($commandMode);
        $steps->addStep($this->factoryDummyStep('blocking', true, true));

        $result = $steps->run($this->factoryConfig(), $this->factoryPaths());

        static::assertSame(Step::SUCCESS, $result);
        static::assertNull($steps->failedBlockingStep());
    }

    /**
     * @param bool $commandMode
     * @return Steps
     */
    private function factorySteps(bool $commandMode): Steps
    {
        $locator = $this->factoryLocator(
            $this->factoryConfig(),
            $this->factoryPaths(),
            new Io(new TestIo())
        );

        $composer = \Mockery::mock(Composer::class);

        return $commandMode
            ? Steps::commandMode($locator, $composer)
            : Steps::composerMode($locator, $composer);
    }

    /**
     * @param string $name
     * @param bool $success
     * @param bool $blocking
     * @return DummyStep
     */
    private function factoryDummyStep(string $name, bool $success, bool $blocking = false): DummyStep
    {
        $step = $blocking
            ? new class extends DummyStep implements BlockingStep {
            }
            : new DummyStep();
        $step->name = $name;
        $step->success = $success;

        return $step;
    }
}

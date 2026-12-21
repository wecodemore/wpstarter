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
use WeCodeMore\WpStarter\Step\StepsRunStatus;
use WeCodeMore\WpStarter\Tests\TestCase;

#[CoversClass(StepsRunStatus::class)]
class StepsRunStatusTest extends TestCase
{
    #[Test]
    public function initializeCreatesIdleStatus(): void
    {
        $status = StepsRunStatus::inititalize();

        $this->assertState($status);
    }

    #[Test]
    public function startSetsRunning(): void
    {
        $status = StepsRunStatus::inititalize()->start();

        $this->assertState($status, running: true);
    }

    #[Test]
    public function runningStepsLifecycle(): void
    {
        $running = StepsRunStatus::inititalize()->start();

        $steps = $running->startRunningSteps();
        $this->assertState($steps, running: true, runningSteps: true);

        $done = $steps->doneRunningSteps();
        $this->assertState($done, running: true);
    }

    #[Test]
    public function preScriptsLifecycle(): void
    {
        $running = StepsRunStatus::inititalize()->start();

        $pre = $running->startPreScripts();
        $this->assertState($pre, running: true, runningPre: true);

        $done = $pre->donePreScripts();
        $this->assertState($done, running: true);
    }

    #[Test]
    public function postScriptsLifecycle(): void
    {
        $running = StepsRunStatus::inititalize()->start();

        $post = $running->startPostScripts();
        $this->assertState($post, running: true, runningPost: true);

        $done = $post->donePostScripts();
        $this->assertState($done, running: true);
    }

    #[Test]
    public function fullRunLifecycle(): void
    {
        $status = StepsRunStatus::inititalize()
            ->start()
            ->startPreScripts()
            ->donePreScripts()
            ->startRunningSteps()
            ->withError()
            ->doneRunningSteps()
            ->startPostScripts()
            ->donePostScripts()
            ->stop();

        $this->assertState($status, stopped: true, completed: true, errors: 1);
    }

    #[Test]
    public function doneFlagsOnlyRemoveTheirOwnFlag(): void
    {
        $status = StepsRunStatus::inititalize()
            ->start()
            ->startPreScripts()
            ->startPostScripts();

        $this->assertState($status, running: true, runningPre: true, runningPost: true);

        $this->assertState($status->donePreScripts(), running: true, runningPost: true);
        $this->assertState($status->donePostScripts(), running: true, runningPre: true);
    }

    #[Test]
    public function transitionsAreImmutable(): void
    {
        $idle = StepsRunStatus::inititalize();
        $running = $idle->start();
        $steps = $running->startRunningSteps();
        $errored = $steps->withError();
        $stopped = $errored->stop();

        static::assertNotSame($idle, $running);
        static::assertNotSame($running, $steps);
        static::assertNotSame($steps, $errored);
        static::assertNotSame($errored, $stopped);

        $this->assertState($idle);
        $this->assertState($running, running: true);
        $this->assertState($steps, running: true, runningSteps: true);
        $this->assertState($errored, running: true, runningSteps: true, errors: 1);
        $this->assertState($stopped, stopped: true, completed: true, errors: 1);
    }

    #[Test]
    public function withErrorIncrementsErrorsPreservingFlags(): void
    {
        $status = StepsRunStatus::inititalize()
            ->start()
            ->startRunningSteps()
            ->withError()
            ->withError()
            ->withError();

        $this->assertState($status, running: true, runningSteps: true, errors: 3);
    }

    #[Test]
    public function withErrorWorksOnIdleStatus(): void
    {
        $status = StepsRunStatus::inititalize()->withError();

        $this->assertState($status, errors: 1);
    }

    #[Test]
    public function errorsArePreservedAcrossFlagTransitions(): void
    {
        $status = StepsRunStatus::inititalize()
            ->start()
            ->withError()
            ->startPreScripts()
            ->withError()
            ->donePreScripts()
            ->withError()
            ->startRunningSteps()
            ->withError()
            ->doneRunningSteps()
            ->withError()
            ->startPostScripts()
            ->withError()
            ->donePostScripts()
            ->withError();

        $this->assertState($status, running: true, errors: 7);
    }

    #[Test]
    public function stopClearsRunningFlagsAndKeepsErrors(): void
    {
        $status = StepsRunStatus::inititalize()
            ->start()
            ->startRunningSteps()
            ->withError()
            ->stop();

        $this->assertState($status, stopped: true, completed: true, errors: 1);
    }

    #[Test]
    public function stopWorksOnIdleStatus(): void
    {
        $status = StepsRunStatus::inititalize()->stop();

        $this->assertState($status, stopped: true, completed: true);
    }

    #[Test]
    public function stopWithFatalClearsRunningFlagsAndKeepsErrors(): void
    {
        $status = StepsRunStatus::inititalize()
            ->start()
            ->startPostScripts()
            ->withError()
            ->withError()
            ->stopWithFatal();

        $this->assertState($status, stopped: true, fatal: true, errors: 2);
    }

    #[Test]
    public function withErrorAfterStopKeepsStoppedFlags(): void
    {
        $stopped = StepsRunStatus::inititalize()->start()->stop()->withError();
        $fatal = StepsRunStatus::inititalize()->start()->stopWithFatal()->withError();

        $this->assertState($stopped, stopped: true, completed: true, errors: 1);
        $this->assertState($fatal, stopped: true, fatal: true, errors: 1);
    }

    #[Test]
    public function ensureStoppedStopsRunningStatusKeepingErrors(): void
    {
        $running = StepsRunStatus::inititalize()
            ->start()
            ->startRunningSteps()
            ->withError();

        $status = $running->ensureStopped();

        static::assertNotSame($running, $status);
        $this->assertState($status, stopped: true, completed: true, errors: 1);
    }

    #[Test]
    public function ensureStoppedStopsIdleStatus(): void
    {
        $status = StepsRunStatus::inititalize()->ensureStopped();

        $this->assertState($status, stopped: true, completed: true);
    }

    #[Test]
    public function ensureStoppedOnStoppedStatusReturnsEqualCopy(): void
    {
        $stopped = StepsRunStatus::inititalize()->start()->withError()->stop();

        $status = $stopped->ensureStopped();

        static::assertNotSame($stopped, $status);
        static::assertEquals($stopped, $status);
        $this->assertState($status, stopped: true, completed: true, errors: 1);
    }

    #[Test]
    public function ensureStoppedOnFatalStatusKeepsFatal(): void
    {
        $fatal = StepsRunStatus::inititalize()->start()->withError()->stopWithFatal();

        $status = $fatal->ensureStopped();

        static::assertNotSame($fatal, $status);
        static::assertEquals($fatal, $status);
        $this->assertState($status, stopped: true, fatal: true, errors: 1);
    }

    #[Test]
    #[DataProvider('provideStatusesToReset')]
    public function resetReturnsIdleStatusWithNoErrors(\Closure $factory): void
    {
        /** @var \Closure():StepsRunStatus $factory */
        $status = $factory();
        $reset = $status->reset();

        static::assertNotSame($status, $reset);
        static::assertEquals(StepsRunStatus::inititalize(), $reset);
        $this->assertState($reset);

        $this->assertState($reset->start(), running: true);
    }

    #[Test]
    #[DataProvider('provideInvalidTransitions')]
    public function invalidTransitionThrows(\Closure $factory, string $method): void
    {
        /** @var \Closure():StepsRunStatus $factory */
        $status = $factory();
        $this->expectExceptionMessageMatches('/status/i');

        /** @var \Closure $call */
        $call = $status->{$method}(...); // @phpstan-ignore method.dynamicName
        $call();
    }

    /**
     * @return iterable<string, array{\Closure(): StepsRunStatus}>
     */
    public static function provideStatusesToReset(): iterable
    {
        yield 'idle' => [
            static fn () => StepsRunStatus::inititalize(),
        ];
        yield 'running with errors' => [
            static fn () => StepsRunStatus::inititalize()
                ->start()
                ->startRunningSteps()
                ->withError(),
        ];
        yield 'stopped with errors' => [
            static fn () => StepsRunStatus::inititalize()->start()->withError()->stop(),
        ];
        yield 'stopped with fatal' => [
            static fn () => StepsRunStatus::inititalize()->start()->stopWithFatal(),
        ];
    }

    /**
     * @return iterable<string, array{\Closure(): StepsRunStatus, string}>
     */
    public static function provideInvalidTransitions(): iterable
    {
        $idle = static fn () => StepsRunStatus::inititalize();
        $idleErrored = static fn () => StepsRunStatus::inititalize()->withError();
        $running = static fn () => StepsRunStatus::inititalize()->start();
        $steps = static fn () => StepsRunStatus::inititalize()->start()->startRunningSteps();
        $pre = static fn () => StepsRunStatus::inititalize()->start()->startPreScripts();
        $post = static fn () => StepsRunStatus::inititalize()->start()->startPostScripts();
        $stopped = static fn () => StepsRunStatus::inititalize()->start()->stop();
        $fatal = static fn () => StepsRunStatus::inititalize()->start()->stopWithFatal();

        // start() requires the exact idle state
        yield 'start when running' => [$running, 'start'];
        yield 'start when running steps' => [$steps, 'start'];
        yield 'start when stopped' => [$stopped, 'start'];
        yield 'start when stopped with fatal' => [$fatal, 'start'];

        // everything else requires running
        foreach (['idle' => $idle, 'stopped' => $stopped, 'fatal' => $fatal] as $name => $factory) {
            yield "startRunningSteps when {$name}" => [$factory, 'startRunningSteps'];
            yield "doneRunningSteps when {$name}" => [$factory, 'doneRunningSteps'];
            yield "startPreScripts when {$name}" => [$factory, 'startPreScripts'];
            yield "donePreScripts when {$name}" => [$factory, 'donePreScripts'];
            yield "startPostScripts when {$name}" => [$factory, 'startPostScripts'];
            yield "donePostScripts when {$name}" => [$factory, 'donePostScripts'];
        }
        yield 'startRunningSteps when idle with errors' => [$idleErrored, 'startRunningSteps'];

        // done* requires the matching start*
        yield 'doneRunningSteps when not running steps' => [$running, 'doneRunningSteps'];
        yield 'donePreScripts when not running pre-scripts' => [$running, 'donePreScripts'];
        yield 'donePreScripts when running post-scripts only' => [$post, 'donePreScripts'];
        yield 'donePostScripts when not running post-scripts' => [$running, 'donePostScripts'];
        yield 'donePostScripts when running pre-scripts only' => [$pre, 'donePostScripts'];

        // scripts can't be started or finished while steps are running
        yield 'startPreScripts when running steps' => [$steps, 'startPreScripts'];
        yield 'startPostScripts when running steps' => [$steps, 'startPostScripts'];
        yield 'donePreScripts when running steps' => [
            static fn () => StepsRunStatus::inititalize()
                ->start()
                ->startPreScripts()
                ->startRunningSteps(),
            'donePreScripts',
        ];
        yield 'donePostScripts when running steps' => [
            static fn () => StepsRunStatus::inititalize()
                ->start()
                ->startPostScripts()
                ->startRunningSteps(),
            'donePostScripts',
        ];

        // stopping twice is not allowed
        yield 'stop when stopped' => [$stopped, 'stop'];
        yield 'stop when stopped with fatal' => [$fatal, 'stop'];
        yield 'stopWithFatal when stopped' => [$stopped, 'stopWithFatal'];
        yield 'stopWithFatal when stopped with fatal' => [$fatal, 'stopWithFatal'];
    }

    /**
     * @param StepsRunStatus $status
     * @param bool $running
     * @param bool $runningSteps
     * @param bool $runningPre
     * @param bool $runningPost
     * @param bool $stopped
     * @param bool $completed
     * @param bool $fatal
     * @param int $errors
     * @return void
     */
    private function assertState(
        StepsRunStatus $status,
        bool $running = false,
        bool $runningSteps = false,
        bool $runningPre = false,
        bool $runningPost = false,
        bool $stopped = false,
        bool $completed = false,
        bool $fatal = false,
        int $errors = 0
    ): void {

        static::assertSame($running, $status->isRunning(), 'isRunning');
        static::assertSame($runningSteps, $status->isRunningSteps(), 'isRunningSteps');
        static::assertSame($runningPre, $status->isRunningPreScripts(), 'isRunningPreScripts');
        static::assertSame($runningPost, $status->isRunningPostScripts(), 'isRunningPostScripts');
        static::assertSame($stopped, $status->isStopped(), 'isStopped');
        static::assertSame($completed, $status->isCompleted(), 'isCompleted');
        static::assertSame($fatal, $status->isStoppedWithFatal(), 'isStoppedWithFatal');
        static::assertSame($errors > 0, $status->isErrored(), 'isErrored');
        static::assertSame($errors, $status->errors(), 'errors');
    }
}

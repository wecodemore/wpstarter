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
use Composer\IO\IOInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Io\Io;
use WeCodeMore\WpStarter\Step\BlockingStep;
use WeCodeMore\WpStarter\Step\ConditionalStep;
use WeCodeMore\WpStarter\Step\FileCreationStep;
use WeCodeMore\WpStarter\Step\OptionalStep;
use WeCodeMore\WpStarter\Step\PostProcessStep;
use WeCodeMore\WpStarter\Step\ScriptHaltSignal;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Step\Steps;
use WeCodeMore\WpStarter\Tests\DummyStep;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Tests\TestIo;
use WeCodeMore\WpStarter\Util\Locator;
use WeCodeMore\WpStarter\Util\Paths;

#[CoversClass(Steps::class)]
class StepsTest extends TestCase
{
    /** @var \ArrayObject<int, string> */
    private \ArrayObject $log;
    private TestIo $io;
    private Config $config;
    private Paths $paths;
    private Composer $composer;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->log = new \ArrayObject();
    }

    #[Test]
    public function addAndRemoveSteps(): void
    {
        $steps = $this->factorySteps();
        $one = $this->factoryStep('one');
        $two = $this->factoryStep('two');
        $three = $this->factoryStep('three');

        $steps->addStep($one, $two, $three)->addStep($one);
        static::assertCount(3, $steps);

        $steps->removeStep($one, $two);
        static::assertCount(1, $steps);
    }

    #[Test]
    public function runsStepsInOrder(): void
    {
        $steps = $this->factorySteps();
        $steps->addStep($this->factoryStep('one'), $this->factoryStep('two'));

        static::assertSame(Step::SUCCESS, $this->runSteps($steps));
        static::assertSame(['run:one', 'run:two'], $this->logged());
        static::assertTrue($this->outputMatches('/\[OK\].+Success!/'));
    }

    #[Test]
    public function returnsNoneWithoutSteps(): void
    {
        static::assertSame(Step::NONE, $this->runSteps($this->factorySteps()));
    }

    #[Test]
    public function skipsStepsWithEmptyName(): void
    {
        $steps = $this->factorySteps();
        $steps->addStep($this->factoryStep(''), $this->factoryStep('two'));

        static::assertSame(Step::SUCCESS, $this->runSteps($steps));
        static::assertSame(['run:two'], $this->logged());
    }

    #[Test]
    public function skipsNotAllowedStep(): void
    {
        $steps = $this->factorySteps();
        $notAllowed = $this->factoryStep('one');
        $notAllowed->allowed = false;
        $steps->addStep($notAllowed, $this->factoryStep('two'));

        static::assertSame(Step::SUCCESS, $this->runSteps($steps));
        static::assertSame(['run:two'], $this->logged());
        static::assertTrue($this->outputMatches("/'one'.+not executed/"));
    }

    #[Test]
    public function notAllowedConditionalStepPrintsItsReason(): void
    {
        $steps = $this->factorySteps();
        $step = new class ($this->log) extends DummyStep implements ConditionalStep {
            public function __construct(private \ArrayObject $log)
            {
                $this->name = 'conditional';
                $this->allowed = false;
            }

            public function run(Config $config, Paths $paths): int
            {
                $this->log[] = 'run:conditional';

                return Step::SUCCESS;
            }

            public function conditionsNotMet(): string
            {
                return 'missing coffee';
            }
        };
        $steps->addStep($step);

        $this->runSteps($steps);

        static::assertSame([], $this->logged());
        static::assertTrue($this->outputMatches('/missing coffee/'));
    }

    #[Test]
    public function notAllowedReasonIsNotVerboseInSelectedCommandMode(): void
    {
        $settings = [Config::IS_WPSTARTER_SELECTED_COMMAND => true];
        $steps = $this->factorySteps($settings, verbosity: IOInterface::NORMAL);
        $step = $this->factoryStep('one');
        $step->allowed = false;
        $steps->addStep($step);

        $this->runSteps($steps);

        static::assertTrue($this->outputMatches("/'one'.+not executed/"));
    }

    #[Test]
    #[DataProvider('provideFileCreationCases')]
    public function fileCreationStepRespectsPreventOverwrite(
        bool $preventOverwrite,
        bool $targetExists,
        bool $expectRun
    ): void {

        $dir = $this->createTempDir();
        if ($targetExists) {
            $this->createFiles($dir, ['target.php' => '<?php']);
        }

        $steps = $this->factorySteps([Config::PREVENT_OVERWRITE => $preventOverwrite]);
        $step = new class (
            "{$dir}/target.php",
            $this->log
        ) extends DummyStep implements FileCreationStep {
            /**
             * @param string $target
             * @param \ArrayObject<int, string> $log
             */
            public function __construct(
                private readonly string $target,
                private \ArrayObject $log
            ) {

                $this->name = 'file';
            }

            public function run(Config $config, Paths $paths): int
            {
                $this->log[] = 'run:file';

                return Step::SUCCESS;
            }

            public function targetPath(Paths $paths): string
            {
                return $this->target;
            }
        };

        $steps->addStep($step);

        static::assertSame(Step::SUCCESS, $this->runSteps($steps));
        static::assertSame($expectRun ? ['run:file'] : [], $this->logged());
        static::assertSame(
            !$expectRun,
            $this->outputMatches('/target\.php.+preserved/')
        );
    }

    #[Test]
    #[DataProvider('provideOptionalStepCases')]
    public function optionalStepAsksConfirmationUnlessSelectedCommand(
        bool $selectedCommand,
        bool $confirm,
        bool $commandMode,
        bool $expectAsk,
        bool $expectRun
    ): void {

        $settings = [Config::IS_WPSTARTER_SELECTED_COMMAND => $selectedCommand];
        $steps = $this->factorySteps($settings, $commandMode);
        $step = new class ($confirm, $this->log) extends DummyStep implements OptionalStep {
            public function __construct(
                private readonly bool $confirm,
                private \ArrayObject $log
            ) {

                $this->name = 'optional';
            }

            public function run(Config $config, Paths $paths): int
            {
                $this->log[] = 'run:optional';

                return Step::SUCCESS;
            }

            public function askConfirm(Config $config, Io $io): bool
            {
                $this->log[] = 'ask:optional';

                return $this->confirm;
            }

            public function skipped(): string
            {
                return 'optional step declined';
            }
        };
        $steps->addStep($step);

        $this->runSteps($steps);

        $expected = [];
        if ($expectAsk) {
            $expected[] = 'ask:optional';
        }
        if ($expectRun) {
            $expected[] = 'run:optional';
        }
        static::assertSame($expected, $this->logged());
        static::assertSame(
            $expectAsk && !$expectRun,
            $this->outputMatches('/optional step declined/')
        );
    }

    #[Test]
    public function exceptionInStepRunIsReportedAsError(): void
    {
        $steps = $this->factorySteps();
        $throwing = new class extends DummyStep {
            public function run(Config $config, Paths $paths): int
            {
                throw new \RuntimeException('Something exploded');
            }
        };
        $steps->addStep($throwing, $this->factoryStep('two'));

        static::assertSame(Step::ERROR, $this->runSteps($steps));
        static::assertSame(['run:two'], $this->logged());
        static::assertTrue($this->errorMatches('/something exploded/i'));
    }

    #[Test]
    public function failedStepsDoNotStopTheRunAndAreCounted(): void
    {
        $steps = $this->factorySteps();
        $steps->addStep(
            $this->factoryStep('one', Step::ERROR),
            $this->factoryStep('two', Step::ERROR),
            $this->factoryStep('three')
        );

        static::assertSame(Step::ERROR, $this->runSteps($steps));
        static::assertSame(['run:one', 'run:two', 'run:three'], $this->logged());
        static::assertMatchesRegularExpression('/^2\D.+failed/', $steps->error());
    }

    #[Test]
    #[DataProvider('provideBlockingStepResults')]
    public function blockingStepAbortsOnlyOnError(int $result, bool $expectAbort): void
    {
        $steps = $this->factorySteps(
            [Config::SCRIPTS => ['post-wpstarter' => [$this->logScript('post-wpstarter')]]]
        );
        $blocking = new class ($result, $this->log) extends DummyStep implements
            BlockingStep,
            PostProcessStep
        {
            public function __construct(private int $result, private \ArrayObject $log)
            {
                $this->name = 'blocking';
            }

            public function run(Config $config, Paths $paths): int
            {
                $this->log[] = 'run:blocking';

                return $this->result;
            }

            public function postProcess(Io $io): void
            {
                $this->log[] = 'postprocess:blocking';
            }
        };
        $steps->addStep($blocking, $this->factoryStep('two'));

        $expected = $expectAbort
            ? ['run:blocking']
            : ['run:blocking', 'run:two', 'postprocess:blocking', 'post-wpstarter:2'];

        static::assertSame(Step::ERROR, $this->runSteps($steps));
        static::assertSame($expected, $this->logged());
    }

    #[Test]
    public function partialResultCountsAsFailure(): void
    {
        $steps = $this->factorySteps();
        $steps->addStep($this->factoryStep('partial', Step::SUCCESS | Step::ERROR));

        static::assertSame(Step::ERROR, $this->runSteps($steps));
        static::assertFalse($this->outputMatches('/Success!/'));
        static::assertMatchesRegularExpression('/one.+failed/i', $steps->error());
    }

    #[Test]
    public function runCanRunAgainAfterFailedBlockingStep(): void
    {
        $steps = $this->factorySteps();
        $blocking = new class ($this->log) extends DummyStep implements BlockingStep {
            public function __construct(private \ArrayObject $log)
            {
                $this->name = 'blocking';
            }

            public function run(Config $config, Paths $paths): int
            {
                $this->log[] = 'run:blocking';

                return Step::ERROR;
            }
        };
        $steps->addStep($blocking);

        static::assertSame(Step::ERROR, $this->runSteps($steps));
        static::assertSame(Step::ERROR, $this->runSteps($steps));
        static::assertSame(['run:blocking', 'run:blocking'], $this->logged());
        // Errors are counted per run.
        static::assertMatchesRegularExpression('/one.+failed/i', $steps->error());
    }

    #[Test]
    public function runCanRunAgainAfterException(): void
    {
        $steps = $this->factorySteps();
        // `Steps` catches exceptions from `run()`, not from `allowed()`.
        $step = new class extends DummyStep {
            private int $calls = 0;

            public function allowed(Config $config, Paths $paths): bool
            {
                $this->calls++;

                return ($this->calls > 1) ? true : throw new \RuntimeException('First call');
            }
        };
        $steps->addStep($step);

        try {
            $this->runSteps($steps);
            static::fail('Exception expected.');
        } catch (\RuntimeException $exception) {
            static::assertMatchesRegularExpression('/first call/i', $exception->getMessage());
        }

        static::assertSame(Step::SUCCESS, $this->runSteps($steps));
    }

    #[Test]
    public function nestedRunReturnsNone(): void
    {
        $script = function (int $result, Step $steps): void {
            $this->log[] = 'nested:' . $steps->run($this->config, $this->paths);
        };
        $steps = $this->factorySteps([Config::SCRIPTS => ['pre-wpstarter' => [$script]]]);
        $steps->addStep($this->factoryStep('one'));

        $this->runSteps($steps);

        static::assertSame(['nested:' . Step::NONE, 'run:one'], $this->logged());
    }

    #[Test]
    public function preWpstarterScriptsCanAddAndRemoveSteps(): void
    {
        $one = $this->factoryStep('one');
        $two = $this->factoryStep('two');
        $script = static function (int $result, Step $steps) use ($one, $two): void {
            static::assertInstanceOf(Steps::class, $steps);
            static::assertSame(Step::NONE, $result);
            $steps->removeStep($one)->addStep($two);
        };

        $steps = $this->factorySteps([Config::SCRIPTS => ['pre-wpstarter' => [$script]]]);
        $steps->addStep($one);

        static::assertSame(Step::SUCCESS, $this->runSteps($steps));
        static::assertSame(['run:two'], $this->logged());
    }

    #[Test]
    public function stepsCanNotBeChangedOutsidePreWpstarterScripts(): void
    {
        $two = $this->factoryStep('two');
        $steps = null;
        $addTwo = static function () use (&$steps, $two): void {
            /** @var Steps $steps */
            $steps->addStep($two);
        };
        $steps = $this->factorySteps(
            [
                Config::SCRIPTS => [
                    'pre-one' => [$addTwo],
                    'post-one' => [$addTwo],
                    'post-wpstarter' => [$addTwo],
                ],
            ]
        );
        $steps->addStep($this->factoryStep('one'));

        $this->runSteps($steps);

        static::assertSame(['run:one'], $this->logged());
        static::assertCount(1, $steps);
    }

    #[Test]
    public function stepScriptsRunAroundTheStepWithItsResult(): void
    {
        $assertArgs = function (int $result, Step $step, Locator $locator, Composer $composer): void {
            static::assertSame('one', $step->name());
            static::assertSame($this->composer, $composer);
            static::assertSame($this->config, $locator->config());
        };
        $steps = $this->factorySteps(
            [
                Config::SCRIPTS => [
                    'pre-one' => [$assertArgs, $this->logScript('pre-one')],
                    'post-one' => [$assertArgs, $this->logScript('post-one')],
                ],
            ]
        );
        $steps->addStep($this->factoryStep('one', Step::ERROR));

        $this->runSteps($steps);

        $expected = ['pre-one:' . Step::NONE, 'run:one', 'post-one:' . Step::ERROR];
        static::assertSame($expected, $this->logged());
    }

    #[Test]
    public function postWpstarterScriptsReceiveSuccessEvenIfStepsFailed(): void
    {
        $steps = $this->factorySteps(
            [Config::SCRIPTS => ['post-wpstarter' => [$this->logScript('post-wpstarter')]]]
        );
        $steps->addStep($this->factoryStep('one', Step::ERROR));

        static::assertSame(Step::ERROR, $this->runSteps($steps));
        static::assertSame(['run:one', 'post-wpstarter:' . Step::SUCCESS], $this->logged());
    }

    #[Test]
    public function scriptsForNotProcessedStepsDoNotRun(): void
    {
        $steps = $this->factorySteps(
            [
                Config::SCRIPTS => [
                    'pre-one' => [$this->logScript('pre-one')],
                    'post-one' => [$this->logScript('post-one')],
                ],
            ]
        );
        $step = $this->factoryStep('one');
        $step->allowed = false;
        $steps->addStep($step);

        $this->runSteps($steps);

        static::assertSame([], $this->logged());
    }

    #[Test]
    #[DataProvider('provideHaltSignalsFromPreScripts')]
    public function haltSignalsFromPreScripts(ScriptHaltSignal $signal, array $expected): void
    {
        $steps = $this->factorySteps(
            [
                Config::SCRIPTS => [
                    'pre-one' => [
                        fn (): ScriptHaltSignal => $signal,
                        $this->logScript('pre-one-second'),
                    ],
                    'post-one' => [$this->logScript('post-one')],
                ],
            ]
        );
        $steps->addStep($this->factoryStep('one'), $this->factoryStep('two'));

        // A halted step is not a failure.
        static::assertSame(Step::SUCCESS, $this->runSteps($steps));
        static::assertSame([...$expected, 'run:two'], $this->logged());
        static::assertTrue($this->outputMatches('/pre-.+one.+because reasons/'));
    }

    #[Test]
    public function haltSignalFromPostScriptOnlyStopsPropagation(): void
    {
        $steps = $this->factorySteps(
            [
                Config::SCRIPTS => [
                    'post-one' => [
                        static fn (): ScriptHaltSignal => ScriptHaltSignal::haltStep('enough'),
                        $this->logScript('post-one-second'),
                    ],
                ],
            ]
        );
        $steps->addStep($this->factoryStep('one'), $this->factoryStep('two'));

        static::assertSame(Step::SUCCESS, $this->runSteps($steps));
        static::assertSame(['run:one', 'run:two'], $this->logged());
        static::assertTrue($this->outputMatches('/stopped scripts propagation.+enough/'));
    }

    #[Test]
    public function signalWithoutEffectIsNotReportedAsStoppingPropagation(): void
    {
        $steps = $this->factorySteps(
            [
                Config::SCRIPTS => [
                    'post-one' => [
                        static fn (): ScriptHaltSignal => ScriptHaltSignal::haltStepContinuePropagation(
                            'ignored'
                        ),
                        $this->logScript('post-one-second'),
                    ],
                ],
            ]
        );
        $steps->addStep($this->factoryStep('one'));

        static::assertSame(Step::SUCCESS, $this->runSteps($steps));
        static::assertSame(['run:one', 'post-one-second:' . Step::SUCCESS], $this->logged());
        static::assertTrue($this->outputMatches('/no effect.+ignored/'));
        static::assertFalse($this->outputMatches('/propagation/'));
    }

    #[Test]
    public function haltSignalFromPreWpstarterScriptDoesNotPreventSteps(): void
    {
        $halt = static fn (): ScriptHaltSignal => ScriptHaltSignal::haltStep('no way');
        $steps = $this->factorySteps([Config::SCRIPTS => ['pre-wpstarter' => [$halt]]]);
        $steps->addStep($this->factoryStep('one'));

        static::assertSame(Step::SUCCESS, $this->runSteps($steps));
        static::assertSame(['run:one'], $this->logged());
    }

    #[Test]
    public function throwingScriptIsReportedAndDoesNotStopOthers(): void
    {
        $throwing = static function (): void {
            throw new \RuntimeException('Script exploded');
        };
        $steps = $this->factorySteps(
            [Config::SCRIPTS => ['pre-one' => [$throwing, $this->logScript('pre-one')]]]
        );
        $steps->addStep($this->factoryStep('one'));

        static::assertSame(Step::SUCCESS, $this->runSteps($steps));
        static::assertSame(['pre-one:' . Step::NONE, 'run:one'], $this->logged());
        static::assertTrue($this->errorMatches('/script exploded/i'));
    }

    #[Test]
    public function notCallableScriptsAreIgnored(): void
    {
        $steps = $this->factorySteps(
            [
                Config::SCRIPTS => [
                    'pre-one' => ['Not\\Existing\\Thing::method', $this->logScript('pre-one')],
                ],
            ]
        );
        $steps->addStep($this->factoryStep('one'));

        static::assertSame(Step::SUCCESS, $this->runSteps($steps));
        static::assertSame(['pre-one:' . Step::NONE, 'run:one'], $this->logged());
        static::assertTrue($this->errorMatches('/invalid script/i'));
    }

    /**
     * @param list<string> $invalid
     */
    #[Test]
    #[DataProvider('provideInvalidScripts')]
    public function notCallableScriptsAreReportedWithExactMessage(array $invalid): void
    {
        /** @var list<string> $scripts */
        $scripts = [...$invalid, $this->logScript('pre-one')];
        $steps = $this->factorySteps([Config::SCRIPTS => ['pre-one' => $scripts]]);
        $steps->addStep($this->factoryStep('one'));

        $this->runSteps($steps);
        $error = implode(' ', $this->io->errors());

        $errorCounts = count($invalid);

        if ($errorCounts === 0) {
            static::assertSame('', $error);

            return;
        }

        if ($errorCounts === 1) {
            static::assertMatchesRegularExpression(
                '~one.+?invalid.+?script.+?pre.+?one.+?step~i',
                $error
            );

            return;
        }

        $regex = sprintf(
            '~%s.+?invalid.+?script.+?pre.+?one.+?step~i',
            $errorCounts
        );

        static::assertMatchesRegularExpression($regex, $error);
    }

    #[Test]
    public function verboseRunReportsEachPhase(): void
    {
        $steps = $this->factorySteps(
            [Config::SCRIPTS => ['pre-xxx' => [$this->logScript('pre-xxx')]]]
        );
        $steps->addStep($this->factoryPostProcessStep('xxx', allowed: true, success: true));
        $this->runSteps($steps);

        $error = implode(' ', $this->io->outputs());

        static::assertMatchesRegularExpression('/init.+?xxx.+?step/i', $error);
        static::assertMatchesRegularExpression('/start.+?pre.+?scripts.+?xxx.+?step/i', $error);
        static::assertMatchesRegularExpression('/success/i', $error);
        static::assertSame(1, substr_count(strtolower($error), 'success'));
        static::assertMatchesRegularExpression('/post-processing/i', $error);
        static::assertSame(1, substr_count(strtolower($error), 'post-processing'));
        static::assertSame([], $this->io->errors());
    }

    #[Test]
    #[DataProvider('provideScriptNames')]
    public function scriptsCanUseStepNameAliases(string $scriptName, bool $deprecated): void
    {
        $steps = $this->factorySteps(
            [Config::SCRIPTS => [$scriptName => [$this->logScript('pre')]]]
        );
        $steps->addStep($this->factoryStep('wpconfig'));

        $this->runSteps($steps);

        static::assertSame(['pre:' . Step::NONE, 'run:wpconfig'], $this->logged());
        static::assertSame(
            $deprecated,
            $this->outputMatches("/'{$scriptName}'.+deprecated.+'pre-wpconfig'/")
        );
    }

    #[Test]
    public function scriptsMatchStepNamesWithUppercaseLetters(): void
    {
        $steps = $this->factorySteps(
            [
                Config::SCRIPTS => [
                    'pre-MyStep' => [$this->logScript('pre')],
                    'post-build-my-step' => [$this->logScript('post')],
                ],
            ]
        );
        $steps->addStep($this->factoryStep('MyStep'));

        $this->runSteps($steps);

        static::assertSame(
            ['pre:' . Step::NONE, 'run:MyStep', 'post:' . Step::SUCCESS],
            $this->logged()
        );
        static::assertTrue($this->outputMatches("/'post-build-my-step'.+deprecated.+'post-MyStep'/"));
    }

    #[Test]
    public function postProcessRunsOnceAfterAllSteps(): void
    {
        $steps = $this->factorySteps(
            [Config::SCRIPTS => ['post-wpstarter' => [$this->logScript('post-wpstarter')]]]
        );
        $postProcess = new class ($this->log) extends DummyStep implements PostProcessStep
        {
            public function __construct(
                private \ArrayObject $log
            ) {

                $this->name = 'pp';
            }

            public function run(Config $config, Paths $paths): int
            {
                $this->log[] = 'run:pp';

                return Step::SUCCESS;
            }

            public function postProcess(Io $io): void
            {
                $this->log[] = 'postprocess:pp';
            }
        };
        $steps->addStep($postProcess, $this->factoryStep('two'));

        $this->runSteps($steps);
        $steps->postProcess(new Io($this->io));

        $expected = ['run:pp', 'run:two', 'postprocess:pp', 'post-wpstarter:' . Step::SUCCESS];
        static::assertSame($expected, $this->logged());
    }

    #[Test]
    public function postProcessRunsOnlyForStepsThatRan(): void
    {
        $halt = static fn (): ScriptHaltSignal => ScriptHaltSignal::haltStep('halted');
        $steps = $this->factorySteps([Config::SCRIPTS => ['pre-halted' => [$halt]]]);
        $steps->addStep(
            $this->factoryPostProcessStep('ok', allowed: true, success: true),
            $this->factoryPostProcessStep('failed', allowed: true, success: false),
            $this->factoryPostProcessStep('disallowed', allowed: false, success: true),
            $this->factoryPostProcessStep('halted', allowed: true, success: true)
        );
        $this->runSteps($steps);

        static::assertSame(['postprocess:ok', 'postprocess:failed'], $this->logged());
    }

    #[Test]
    #[DataProvider('provideFinalMessageCases')]
    public function finalMessageIsPrintedOnlyInComposerMode(bool $commandMode, int $result): void
    {
        $steps = $this->factorySteps([], $commandMode, IOInterface::NORMAL);
        $steps->addStep($this->factoryStep('one', $result));

        static::assertSame($result, $this->runSteps($steps));

        $hasSuccess = $this->outputMatches('/' . preg_quote($steps->success(), '/') . '/');
        $hasError = $this->errorMatches('/' . preg_quote($steps->error(), '/') . '/');
        static::assertSame(!$commandMode && ($result === Step::SUCCESS), $hasSuccess);
        static::assertSame(!$commandMode && ($result === Step::ERROR), $hasError);
    }

    /**
     * @return iterable<string, array{bool, bool, bool}>
     */
    public static function provideFileCreationCases(): iterable
    {
        yield 'existing file, overwrite prevented' => [true, true, false];
        yield 'missing file, overwrite prevented' => [true, false, true];
        yield 'existing file, overwrite allowed' => [false, true, true];
    }

    /**
     * @return iterable<string, array{bool, bool, bool, bool, bool}>
     */
    public static function provideOptionalStepCases(): iterable
    {
        // [selected command, confirm answer, command mode, expect ask, expect run]
        yield 'confirmed' => [false, true, true, true, true];
        yield 'declined' => [false, false, true, true, false];
        yield 'declined, composer mode' => [false, false, false, true, false];
        yield 'selected command' => [true, false, true, false, true];
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function provideBlockingStepResults(): iterable
    {
        yield 'error' => [Step::ERROR, true];
        yield 'partial success' => [Step::SUCCESS | Step::ERROR, false];
    }

    /**
     * @return iterable<string, array{ScriptHaltSignal, list<string>}>
     */
    public static function provideHaltSignalsFromPreScripts(): iterable
    {
        yield 'halt step' => [
            ScriptHaltSignal::haltStep('because reasons'),
            [],
        ];
        yield 'halt step, continue propagation' => [
            ScriptHaltSignal::haltStepContinuePropagation('because reasons'),
            ['pre-one-second:' . Step::NONE],
        ];
        yield 'stop propagation' => [
            ScriptHaltSignal::stopPropagation('because reasons'),
            ['run:one', 'post-one:' . Step::SUCCESS],
        ];
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideScriptNames(): iterable
    {
        yield 'canonical' => ['pre-wpconfig', false];
        yield 'alias' => ['pre-build-wp-config', true];
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function provideInvalidScripts(): iterable
    {
        $invalid = 'Not\\Existing\\Thing::method';
        $many = array_fill(0, random_int(1, 10), $invalid);

        yield 'none' => [[]];
        yield 'one' => [[$invalid]];
        yield 'many' => [$many];
    }

    /**
     * @return iterable<string, array{bool, int}>
     */
    public static function provideFinalMessageCases(): iterable
    {
        yield 'command mode, success' => [true, Step::SUCCESS];
        yield 'command mode, error' => [true, Step::ERROR];
        yield 'composer mode, success' => [false, Step::SUCCESS];
        yield 'composer mode, error' => [false, Step::ERROR];
    }

    /**
     * @param array<string, mixed> $settings
     * @param bool $commandMode
     * @param 1|2|4|8|16 $verbosity
     * @return Steps
     */
    private function factorySteps(
        array $settings = [],
        bool $commandMode = true,
        int $verbosity = IOInterface::VERBOSE
    ): Steps {

        $this->io = new TestIo($verbosity);
        $this->paths = $this->factoryPaths();
        $this->config = $this->factoryConfig($settings, $this->paths);
        $this->composer = $this->factoryComposer();
        $locator = $this->factoryLocator($this->io, $this->config, $this->paths, $this->composer);

        return $commandMode
            ? Steps::partialMode($locator, $this->composer)
            : Steps::fullMode($locator, $this->composer);
    }

    /**
     * @param Steps $steps
     * @return int
     */
    private function runSteps(Steps $steps): int
    {
        return $steps->run($this->config, $this->paths);
    }

    /**
     * @param string $name
     * @param int $result
     * @return DummyStep
     */
    private function factoryStep(string $name, int $result = Step::SUCCESS): DummyStep
    {
        return new class ($name, $result, $this->log) extends DummyStep {
            public function __construct(string $name, private int $result, private \ArrayObject $log)
            {
                $this->name = $name;
            }

            public function run(Config $config, Paths $paths): int
            {
                $this->log[] = "run:{$this->name}";

                return $this->result;
            }
        };
    }

    /**
     * @param string $label
     * @return \Closure
     */
    private function logScript(string $label): \Closure
    {
        return function (int $result) use ($label): void {
            $this->log[] = "{$label}:{$result}";
        };
    }

    /**
     * @param string $regex
     * @return bool
     */
    private function outputMatches(string $regex): bool
    {
        return $this->normalizedMatches($regex, $this->io->outputs());
    }

    /**
     * @param string $regex
     * @return bool
     */
    private function errorMatches(string $regex): bool
    {
        return $this->normalizedMatches($regex, $this->io->errors());
    }

    /**
     * @param string $regex
     * @param list<string> $lines
     * @return bool
     */
    private function normalizedMatches(string $regex, array $lines): bool
    {
        $text = trim((string) preg_replace('/\s+/', ' ', strip_tags(implode(' ', $lines))));

        return preg_match($regex, $text) === 1;
    }

    /**
     * @param string $name
     * @param bool $allowed
     * @param bool $success
     * @return Step
     */
    private function factoryPostProcessStep(string $name, bool $allowed, bool $success): Step
    {
        $step = new class ($this->log) extends DummyStep implements PostProcessStep {
            public function __construct(private \ArrayObject $log)
            {
            }

            public function postProcess(Io $io): void
            {
                $this->log[] = "postprocess:{$this->name}";
            }
        };
        $step->name = $name;
        $step->allowed = $allowed;
        $step->success = $success;

        return $step;
    }

    /**
     * @return list<string>
     */
    private function logged(): array
    {
        return array_values($this->log->getArrayCopy());
    }
}

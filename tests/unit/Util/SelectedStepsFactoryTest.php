<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Util;

use Composer\IO\IOInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\ComposerPlugin;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Step\CheckPathStep;
use WeCodeMore\WpStarter\Step\FlushEnvCacheStep;
use WeCodeMore\WpStarter\Step\IndexStep;
use WeCodeMore\WpStarter\Step\MuLoaderStep;
use WeCodeMore\WpStarter\Step\WpConfigStep;
use WeCodeMore\WpStarter\Tests\Fixtures\SelectedStepsFactory\ThrowingStep;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Tests\TestIo;
use WeCodeMore\WpStarter\Tests\TestStepOne;
use WeCodeMore\WpStarter\Tests\TestStepTwo;
use WeCodeMore\WpStarter\Util\PackageFinder;
use WeCodeMore\WpStarter\Util\SelectedStepsFactory;
use WeCodeMore\WpStarter\Util\UrlDownloader;

#[CoversClass(SelectedStepsFactory::class)]
class SelectedStepsFactoryTest extends TestCase
{
    private const CMD = SelectedStepsFactory::MODE_COMMAND;
    private const OPT_OUT = SelectedStepsFactory::MODE_COMMAND | SelectedStepsFactory::MODE_OPT_OUT;
    private const LIST = SelectedStepsFactory::MODE_LIST;
    private const SKIP_CUSTOM = SelectedStepsFactory::SKIP_CUSTOM_STEPS;
    private const IGNORE_SKIP = SelectedStepsFactory::IGNORE_SKIP_STEPS_CONFIG;
    private const SKIP_INDEX = [Config::SKIP_STEPS => [IndexStep::NAME]];

    /** @var array<string, array<string, string>> */
    private static array $customSteps = [];

    /** @var array<string, array<string, string>> */
    private static array $commandSteps = [];

    #[Test]
    #[DataProvider('provideModes')]
    public function modeIsDeterminedByFlagsAndStepNames(
        int $flags,
        array $names,
        bool $selected,
        bool $list,
        bool $fullRun
    ): void {

        /** @var list<string> $names */
        $factory = new SelectedStepsFactory($flags, ...$names);

        static::assertSame($selected, $factory->isSelectedCommandMode());
        static::assertSame($list, $factory->isListMode());
        static::assertSame($fullRun, $factory->isFullRun());
    }

    #[Test]
    #[DataProvider('provideSelections')]
    public function selectsAndFactoriesSteps(
        int $flags,
        array $names,
        array $settings,
        array $expected
    ): void {

        /** @var list<string> $names */
        $factory = new SelectedStepsFactory($flags, ...$names);

        /** @var array<string, mixed> $settings */
        static::assertSame($expected, $this->selectedStepNames($factory, $settings));
        static::assertSame('', $factory->lastError());
        static::assertSame('', $factory->lastFatalError());
    }

    #[Test]
    #[DataProvider('provideNonFatalErrors')]
    public function invalidNamesAreReportedAndIgnored(
        int $flags,
        array $names,
        array $settings,
        array $expected,
        string $errorRegex
    ): void {

        /** @var list<string> $names */
        $factory = new SelectedStepsFactory($flags, ...$names);

        /** @var array<string, mixed> $settings */
        static::assertSame($expected, $this->selectedStepNames($factory, $settings));
        static::assertMatchesRegularExpression($errorRegex, $factory->lastError());
    }

    #[Test]
    #[DataProvider('provideInvalidStepClasses')]
    public function invalidStepClassesAreReportedAsConfigErrors(string $name, string $class): void
    {
        static::assertTrue(class_exists(TestStepTwo::class));

        $factory = SelectedStepsFactory::autorun();
        $customSteps = [$name => $class, 'test-step-two' => TestStepTwo::class];
        $all = array_keys(ComposerPlugin::defaultSteps());

        $selected = $this->selectedStepNames($factory, [Config::CUSTOM_STEPS => $customSteps]);

        static::assertSame([...$all, 'test-step-two'], $selected);
        static::assertMatchesRegularExpression(
            '/configuration.+one invalid.+' . preg_quote($name, '/') . '/is',
            $factory->lastError()
        );
    }

    #[Test]
    #[DataProvider('provideFatalErrors')]
    public function nothingIsSelectedOnFatalErrors(
        int $flags,
        array $names,
        array $settings,
        string $errorRegex
    ): void {

        /** @var list<string> $names */
        $factory = new SelectedStepsFactory($flags, ...$names);

        /** @var array<string, mixed> $settings */
        static::assertSame([], $this->selectedStepNames($factory, $settings));
        static::assertMatchesRegularExpression($errorRegex, $factory->lastFatalError());
    }

    #[Test]
    public function errorsAreResetOnEachSelection(): void
    {
        $factory = SelectedStepsFactory::autorun();

        $this->selectedStepNames($factory, [Config::SKIP_STEPS => ['foo']]);
        static::assertNotSame('', $factory->lastError());

        $this->selectedStepNames($factory);
        static::assertSame('', $factory->lastError());
    }

    #[Test]
    public function deprecatedAliasesAreReportedInVerboseMode(): void
    {
        $io = new TestIo(IOInterface::VERBOSE);
        $factory = new SelectedStepsFactory(self::CMD, 'build-wpconfig');

        $this->selectedStepNames($factory, [], $io);

        static::assertMatchesRegularExpression(
            '/build-wpconfig.+deprecated.+wpconfig/is',
            implode("\n", $io->outputs())
        );
    }

    #[Test]
    #[DataProvider('provideAliases')]
    public function findsStepNameByAlias(string $alias, ?string $expected): void
    {
        $valid = array_keys(ComposerPlugin::defaultSteps());

        static::assertSame($expected, SelectedStepsFactory::findStepNameByAlias($alias, $valid));
    }

    public static function provideListings(): iterable
    {
        yield 'skip-steps config applies' => [
            self::LIST,
            [],
            [WpConfigStep::NAME, 'test-step-one', 'test-step-two'],
            [IndexStep::NAME],
            '/\b1 step.+not\s+included.+excluded/is',
        ];
        yield 'skip-steps config ignored' => [
            self::LIST | self::IGNORE_SKIP,
            [],
            [IndexStep::NAME, 'test-step-one', 'test-step-two'],
            [],
            null,
        ];
        yield 'opt-out names' => [
            self::LIST | self::OPT_OUT,
            [WpConfigStep::NAME],
            ['test-step-one', 'test-step-two'],
            [IndexStep::NAME, WpConfigStep::NAME],
            '/\b1 step.+excluded.+\b1 step.+skipped/is',
        ];
        yield 'skip-custom' => [
            self::LIST | self::SKIP_CUSTOM | self::IGNORE_SKIP,
            [],
            [IndexStep::NAME, 'test-step-one'],
            ['test-step-two'],
            null,
        ];
    }

    #[Test]
    #[DataProvider('provideListings')]
    public function listModePrintsStepsAndFactoriesNothing(
        int $flags,
        array $names,
        array $listed,
        array $notListed,
        ?string $noteRegex
    ): void {

        $io = new TestIo();

        /** @var list<string> $names */
        $factory = new SelectedStepsFactory($flags, ...$names);

        $selected = $this->selectedStepNames(
            $factory,
            self::$customSteps + self::$commandSteps + self::SKIP_INDEX,
            $io
        );

        static::assertSame([], $selected);

        /** @var list<string> $listed */
        foreach ($listed as $name) {
            static::assertTrue($this->isListed($io, $name));
        }

        /** @var list<string> $notListed */
        foreach ($notListed as $name) {
            static::assertFalse($this->isListed($io, $name));
        }
        $output = implode("\n", $io->outputs());

        ($noteRegex === null)
            ? static::assertDoesNotMatchRegularExpression('/not\s+included/i', $output)
            : static::assertMatchesRegularExpression($noteRegex, $output);
        static::assertSame([], $io->errors());
    }

    #[Test]
    public function listModeMarksCommandStepsAndPrintsDocBlockDescriptions(): void
    {
        $io = new TestIo();
        $factory = new SelectedStepsFactory(self::LIST);

        $this->selectedStepNames($factory, self::$customSteps + self::$commandSteps, $io);

        static::assertTrue($io->hasOutputThatMatches('~test-step-one(</\w+>)?\*~'));
        static::assertFalse($io->hasOutputThatMatches('~test-step-two(</\w+>)?\*~'));
        static::assertTrue($io->hasOutputThatMatches('/single line doc bloc/i'));
        static::assertTrue($io->hasOutputThatMatches('/multi-line doc bloc/i'));
    }

    #[Test]
    public function listModeOutput(): void
    {
        self::loadFixtures();

        $io = new TestIo();
        $defaults = array_keys(ComposerPlugin::defaultSteps());
        $settings = self::$customSteps + self::$commandSteps + [Config::SKIP_STEPS => $defaults];
        $names = $this->selectedStepNames(new SelectedStepsFactory(self::LIST), $settings, $io);
        $output = implode(' ', $io->outputs());

        foreach ($names as $name) {
            static::assertMatchesRegularExpression("/>{$name}</i", $output);
            static::assertSame(1, substr_count($output, "/>{$name}</i"));
        }

        static::assertMatchesRegularExpression('/\* command only/i', $output);

        // one * per command step + 1 for the "command only" note
        static::assertSame(substr_count($output, '*'), count(self::$commandSteps) + 1);

        static::assertMatchesRegularExpression(
            sprintf('/%d step.+?not.+?included/i', count($defaults)),
            $output
        );
    }

    #[Test]
    public function listModePrintsNoCommandOnlyLegendWithoutCommandSteps(): void
    {
        $io = new TestIo();

        $this->selectedStepNames(new SelectedStepsFactory(self::LIST), [], $io);

        static::assertTrue($this->isListed($io, IndexStep::NAME));
        static::assertFalse($io->hasOutputThatMatches('/command only/i'));
    }

    #[Test]
    #[DataProvider('provideExclusionNotes')]
    public function listModePrintsExactExclusionNote(
        int $flags,
        array $names,
        array $toSkipInConfig,
        int $expectedSkipByConfig,
        int $expectedSkipByCommand
    ): void {

        $io = new TestIo();
        /** @var list<string> $names */
        $factory = new SelectedStepsFactory($flags, ...$names);

        $this->selectedStepNames($factory, [Config::SKIP_STEPS => $toSkipInConfig], $io);

        $output = implode(' ', array_map('trim', $io->outputs()));

        $byConfigRegex = sprintf("/%d.+?step.+?excluded.+?composer\.json/i", $expectedSkipByConfig);
        $byCommandRegex = sprintf('/%d.+?step.+?skipped.+?command/i', $expectedSkipByCommand);

        ($expectedSkipByConfig > 0)
            ? static::assertMatchesRegularExpression($byConfigRegex, $output)
            : static::assertDoesNotMatchRegularExpression($byConfigRegex, $output);

        ($expectedSkipByCommand > 0)
            ? static::assertMatchesRegularExpression($byCommandRegex, $output)
            : static::assertDoesNotMatchRegularExpression($byCommandRegex, $output);
    }

    #[Test]
    #[DataProvider('provideSkipNoticeCases')]
    public function stepsSkippedByConfigAreReportedOnlyInVerboseAutorun(
        int $flags,
        int $verbosity,
        bool $expectedSkipped
    ): void {

        /** @var 1|2|4|8|16 $verbosity */
        $io = new TestIo($verbosity);

        $this->selectedStepNames(new SelectedStepsFactory($flags), self::SKIP_INDEX, $io);

        $output = implode(' ', array_map('trim', $io->outputs()));

        $regex = sprintf('/%s.+?skipped+.+?config/i', IndexStep::NAME);
        $expectedSkipped
            ? static::assertMatchesRegularExpression($regex, $output)
            : static::assertDoesNotMatchRegularExpression($regex, $output);
    }

    #[Test]
    public function listModeWritesFactoryErrors(): void
    {
        $io = new TestIo();
        $factory = new SelectedStepsFactory(self::LIST);
        $settings = [Config::CUSTOM_STEPS => ['missing' => 'Acme\\Missing\\Step']];

        $this->selectedStepNames($factory, $settings, $io);

        static::assertFalse($this->isListed($io, 'missing'));
        static::assertMatchesRegularExpression(
            '/configuration.+invalid.+missing/is',
            implode("\n", $io->errors())
        );
    }

    /**
     * @return iterable<string, array{int, array<string>, bool, bool, bool}>
     */
    public static function provideModes(): iterable
    {
        yield 'autorun' => [0, [], false, false, true];
        yield 'names without command mode' => [0, ['index'], false, false, true];
        yield 'command without names' => [self::CMD, [], false, false, true];
        yield 'command with names' => [self::CMD, ['index'], true, false, false];
        yield 'command with names and skip-custom' => [
            self::CMD | self::SKIP_CUSTOM,
            ['index'],
            true,
            false,
            false,
        ];
        yield 'opt-out with names' => [self::OPT_OUT, ['index'], false, false, true];
        yield 'list' => [self::LIST, [], false, true, false];
        yield 'list opt-out' => [self::LIST | self::OPT_OUT, ['index'], false, true, false];
    }

    /**
     * @return iterable<string, array{int, array<string>, array<string, mixed>, array<string>}>
     */
    public static function provideSelections(): iterable
    {
        self::loadFixtures();

        $all = array_keys(ComposerPlugin::defaultSteps());
        $without = static fn (string ...$names): array => array_values(array_diff($all, $names));

        yield 'autorun: defaults and custom steps' => [
            0,
            [],
            self::$customSteps + self::$commandSteps,
            [...$all, 'test-step-two'],
        ];
        yield 'autorun: skip-steps config applies' => [
            0,
            [],
            self::SKIP_INDEX,
            $without(IndexStep::NAME),
        ];
        yield 'autorun: CLI-only flags have no effect' => [
            self::SKIP_CUSTOM | self::IGNORE_SKIP,
            [],
            self::$customSteps + self::SKIP_INDEX,
            [...$without(IndexStep::NAME), 'test-step-two'],
        ];
        yield 'command without names: defaults and custom steps' => [
            self::CMD,
            [],
            self::$customSteps + self::$commandSteps,
            [...$all, 'test-step-two'],
        ];
        yield 'command without names: skip-custom' => [
            self::CMD | self::SKIP_CUSTOM,
            [],
            self::$customSteps,
            $all,
        ];
        yield 'command without names: skip-steps config applies' => [
            self::CMD,
            [],
            self::SKIP_INDEX,
            $without(IndexStep::NAME),
        ];
        yield 'command without names: skip-steps config ignored' => [
            self::CMD | self::IGNORE_SKIP,
            [],
            self::SKIP_INDEX,
            $all,
        ];
        yield 'opt-out: given names are skipped' => [
            self::OPT_OUT,
            [IndexStep::NAME, WpConfigStep::NAME],
            [],
            $without(IndexStep::NAME, WpConfigStep::NAME),
        ];
        yield 'opt-out: custom steps can be skipped' => [
            self::OPT_OUT,
            ['test-step-two'],
            self::$customSteps,
            $all,
        ];
        yield 'opt-out: input and config skips both apply' => [
            self::OPT_OUT,
            [WpConfigStep::NAME],
            self::SKIP_INDEX,
            $without(IndexStep::NAME, WpConfigStep::NAME),
        ];
        yield 'opt-out: command steps never included' => [
            self::OPT_OUT,
            [IndexStep::NAME],
            self::$commandSteps,
            $without(IndexStep::NAME),
        ];
        yield 'opt-in: only given steps, in given order' => [
            self::CMD,
            [WpConfigStep::NAME, CheckPathStep::NAME],
            [],
            [WpConfigStep::NAME, CheckPathStep::NAME],
        ];
        yield 'opt-in: aliases are resolved' => [
            self::CMD,
            ['build-wpconfig', 'flush-env-cache'],
            [],
            [WpConfigStep::NAME, FlushEnvCacheStep::NAME],
        ];
        yield 'opt-in: command steps' => [
            self::CMD,
            ['test-step-one'],
            self::$commandSteps,
            ['test-step-one'],
        ];
        yield 'opt-in: custom steps despite skip-custom' => [
            self::CMD | self::SKIP_CUSTOM,
            ['test-step-two'],
            self::$customSteps,
            ['test-step-two'],
        ];
        yield 'opt-in: steps in skip-steps config still run' => [
            self::CMD,
            [IndexStep::NAME],
            self::SKIP_INDEX,
            [IndexStep::NAME],
        ];
    }

    /**
     * @return iterable<string, array{int, array<string>, array<mixed>, list<string>, string}>
     */
    public static function provideNonFatalErrors(): iterable
    {
        self::loadFixtures();

        $all = array_keys(ComposerPlugin::defaultSteps());

        yield 'opt-in: unknown name' => [
            self::CMD,
            [IndexStep::NAME, 'foo'],
            [],
            [IndexStep::NAME],
            '/input.+one invalid/i',
        ];
        yield 'opt-out: unknown names' => [
            self::OPT_OUT,
            ['foo', 'bar'],
            [],
            $all,
            '/input.+2 invalid/i',
        ];
        yield 'opt-out: custom step name with skip-custom' => [
            self::OPT_OUT | self::SKIP_CUSTOM,
            ['test-step-two'],
            self::$customSteps,
            $all,
            '/input.+one invalid/i',
        ];
        yield 'skip-steps config: unknown name' => [
            0,
            [],
            [Config::SKIP_STEPS => ['foo']],
            $all,
            '/configuration.+one invalid/i',
        ];
    }

    /**
     * @return iterable<string, array{int, list<string>, array<mixed>, string}>
     */
    public static function provideFatalErrors(): iterable
    {
        yield 'opt-in: no valid names' => [
            self::CMD,
            ['foo', 'bar'],
            [],
            '/no valid step.+input.+2 invalid/is',
        ];
        yield 'opt-in: only an invalid custom step' => [
            self::CMD,
            ['missing'],
            [Config::CUSTOM_STEPS => ['missing' => 'Acme\\Missing\\Step']],
            '/no valid step.+input.+configuration.+missing/is',
        ];
        yield 'opt-out without names' => [
            self::OPT_OUT,
            [],
            [],
            '/no valid step.+expecting.+step names/is',
        ];
    }

    /**
     * @return iterable<string, array{int, list<string>, list<string>, int, int}>
     */
    public static function provideExclusionNotes(): iterable
    {
        $optOut = self::LIST | self::OPT_OUT;

        yield 'one by config' => [
            self::LIST,
            [],
            [IndexStep::NAME],
            1, // by config
            0, // by input
        ];
        yield 'one by input' => [
            $optOut,
            [IndexStep::NAME],
            [],
            0, // by config
            1, // by input
        ];
        yield 'many by input' => [
            $optOut,
            [IndexStep::NAME, WpConfigStep::NAME],
            [],
            0, // by config
            2, // by input
        ];
        yield 'by config and by input' => [
            $optOut,
            [CheckPathStep::NAME],
            [IndexStep::NAME, WpConfigStep::NAME],
            2, // by config
            1, // by input
        ];
    }

    /**
     * @return iterable<string, array{int, int, bool}>
     */
    public static function provideSkipNoticeCases(): iterable
    {
        yield 'autorun' => [0, IOInterface::VERBOSE, true];
        yield 'autorun, not verbose' => [0, IOInterface::NORMAL, false];
        yield 'command' => [self::CMD, IOInterface::VERBOSE, false];
        yield 'list' => [self::LIST, IOInterface::VERBOSE, false];
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function provideAliases(): iterable
    {
        yield 'build prefix stripped, special chars kept' => [
            'build-' . MuLoaderStep::NAME,
            MuLoaderStep::NAME,
        ];
        yield 'exact name' => [WpConfigStep::NAME, WpConfigStep::NAME];
        yield 'exact name with special chars' => [MuLoaderStep::NAME, MuLoaderStep::NAME];
        yield 'special chars stripped' => ['wp-config', WpConfigStep::NAME];
        yield 'build prefix stripped' => ['build-wpconfig', WpConfigStep::NAME];
        yield 'build prefix and special chars stripped' => ['build_wp-config', WpConfigStep::NAME];
        yield 'dashed name' => ['flush-env-cache', FlushEnvCacheStep::NAME];
        yield 'no fuzzy match' => ['muloader', null];
        yield 'unknown' => ['foo', null];
        yield 'only build' => ['build', null];
        yield 'empty' => ['', null];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideInvalidStepClasses(): iterable
    {
        assert(class_exists(ThrowingStep::class));
        assert(class_exists(TestStepOne::class));

        yield 'not autoloadable' => ['missing', 'Acme\\Missing\\Step'];
        yield 'not a step' => ['not-a-step', \ArrayObject::class];
        yield 'constructor throws' => ['throwing', ThrowingStep::class];
        yield 'name() differs from key' => ['wrong-name', TestStepOne::class];
    }

    /**
     * @param SelectedStepsFactory $factory
     * @param array<string, mixed> $settings
     * @param TestIo|null $io
     * @return list<non-empty-string>
     */
    private function selectedStepNames(
        SelectedStepsFactory $factory,
        array $settings = [],
        ?TestIo $io = null
    ): array {

        $locator = $this->factoryLocator(
            $this->factoryConfig($settings),
            $this->factoryIo($io ?? new TestIo()),
            \Mockery::mock(PackageFinder::class),
            \Mockery::mock(UrlDownloader::class)
        );

        $steps = $factory->selectAndFactory($locator, $this->factoryComposer());
        $names = [];
        foreach ($steps as $step) {
            $name = $step->name();
            static::assertFalse($name === '');
            $names[] = $name;
        }

        return $names;
    }

    /**
     * @param TestIo $io
     * @param string $name
     * @return bool
     */
    private function isListed(TestIo $io, string $name): bool
    {
        return $io->hasOutputThatMatches('~(^|\s|>)' . preg_quote($name, '~') . '(<|\*|\s*$)~');
    }

    /**
     * @return void
     */
    private static function loadFixtures(): void
    {
        require_once static::fixturesPath('TestStepOne.php');
        require_once static::fixturesPath('TestStepTwo.php');
        require_once static::fixturesPath('SelectedStepsFactory/ThrowingStep.php');

        assert(class_exists(TestStepOne::class));
        assert(class_exists(TestStepTwo::class));

        self::$customSteps = [Config::CUSTOM_STEPS => ['test-step-two' => TestStepTwo::class]];
        self::$commandSteps = [Config::COMMAND_STEPS => ['test-step-one' => TestStepOne::class]];
    }
}

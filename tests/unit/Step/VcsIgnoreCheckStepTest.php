<?php

/*
 * This file is part of the WP Starter package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WeCodeMore\WpStarter\Tests\Unit\Step;

use Composer\IO\IOInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Io\Io;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Step\VcsIgnoreCheckStep;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Tests\TestIo;
use WeCodeMore\WpStarter\Util\Paths;

#[CoversClass(VcsIgnoreCheckStep::class)]
class VcsIgnoreCheckStepTest extends TestCase
{
    private const PROJECT_FILES = [
        'vendor/autoload.php' => '<?php',
        'public/wp/index.php' => '<?php',
        'public/wp-content/index.php' => '<?php',
        'public/index.php' => '<?php',
        'public/wp-config.php' => '<?php',
        'wp-config.php' => '<?php',
        'wp-cli.yml' => 'path: public/wp',
        '.env' => 'FOO=bar',
        'env-bootstrap/production.php' => '<?php',
    ];

    private const EXPECTED_IGNORED = [
        'vendor/',
        'public/wp/',
        'public/wp-content/',
        '.env',
        'wp-config.php',
        'public/wp-config.php',
        'public/index.php',
        'wp-cli.yml',
        'env-bootstrap/production.php',
    ];

    /**
     * @return iterable<string, array{mixed, bool}>
     */
    public static function provideAllowedSettings(): iterable
    {
        yield 'default' => [null, true];
        yield 'enabled' => [true, true];
        yield 'ask' => ['ask', true];
        yield 'disabled' => [false, false];
    }

    #[Test]
    #[DataProvider('provideAllowedSettings')]
    public function allowedDependsOnConfig(mixed $value, bool $expected): void
    {
        $settings = ($value === null) ? [] : [Config::CHECK_VCS_IGNORE => $value];
        [$step, $config, $paths] = $this->factoryStep($this->createTempDir(), $settings);

        static::assertSame($expected, $step->allowed($config, $paths));
    }

    #[Test]
    public function askConfirmAsksOnlyWhenConfigIsAsk(): void
    {
        $dir = $this->createTempDir();
        [$step, $config] = $this->factoryStep($dir, [Config::CHECK_VCS_IGNORE => 'ask']);
        [$stepNoAsk, $configNoAsk] = $this->factoryStep($dir, []);
        $io = new TestIo(answers: ['n']);

        static::assertTrue($stepNoAsk->askConfirm($configNoAsk, new Io($io)));
        static::assertSame([], $io->questions());
        static::assertFalse($step->askConfirm($config, new Io($io)));
        static::assertCount(1, $io->questions());
    }

    #[Test]
    public function runDoesNothingWhenNoPathToIgnoreExists(): void
    {
        $dir = $this->createTempDir();
        mkdir("{$dir}/.git");
        $io = new TestIo(IOInterface::VERBOSE);
        [$step, $config, $paths] = $this->factoryStep($dir, [], $io);

        static::assertSame(Step::NONE, $step->run($config, $paths));
        static::assertFileDoesNotExist("{$dir}/.gitignore");
        static::assertSame('', $io->allOutput());
    }

    #[Test]
    public function runCreatesGitignoreWhenMissing(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, self::PROJECT_FILES);
        mkdir("{$dir}/.git");
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [
                Config::ENV_BOOTSTRAP_DIR => 'env-bootstrap',
                Config::IS_WPSTARTER_SELECTED_COMMAND => true,
            ]
        );

        $result = $step->run($config, $paths);

        static::assertSame(Step::SUCCESS, $result);
        static::assertStringContainsString('.gitignore', $step->success());
        $lines = $this->fileLines("{$dir}/.gitignore");
        foreach (self::EXPECTED_IGNORED as $path) {
            static::assertContains($path, $lines);
        }
        static::assertNotContains('public/', $lines);
        static::assertSame(VcsIgnoreCheckStep::IGNORE_SIGNATURE, end($lines));
    }

    #[Test]
    public function runReturnsNoneOutsideSelectedCommandModeEvenOnSuccess(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, self::PROJECT_FILES);
        mkdir("{$dir}/.git");
        [$step, $config, $paths] = $this->factoryStep($dir, []);

        static::assertSame(Step::NONE, $step->run($config, $paths));
        static::assertFileExists("{$dir}/.gitignore");
        static::assertNotSame('', $step->success());
    }

    #[Test]
    public function runListsPathsWhenGitignoreCreationIsDisabled(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, self::PROJECT_FILES);
        mkdir("{$dir}/.git");
        $io = new TestIo();
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [Config::CREATE_VCS_IGNORE_FILE => false],
            $io
        );

        static::assertSame(Step::NONE, $step->run($config, $paths));
        static::assertFileDoesNotExist("{$dir}/.gitignore");
        static::assertMatchesRegularExpression('~git~i', $io->allOutput());
        static::assertStringContainsString('wp-config.php', $io->allOutput());
    }

    #[Test]
    public function runRecognizesGitignoreGeneratedByWpStarter(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, self::PROJECT_FILES);
        $this->createFiles(
            $dir,
            ['.gitignore' => "vendor/\n" . VcsIgnoreCheckStep::IGNORE_SIGNATURE]
        );
        mkdir("{$dir}/.git");
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [Config::IS_WPSTARTER_SELECTED_COMMAND => true]
        );

        static::assertSame(Step::SUCCESS, $step->run($config, $paths));
        static::assertMatchesRegularExpression('~found.+?\.gitignore~i', $step->success());
        static::assertStringEqualsFile(
            "{$dir}/.gitignore",
            "vendor/\n" . VcsIgnoreCheckStep::IGNORE_SIGNATURE
        );
    }

    #[Test]
    public function runCreatesHgignoreWithRootRelativePatterns(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, self::PROJECT_FILES);
        mkdir("{$dir}/.hg");
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [Config::ENV_BOOTSTRAP_DIR => 'env-bootstrap']
        );

        $step->run($config, $paths);

        $lines = $this->fileLines("{$dir}/.hgignore");
        foreach (self::EXPECTED_IGNORED as $path) {
            static::assertContains(trim($path, '/'), $lines);
        }
        static::assertSame(VcsIgnoreCheckStep::IGNORE_SIGNATURE, end($lines));
    }

    #[Test]
    public function runAsksBeforeCreatingIgnoreFileWhenConfigIsAsk(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, self::PROJECT_FILES);
        mkdir("{$dir}/.hg");
        $io = new TestIo(answers: ['n']);
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [Config::CREATE_VCS_IGNORE_FILE => 'ask'],
            $io
        );

        static::assertSame(Step::NONE, $step->run($config, $paths));
        static::assertCount(1, $io->questions());
        static::assertFileDoesNotExist("{$dir}/.hgignore");
    }

    #[Test]
    #[DataProvider('provideUnknownIgnoreStatus')]
    public function runListsPathsToIgnoreOnlyIfVerbose(
        ?string $vcsDir,
        int $verbosity,
        bool $expectOutput
    ): void {

        $dir = $this->createTempDir();
        $this->createFiles($dir, self::PROJECT_FILES);
        ($vcsDir !== null) and mkdir("{$dir}/{$vcsDir}");
        /** @var 1|2|4|8|16 $verbosity */
        $io = new TestIo($verbosity);
        [$step, $config, $paths] = $this->factoryStep($dir, [], $io);

        static::assertSame(Step::NONE, $step->run($config, $paths));
        static::assertSame($expectOutput, str_contains($io->allOutput(), 'wp-config.php'));
        static::assertFileDoesNotExist("{$dir}/.gitignore");
        static::assertFileDoesNotExist("{$dir}/.hgignore");
    }

    /**
     * @return iterable<string, array{string|null, int, bool}>
     */
    public static function provideUnknownIgnoreStatus(): iterable
    {
        yield 'no VCS, normal verbosity' => [null, IOInterface::NORMAL, false];
        yield 'no VCS, verbose' => [null, IOInterface::VERBOSE, true];
        yield 'svn, normal verbosity' => ['.svn', IOInterface::NORMAL, false];
        yield 'svn, verbose' => ['.svn', IOInterface::VERBOSE, true];
    }

    /**
     * @param array<string, mixed> $settings
     * @return array{VcsIgnoreCheckStep, Config, Paths}
     */
    private function factoryStep(string $dir, array $settings, ?TestIo $io = null): array
    {
        $paths = $this->factoryPaths($dir);
        $config = $this->factoryConfig($settings, $paths);
        $io ??= new TestIo();
        $locator = $this->factoryLocator($paths, $config, $io, new Io($io));

        return [new VcsIgnoreCheckStep($locator), $config, $paths];
    }

    /**
     * @return list<string>
     */
    private function fileLines(string $file): array
    {
        static::assertFileExists($file);

        return array_map('rtrim', explode("\n", (string) file_get_contents($file)));
    }
}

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
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Io\Io;
use WeCodeMore\WpStarter\Step\ContentDevStep;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Tests\TestIo;
use WeCodeMore\WpStarter\Util\Paths;

#[CoversClass(ContentDevStep::class)]
class ContentDevStepTest extends TestCase
{
    private const CONTENT_DEV_FILES = [
        'dev/plugins/my-plugin/my-plugin.php' => 'plugin',
        'dev/plugins/.hidden' => 'hidden',
        'dev/themes/my-theme/style.css' => 'theme',
        'dev/mu-plugins/my-mu-plugin.php' => 'mu-plugin',
        'dev/languages/it_IT.mo' => 'translation',
        'dev/object-cache.php' => 'dropin',
        'dev/readme.md' => 'readme',
    ];

    #[Test]
    public function allowedWhenContentDevDirExists(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, self::CONTENT_DEV_FILES);
        [$step, $config, $paths] = $this->factoryStep($dir, [Config::CONTENT_DEV_DIR => 'dev']);

        static::assertTrue($step->allowed($config, $paths));
    }

    #[Test]
    public function notAllowedWhenContentDevDirDoesNotExist(): void
    {
        $dir = $this->createTempDir();
        [$step, $config, $paths] = $this->factoryStep($dir, [Config::CONTENT_DEV_DIR => 'dev']);

        static::assertFalse($step->allowed($config, $paths));
    }

    #[Test]
    public function runCopiesContentDevSubfoldersAndDropins(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, self::CONTENT_DEV_FILES);
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [Config::CONTENT_DEV_DIR => 'dev', Config::CONTENT_DEV_OPERATION => 'copy']
        );

        $result = $step->run($config, $paths);

        $content = "{$dir}/public/wp-content";
        static::assertSame(Step::SUCCESS, $result);
        static::assertStringEqualsFile("{$content}/plugins/my-plugin/my-plugin.php", 'plugin');
        static::assertStringEqualsFile("{$content}/themes/my-theme/style.css", 'theme');
        static::assertStringEqualsFile("{$content}/mu-plugins/my-mu-plugin.php", 'mu-plugin');
        static::assertStringEqualsFile("{$content}/languages/it_IT.mo", 'translation');
        static::assertStringEqualsFile("{$content}/object-cache.php", 'dropin');
        static::assertFileDoesNotExist("{$content}/plugins/.hidden");
        static::assertFileDoesNotExist("{$content}/readme.md");

        file_put_contents("{$dir}/dev/themes/my-theme/style.css", 'changed');
        static::assertStringEqualsFile("{$content}/themes/my-theme/style.css", 'theme');
    }

    #[Test]
    public function runWithAutoOperationMakesContentAvailable(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, self::CONTENT_DEV_FILES);
        [$step, $config, $paths] = $this->factoryStep($dir, [Config::CONTENT_DEV_DIR => 'dev']);

        $result = $step->run($config, $paths);

        $content = "{$dir}/public/wp-content";
        static::assertSame(Step::SUCCESS, $result);
        static::assertStringEqualsFile("{$content}/plugins/my-plugin/my-plugin.php", 'plugin');
        static::assertStringEqualsFile("{$content}/object-cache.php", 'dropin');
        static::assertStringContainsString("{$dir}/dev", $step->success());
    }

    #[Test]
    public function runReplacesExistingDropin(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, self::CONTENT_DEV_FILES);
        $this->createFiles($dir, ['public/wp-content/object-cache.php' => 'old dropin']);
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [Config::CONTENT_DEV_DIR => 'dev', Config::CONTENT_DEV_OPERATION => 'copy']
        );

        static::assertSame(Step::SUCCESS, $step->run($config, $paths));
        static::assertStringEqualsFile("{$dir}/public/wp-content/object-cache.php", 'dropin');
    }

    #[Test]
    #[DataProvider('provideNoOpOperations')]
    public function runDoesNothingForNoOpOperations(string|bool $operation): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, self::CONTENT_DEV_FILES);
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [Config::CONTENT_DEV_DIR => 'dev', Config::CONTENT_DEV_OPERATION => $operation]
        );

        static::assertSame(Step::NONE, $step->run($config, $paths));
        static::assertDirectoryDoesNotExist("{$dir}/public/wp-content/plugins");
    }

    #[Test]
    public function runReportsPartialFailure(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, self::CONTENT_DEV_FILES);
        $this->createFiles($dir, ['public/wp-content/themes/my-theme' => 'not a dir']);
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [Config::CONTENT_DEV_DIR => 'dev', Config::CONTENT_DEV_OPERATION => 'copy']
        );

        $result = $step->run($config, $paths);

        static::assertSame(Step::SUCCESS | Step::ERROR, $result);
        static::assertMatchesRegularExpression('~one error.+?copying.+?dev~i', $step->error());
        $plugin = "{$dir}/public/wp-content/plugins/my-plugin/my-plugin.php";
        static::assertStringEqualsFile($plugin, 'plugin');
    }

    #[Test]
    public function runReportsErrorWhenNothingIsPublished(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, [
            'dev/themes/my-theme/style.css' => 'theme',
            'public/wp-content/themes/my-theme' => 'not a dir',
        ]);
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [Config::CONTENT_DEV_DIR => 'dev', Config::CONTENT_DEV_OPERATION => 'copy']
        );

        static::assertSame(Step::ERROR, $step->run($config, $paths));
    }

    #[Test]
    public function askConfirmAnswerSetsOperation(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, self::CONTENT_DEV_FILES);
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [Config::CONTENT_DEV_DIR => 'dev', Config::CONTENT_DEV_OPERATION => 'ask']
        );
        $io = new TestIo(answers: ['c']);

        static::assertTrue($step->askConfirm($config, new Io($io)));
        static::assertSame(Step::SUCCESS, $step->run($config, $paths));

        file_put_contents("{$dir}/dev/themes/my-theme/style.css", 'changed');
        $theme = "{$dir}/public/wp-content/themes/my-theme/style.css";
        static::assertStringEqualsFile($theme, 'theme');
    }

    #[Test]
    public function askConfirmReturnsFalseWhenAnsweringNothing(): void
    {
        $dir = $this->createTempDir();
        [$step, $config] = $this->factoryStep($dir, [Config::CONTENT_DEV_OPERATION => 'ask']);
        $io = new TestIo(answers: ['n']);

        static::assertFalse($step->askConfirm($config, new Io($io)));
        static::assertCount(1, $io->questions());
    }

    #[Test]
    public function askConfirmDoesNotAskWhenOperationIsNotAsk(): void
    {
        $dir = $this->createTempDir();
        [$step, $config] = $this->factoryStep($dir, [Config::CONTENT_DEV_OPERATION => 'copy']);
        $io = new TestIo();

        static::assertTrue($step->askConfirm($config, new Io($io)));
        static::assertSame([], $io->questions());
    }

    /**
     * @return iterable<string, array{string|bool}>
     */
    public static function provideNoOpOperations(): iterable
    {
        yield 'none' => ['none'];
        yield 'false' => [false];
        yield 'ask, not answered' => ['ask'];
    }

    /**
     * @param array<string, mixed> $settings
     * @return array{ContentDevStep, Config, Paths}
     */
    private function factoryStep(string $dir, array $settings): array
    {
        $paths = $this->factoryPaths($dir);
        $config = $this->factoryConfig($settings, $paths);
        $step = new ContentDevStep($this->factoryLocator($paths, $config));

        return [$step, $config, $paths];
    }
}

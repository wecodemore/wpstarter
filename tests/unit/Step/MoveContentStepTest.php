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
use WeCodeMore\WpStarter\Step\MoveContentStep;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Tests\TestIo;
use WeCodeMore\WpStarter\Util\Paths;

#[CoversClass(MoveContentStep::class)]
class MoveContentStepTest extends TestCase
{
    #[Test]
    #[DataProvider('provideAllowedSettings')]
    public function allowedDependsOnConfig(array $settings, bool $expected, string $reason): void
    {
        /** @var array<string, mixed> $settings */
        [$step, $config, $paths] = $this->factoryStep($this->createTempDir(), $settings);

        static::assertSame($expected, $step->allowed($config, $paths));
        static::assertMatchesRegularExpression($reason, $step->conditionsNotMet());
    }

    #[Test]
    public function runMovesWpContentIntoContentDir(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, [
            'public/wp/wp-content/themes/twentytwenty/style.css' => 'theme',
            'public/wp/wp-content/plugins/akismet/akismet.php' => 'plugin',
            'public/wp/wp-content/index.php' => 'silence',
        ]);
        [$step, $config, $paths] = $this->factoryStep($dir, [Config::MOVE_CONTENT => true]);

        $result = $step->run($config, $paths);

        static::assertSame(Step::SUCCESS, $result);
        $content = "{$dir}/public/wp-content";
        static::assertStringEqualsFile("{$content}/themes/twentytwenty/style.css", 'theme');
        static::assertStringEqualsFile("{$content}/plugins/akismet/akismet.php", 'plugin');
        static::assertStringEqualsFile("{$content}/index.php", 'silence');
        static::assertDirectoryDoesNotExist("{$dir}/public/wp/wp-content");
    }

    #[Test]
    public function runDoesNothingWhenWpContentIsAlreadyMoved(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, ['public/wp/index.php' => '<?php']);
        [$step, $config, $paths] = $this->factoryStep($dir, [Config::MOVE_CONTENT => true]);

        static::assertSame(Step::NONE, $step->run($config, $paths));
        static::assertSame('', $step->error());
    }

    #[Test]
    public function runWithPreventOverwriteKeepsExistingFiles(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, [
            'public/wp/wp-content/themes/twentytwenty/style.css' => 'core theme',
            'public/wp/wp-content/plugins/hello.php' => 'core plugin',
            'public/wp-content/themes/twentytwenty/style.css' => 'custom theme',
        ]);
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [Config::MOVE_CONTENT => true, Config::PREVENT_OVERWRITE => true]
        );

        $result = $step->run($config, $paths);

        static::assertSame(Step::SUCCESS, $result);
        static::assertStringEqualsFile(
            "{$dir}/public/wp-content/themes/twentytwenty/style.css",
            'custom theme'
        );
        static::assertStringEqualsFile("{$dir}/public/wp-content/plugins/hello.php", 'core plugin');
        static::assertDirectoryDoesNotExist("{$dir}/public/wp/wp-content");
    }

    #[Test]
    public function runFailsWhenContentDirCanNotBeCreated(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, [
            'public/wp/wp-content/index.php' => 'silence',
            'public/wp-content' => 'not a dir',
        ]);
        [$step, $config, $paths] = $this->factoryStep($dir, [Config::MOVE_CONTENT => true]);

        static::assertSame(Step::ERROR, $step->run($config, $paths));
        static::assertMatchesRegularExpression('~wp-content.+?not possible~i', $step->error());
        static::assertFileExists("{$dir}/public/wp/wp-content/index.php");
    }

    #[Test]
    #[DataProvider('provideAskAnswers')]
    public function askConfirmAsksWhenConfigIsAsk(?string $answer, bool $expected): void
    {
        [$step, $config] = $this->factoryStep($this->createTempDir(), [Config::MOVE_CONTENT => 'ask']);
        $io = new TestIo(answers: [$answer]);

        static::assertSame($expected, $step->askConfirm($config, new Io($io)));
        static::assertCount(1, $io->questions());
    }

    #[Test]
    public function askConfirmDoesNotAskWhenConfigIsNotAsk(): void
    {
        [$step, $config] = $this->factoryStep($this->createTempDir(), [Config::MOVE_CONTENT => true]);
        $io = new TestIo();

        static::assertTrue($step->askConfirm($config, new Io($io)));
        static::assertSame([], $io->questions());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool, string}>
     */
    public static function provideAllowedSettings(): iterable
    {
        yield 'default (disabled)' => [[], false, '~disabled.+?move-content~i'];
        yield 'enabled' => [[Config::MOVE_CONTENT => true], true, '~^$~'];
        yield 'ask' => [[Config::MOVE_CONTENT => 'ask'], true, '~^$~'];
        yield 'enabled, theme folder registered' => [
            [Config::MOVE_CONTENT => true, Config::REGISTER_THEME_FOLDER => true],
            false,
            '~register-theme-folder~',
        ];
        yield 'enabled, theme folder ask' => [
            [Config::MOVE_CONTENT => true, Config::REGISTER_THEME_FOLDER => 'ask'],
            false,
            '~register-theme-folder~',
        ];
    }

    /**
     * @return iterable<string, array{string|null, bool}>
     */
    public static function provideAskAnswers(): iterable
    {
        yield 'yes' => ['y', true];
        yield 'no' => ['n', false];
    }

    /**
     * @param array<string, mixed> $settings
     * @return array{MoveContentStep, Config, Paths}
     */
    private function factoryStep(string $dir, array $settings): array
    {
        $paths = $this->factoryPaths($dir);
        $config = $this->factoryConfig($settings, $paths);
        $step = new MoveContentStep($this->factoryLocator($paths, $config));

        return [$step, $config, $paths];
    }
}

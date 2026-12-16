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
use PHPUnit\Framework\Attributes\Test;
use WeCodeMore\WpStarter\Config\Config;
use WeCodeMore\WpStarter\Io\Io;
use WeCodeMore\WpStarter\Step\Step;
use WeCodeMore\WpStarter\Step\WpConfigStep;
use WeCodeMore\WpStarter\Tests\TestCase;
use WeCodeMore\WpStarter\Tests\TestIo;
use WeCodeMore\WpStarter\Util\Paths;
use WeCodeMore\WpStarter\Util\Salter;

#[CoversClass(WpConfigStep::class)]
class WpConfigStepTest extends TestCase
{
    #[Test]
    public function runWritesWpConfigInRootAndLoaderInWpParent(): void
    {
        $dir = $this->createTempDir();
        [$step, $config, $paths] = $this->factoryStep($dir, [Config::WP_CONFIG_PATH => $dir]);

        $result = $step->run($config, $paths);

        static::assertSame(Step::SUCCESS, $result);
        static::assertSame("{$dir}/wp-config.php", $step->targetPath($paths));
        $this->assertFileHas("{$dir}/wp-config.php", 'WordPressEnvBridge');
        $this->assertFileHas("{$dir}/wp-config.php", '/vendor/autoload.php');
        $this->assertFileHas("{$dir}/wp-config.php", '/public/wp-content');
        $this->assertFileHasNoPlaceholders("{$dir}/wp-config.php");

        $loader = "{$dir}/public/wp-config.php";
        $this->assertFileHas($loader, 'WP_STARTER_WP_CONFIG_PATH');
        $this->assertFileHasNoPlaceholders($loader);
        $required = realpath(dirname($loader) . $this->requiredPath($loader));
        static::assertSame(realpath("{$dir}/wp-config.php"), $required);
    }

    #[Test]
    public function runWritesSaltsFromSalter(): void
    {
        $dir = $this->createTempDir();
        $keys = [];
        foreach (Salter::KEYS as $i => $key) {
            $keys[$key] = "test-salt-{$i}-" . str_repeat('x', 20);
        }
        $salter = \Mockery::mock(Salter::class);
        $salter->allows('keys')->andReturn($keys);
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [Config::WP_CONFIG_PATH => $dir],
            $salter
        );

        static::assertSame(Step::SUCCESS, $step->run($config, $paths));
        foreach ($keys as $salt) {
            $this->assertFileHas("{$dir}/wp-config.php", $salt);
        }
    }

    #[Test]
    public function runCreatesConfiguredEnvDir(): void
    {
        $dir = $this->createTempDir();
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [Config::WP_CONFIG_PATH => $dir, Config::ENV_DIR => 'config/env']
        );

        static::assertSame(Step::SUCCESS, $step->run($config, $paths));
        static::assertDirectoryExists("{$dir}/config/env");
        $this->assertFileHas("{$dir}/wp-config.php", '/config/env');
    }

    #[Test]
    public function runInCompatModeWritesOnlyWpConfigInWpParent(): void
    {
        $dir = $this->createTempDir();
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [Config::WP_CONFIG_PATH => "{$dir}/public"]
        );

        $result = $step->run($config, $paths);

        static::assertSame(Step::SUCCESS, $result);
        static::assertSame("{$dir}/public/wp-config.php", $step->targetPath($paths));
        static::assertFileDoesNotExist("{$dir}/wp-config.php");
        $this->assertFileHas("{$dir}/public/wp-config.php", 'WordPressEnvBridge');
        $this->assertFileHas("{$dir}/public/wp-config.php", '/../vendor/autoload.php');
        $this->assertFileHasNot("{$dir}/public/wp-config.php", 'WP_STARTER_WP_CONFIG_PATH =');
    }

    #[Test]
    public function runWritesNoLoaderWhenWpParentIsRoot(): void
    {
        $dir = $this->createTempDir();
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [Config::WP_CONFIG_PATH => $dir],
            extra: ['wordpress-install-dir' => 'wp', 'wordpress-content-dir' => 'wp-content']
        );

        static::assertSame(Step::SUCCESS, $step->run($config, $paths));
        $this->assertFileHas("{$dir}/wp-config.php", 'WordPressEnvBridge');
        $this->assertFileHas("{$dir}/wp-config.php", '/wp-content');
        $this->assertFileHasNoPlaceholders("{$dir}/wp-config.php");
    }

    #[Test]
    public function runAsksToRegisterThemeFolderWhenConfigIsAsk(): void
    {
        $dir = $this->createTempDir();
        $io = new TestIo(answers: ['n']);
        [$step, $config, $paths] = $this->factoryStep(
            $dir,
            [Config::WP_CONFIG_PATH => $dir, Config::REGISTER_THEME_FOLDER => 'ask'],
            io: $io
        );

        static::assertSame(Step::SUCCESS, $step->run($config, $paths));
        static::assertCount(1, $io->questions());
        static::assertMatchesRegularExpression('~theme folder~i', $io->questions()[0]);
    }

    #[Test]
    public function runFailsWhenTargetIsNotWritable(): void
    {
        $dir = $this->createTempDir();
        $this->createFiles($dir, ['wp-config.php/file' => '']);
        [$step, $config, $paths] = $this->factoryStep($dir, [Config::WP_CONFIG_PATH => $dir]);

        static::assertSame(Step::ERROR, $step->run($config, $paths));
        static::assertFileDoesNotExist("{$dir}/public/wp-config.php");
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<string, string>|null $extra
     * @return array{WpConfigStep, Config, Paths}
     */
    private function factoryStep(
        string $dir,
        array $settings,
        ?Salter $salter = null,
        ?TestIo $io = null,
        ?array $extra = null
    ): array {

        $paths = $this->factoryPaths($dir, $extra);
        $config = $this->factoryConfig($settings, $paths);
        $io ??= new TestIo();
        $services = [$paths, $config, $io, new Io($io)];
        if ($salter !== null) {
            $services[] = $salter;
        }

        return [new WpConfigStep($this->factoryLocator(...$services)), $config, $paths];
    }

    /**
     * @param string $file
     * @param string $needle
     * @return void
     */
    private function assertFileHas(string $file, string $needle): void
    {
        static::assertFileExists($file);
        static::assertTrue(
            str_contains((string) file_get_contents($file), $needle),
            sprintf('Failed asserting that %s contains "%s".', basename($file), $needle)
        );
    }

    /**
     * @param string $file
     * @param string $needle
     * @return void
     */
    private function assertFileHasNot(string $file, string $needle): void
    {
        static::assertFalse(
            str_contains((string) file_get_contents($file), $needle),
            sprintf('Failed asserting that %s does not contain "%s".', basename($file), $needle)
        );
    }

    /**
     * @param string $file
     * @return void
     */
    private function assertFileHasNoPlaceholders(string $file): void
    {
        static::assertSame(0, substr_count((string) file_get_contents($file), '{{{'));
    }

    /**
     * @param string $file
     * @return string
     */
    private function requiredPath(string $file): string
    {
        $matched = preg_match(
            "~require\s+realpath\(\s*__DIR__\s*\.\s*'([^']+)'~",
            (string) file_get_contents($file),
            $matches
        );
        static::assertSame(1, $matched, 'Failed asserting that loader requires a path.');

        return $matches[1];
    }
}
